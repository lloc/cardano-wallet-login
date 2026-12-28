<?php
/**
 * Issues and redeems challenges.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Challenge;

use lloc\CardanoWalletLogin\Support\Value;

/**
 * Challenges in the CIP-93 style: uri, action, actionText, timestamp, plus
 * domain, network and a nonce. Each nonce is stored for a few minutes, bound
 * to the browser that asked for it (and to the user for linking), and can be
 * redeemed once.
 */
class Challenges {

	public const TTL = 300;

	public const RATE_LIMIT  = 10;
	public const RATE_WINDOW = 60;

	private const TRANSIENT_PREFIX = 'cardano_wallet_login_challenge_';
	private const RATE_PREFIX      = 'cardano_wallet_login_rate_';
	private const CACHE_GROUP      = 'cardano_wallet_login';

	/**
	 * Constructor.
	 *
	 * @param int $network Address network the site expects (0 testnet, 1 mainnet).
	 */
	public function __construct( private int $network ) {
	}

	/**
	 * Creates and stores a challenge.
	 *
	 * @param string   $action     The action the signature is for, for example "login".
	 * @param string   $uri        Endpoint that redeems the challenge.
	 * @param string   $browser_id Random ID from the pre-session cookie.
	 * @param int|null $user_id    User the challenge is bound to, for linking.
	 *
	 * @return Challenge
	 */
	public function issue( string $action, string $uri, string $browser_id, ?int $user_id = null ): Challenge {
		$nonce   = rtrim( strtr( base64_encode( random_bytes( 16 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$payload = array(
			'uri'        => $uri,
			'action'     => $action,
			'actionText' => self::action_text( $action ),
			'domain'     => self::domain(),
			'network'    => $this->network,
			'timestamp'  => time(),
			'nonce'      => $nonce,
		);

		set_transient(
			self::TRANSIENT_PREFIX . $nonce,
			array(
				'action'  => $action,
				'browser' => hash( 'sha256', $browser_id ),
				'user_id' => $user_id,
			),
			self::TTL
		);

		return new Challenge( $nonce, (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Counts a challenge request of a client and says if it is over the limit.
	 * Each challenge is a stored row, so anonymous clients must not issue
	 * them without bound. The count starts again with every clock minute.
	 *
	 * shortcut: keyed by REMOTE_ADDR, so behind a proxy all visitors share one
	 * limit (raise it with the filter) and IPv6 clients can rotate addresses;
	 * move to a /64 or proxy-aware key when that shows up in the logs.
	 *
	 * @param string $client Client IP address.
	 * @param int    $now    Current Unix time.
	 *
	 * @return bool True if the client asked too often.
	 */
	public function throttled( string $client, int $now ): bool {
		$limit = Value::int( apply_filters( 'cardano_wallet_login_rate_limit', self::RATE_LIMIT, $client ), self::RATE_LIMIT );

		if ( $limit < 1 ) {
			return false;
		}

		$key   = self::RATE_PREFIX . intdiv( $now, self::RATE_WINDOW ) . '_' . hash( 'sha256', $client );
		$count = Value::int( get_transient( $key ) );

		if ( $count >= $limit ) {
			return true;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return false;
	}

	/**
	 * Redeems a challenge once.
	 *
	 * @param string   $nonce      Nonce from the signed payload.
	 * @param string   $action     Action the caller expects.
	 * @param string   $browser_id Random ID from the pre-session cookie.
	 * @param int|null $user_id    User the challenge must be bound to, null for login.
	 *
	 * @return bool True if the challenge existed, matched and is now used up.
	 */
	public function redeem( string $nonce, string $action, string $browser_id, ?int $user_id = null ): bool {
		$key = self::TRANSIENT_PREFIX . $nonce;

		// With a persistent object cache this makes the single use atomic.
		if ( ! wp_cache_add( 'lock_' . $nonce, 1, self::CACHE_GROUP, self::TTL ) ) {
			return false;
		}

		$stored = get_transient( $key );

		// Without one, only the request that deletes the row wins.
		if ( ! delete_transient( $key ) || ! is_array( $stored ) ) {
			return false;
		}

		$stored_action  = $stored['action'] ?? null;
		$stored_browser = $stored['browser'] ?? null;
		$stored_user    = $stored['user_id'] ?? null;

		return $stored_action === $action
			&& is_string( $stored_browser )
			&& hash_equals( $stored_browser, hash( 'sha256', $browser_id ) )
			&& $stored_user === $user_id;
	}

	/**
	 * Host of the site, without port.
	 *
	 * @return string
	 */
	public static function domain(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Readable text for the wallet.
	 *
	 * @param string $action Action of the challenge.
	 *
	 * @return string
	 */
	private static function action_text( string $action ): string {
		$site = self::domain();

		return match ( $action ) {
			/* translators: %s: site host name */
			'link'  => sprintf( __( 'Connect this wallet to your account on %s', 'cardano-wallet-login' ), $site ),
			/* translators: %s: site host name */
			'2fa'   => sprintf( __( 'Confirm your login to %s', 'cardano-wallet-login' ), $site ),
			/* translators: %s: site host name */
			default => sprintf( __( 'Log in to %s', 'cardano-wallet-login' ), $site ),
		};
	}
}
