<?php
/**
 * Pre-session cookie that binds a challenge to a browser.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Rest;

/**
 * A random ID in an HttpOnly cookie, set when a challenge is issued. Only a
 * hash of it is stored, so a challenge cannot be redeemed from another browser
 * (login CSRF).
 */
class BrowserCookie {

	public const NAME = 'cardano_wallet_login_browser';

	/**
	 * Constructor.
	 *
	 * @param \Closure(string, string, array<string, mixed>): bool|null $setter Sets the cookie, setcookie() by default.
	 */
	public function __construct( private ?\Closure $setter = null ) {
	}

	/**
	 * The ID from the request, or null.
	 *
	 * @return string|null
	 */
	public function current(): ?string {
		$value = isset( $_COOKIE[ self::NAME ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::NAME ] ) ) : '';

		return 1 === preg_match( '/^[a-f0-9]{64}$/', $value ) ? $value : null;
	}

	/**
	 * The current ID, or a new one sent with the response.
	 *
	 * @return string
	 */
	public function ensure(): string {
		$id = $this->current();

		if ( null !== $id ) {
			return $id;
		}

		$id     = bin2hex( random_bytes( 32 ) );
		$setter = $this->setter ?? static fn ( string $name, string $value, array $options ): bool => setcookie( $name, $value, $options ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie

		$setter(
			self::NAME,
			$id,
			array(
				'expires'  => time() + 2 * HOUR_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::NAME ] = $id;

		return $id;
	}
}
