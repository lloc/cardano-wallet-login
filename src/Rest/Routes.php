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
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /challenge, /login and /link under cardano-wallet-login/v1.
 */
class Routes {

	public const NAMESPACE = 'cardano-wallet-login/v1';

	private const MAX_SIGNATURE_HEX = 8192;
	private const MAX_KEY_HEX       = 512;

	/**
	 * Constructor.
	 *
	 * @param Challenges          $challenges    Issues challenges.
	 * @param WalletAuthenticator $authenticator Login and link flow.
	 * @param BrowserCookie       $cookie        Pre-session cookie.
	 */
	public function __construct(
		private Challenges $challenges,
		private WalletAuthenticator $authenticator,
		private BrowserCookie $cookie
	) {
	}

	/**
	 * Registers the routes. Runs on rest_api_init.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			self::NAMESPACE,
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

		foreach ( array( 'login', 'link' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $action ),
					'permission_callback' => 'link' === $action ? 'is_user_logged_in' : '__return_true',
					'args'                => self::signature_args(),
				)
			);
		}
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
	 * @return WP_REST_Response
	 */
	public function challenge( WP_REST_Request $request ): WP_REST_Response {
		$action    = (string) $request->get_param( 'action' );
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
		$browser_id = $this->cookie->current();

		try {
			if ( null === $browser_id ) {
				throw new LoginFailed( \lloc\CardanoWalletLogin\Login\Failure::CHALLENGE_INVALID, 'no_cookie' );
			}

			$user = $this->authenticator->login(
				(string) $request->get_param( 'signature' ),
				(string) $request->get_param( 'key' ),
				self::uri( 'login' ),
				$browser_id
			);
		} catch ( LoginFailed $failed ) {
			return self::error( $failed );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );

		return new WP_REST_Response( array( 'redirect' => admin_url() ) );
	}

	/**
	 * Links the wallet that signed the challenge to the current user.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function link( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$browser_id = $this->cookie->current();

		try {
			if ( null === $browser_id ) {
				throw new LoginFailed( \lloc\CardanoWalletLogin\Login\Failure::CHALLENGE_INVALID, 'no_cookie' );
			}

			$stake_address = $this->authenticator->link(
				get_current_user_id(),
				(string) $request->get_param( 'signature' ),
				(string) $request->get_param( 'key' ),
				self::uri( 'link' ),
				$browser_id
			);
		} catch ( LoginFailed $failed ) {
			return self::error( $failed );
		}

		return new WP_REST_Response( array( 'stakeAddress' => $stake_address ) );
	}

	/**
	 * Endpoint URL of an action, as it appears in the signed payload.
	 *
	 * @param string $action The action.
	 *
	 * @return string
	 */
	public static function uri( string $action ): string {
		return rest_url( self::NAMESPACE . '/' . $action );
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
