<?php
/**
 * REST routes of the plugin.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Rest;

use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Login\LoginFailed;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Support\Value;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

/**
 * POST /challenge, /login and /link, DELETE /link under cardano-wallet-login/v1.
 */
class Routes {

	public const REST_NAMESPACE = 'cardano-wallet-login/v1';

	private const MAX_SIGNATURE_HEX = 8192;
	private const MAX_KEY_HEX       = 512;

	/**
	 * Constructor.
	 *
	 * @param Challenges          $challenges    Issues challenges.
	 * @param WalletAuthenticator $authenticator Login and link flow.
	 * @param BrowserCookie       $cookie        Pre-session cookie.
	 * @param StakeAddresses      $addresses     Linked stake addresses.
	 */
	public function __construct(
		private Challenges $challenges,
		private WalletAuthenticator $authenticator,
		private BrowserCookie $cookie,
		private StakeAddresses $addresses
	) {
	}

	/**
	 * Registers the routes. Runs on rest_api_init.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/challenge',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'challenge' ),
				'permission_callback' => array( $this, 'can_request_challenge' ),
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'enum'     => array( 'login', 'link' ),
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/login',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'login' ),
				'permission_callback' => '__return_true',
				'args'                => self::signature_args() + array(
					'redirect_to' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/link',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'link' ),
					'permission_callback' => 'is_user_logged_in',
					'args'                => self::signature_args(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unlink' ),
					'permission_callback' => array( $this, 'can_unlink' ),
					'args'                => array(
						'user_id'       => array(
							'type'     => 'integer',
							'minimum'  => 1,
							'required' => true,
						),
						'stake_address' => array(
							'type'      => 'string',
							'required'  => true,
							'maxLength' => 128,
						),
					),
				),
			)
		);
	}

	/**
	 * Unlinking needs the right to edit that user. With cookie auth, REST
	 * checks the wp_rest nonce first, so a request without it has no user.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return bool
	 */
	public function can_unlink( WP_REST_Request $request ): bool {
		$user_id = Value::int( $request->get_param( 'user_id' ) );

		return $user_id > 0 && current_user_can( 'edit_user', $user_id );
	}

	/**
	 * Linking needs a logged-in user, logging in does not.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return bool
	 */
	public function can_request_challenge( WP_REST_Request $request ): bool {
		return 'link' !== $request->get_param( 'action' ) || is_user_logged_in();
	}

	/**
	 * Issues a challenge.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function challenge( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$client = sanitize_text_field( wp_unslash( Value::string( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );

		if ( $this->challenges->throttled( $client, time() ) ) {
			return new WP_Error(
				'cardano_wallet_login_throttled',
				__( 'Too many attempts. Wait a minute and try again.', 'cardano-wallet-login' ),
				array( 'status' => 429 )
			);
		}

		$action    = Value::string( $request->get_param( 'action' ) );
		$user_id   = 'link' === $action ? get_current_user_id() : null;
		$challenge = $this->challenges->issue( $action, self::uri( $action ), $this->cookie->ensure(), $user_id );

		return new WP_REST_Response(
			array(
				'nonce'      => $challenge->nonce,
				'payload'    => $challenge->payload,
				'payloadHex' => $challenge->payload_hex(),
			)
		);
	}

	/**
	 * Logs in the user whose wallet signed the challenge.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function login( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$user = $this->authenticator->login(
				Value::string( $request->get_param( 'signature' ) ),
				Value::string( $request->get_param( 'key' ) ),
				self::uri( 'login' ),
				$this->browser_id()
			);
		} catch ( LoginFailed $failed ) {
			return self::error( $failed );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );

		return new WP_REST_Response( array( 'redirect' => self::redirect( Value::string( $request->get_param( 'redirect_to' ) ), $user ) ) );
	}

	/**
	 * Links the wallet that signed the challenge to the current user.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function link( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$stake_address = $this->authenticator->link(
				get_current_user_id(),
				Value::string( $request->get_param( 'signature' ) ),
				Value::string( $request->get_param( 'key' ) ),
				self::uri( 'link' ),
				$this->browser_id()
			);
		} catch ( LoginFailed $failed ) {
			return self::error( $failed );
		}

		return new WP_REST_Response( array( 'stakeAddress' => $stake_address ) );
	}

	/**
	 * Removes a stake address from a user.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function unlink( WP_REST_Request $request ): WP_REST_Response {
		$user_id       = Value::int( $request->get_param( 'user_id' ) );
		$stake_address = Value::string( $request->get_param( 'stake_address' ) );
		$unlinked      = $this->addresses->unlink( $user_id, $stake_address );

		if ( $unlinked ) {
			do_action( 'cardano_wallet_login_unlinked', $user_id, $stake_address );
		}

		return new WP_REST_Response( array( 'unlinked' => $unlinked ) );
	}

	/**
	 * Where to go after the login: the requested page if it is safe, as on
	 * wp-login.php, including the login_redirect filter.
	 *
	 * @param string   $requested Requested redirect, may be empty.
	 * @param WP_User $user      The user who logged in.
	 *
	 * @return string
	 */
	public static function redirect( string $requested, WP_User $user ): string {
		$fallback = get_dashboard_url( $user->ID );
		$target   = '' === $requested ? $fallback : wp_validate_redirect( $requested, $fallback );
		$filtered = apply_filters( 'login_redirect', $target, $requested, $user );

		return wp_validate_redirect( is_string( $filtered ) ? $filtered : $fallback, $fallback );
	}

	/**
	 * Browser ID from the pre-session cookie. Without a cookie it is empty,
	 * which never matches a stored hash, so the challenge is refused.
	 *
	 * @return string
	 */
	private function browser_id(): string {
		return $this->cookie->current() ?? '';
	}

	/**
	 * Endpoint URL of an action, as it appears in the signed payload.
	 *
	 * @param string $action The action.
	 *
	 * @return string
	 */
	public static function uri( string $action ): string {
		return rest_url( self::REST_NAMESPACE . '/' . $action );
	}

	/**
	 * Generic error for the client, the reason for the log.
	 *
	 * @param LoginFailed $failed The failure.
	 *
	 * @return WP_Error
	 */
	private static function error( LoginFailed $failed ): WP_Error {
		do_action( 'cardano_wallet_login_failed', $failed->failure->value, $failed->detail );

		return new WP_Error(
			'cardano_wallet_login_failed',
			__( 'The wallet login failed.', 'cardano-wallet-login' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Arguments of the login and link routes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function signature_args(): array {
		$hex = static fn ( int $max ): array => array(
			'type'              => 'string',
			'required'          => true,
			'validate_callback' => static fn ( $value ): bool => is_string( $value )
				&& '' !== $value
				&& strlen( $value ) <= $max
				&& ctype_xdigit( $value ),
		);

		return array(
			'signature' => $hex( self::MAX_SIGNATURE_HEX ),
			'key'       => $hex( self::MAX_KEY_HEX ),
		);
	}
}
