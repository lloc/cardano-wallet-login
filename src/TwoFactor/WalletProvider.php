<?php
/**
 * Cardano wallet as a Two Factor provider.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\TwoFactor;

use lloc\CardanoWalletLogin\Support\Value;
use Two_Factor_Provider;
use WP_User;

/**
 * Loaded by the Two Factor plugin only, because it extends Two_Factor_Provider.
 * The work happens in Integration; this class adapts it to the provider API.
 * Parameters stay untyped, as in the parent class.
 */
class WalletProvider extends Two_Factor_Provider {

	public const KEY = 'Cardano_Wallet_Login_Two_Factor';

	/**
	 * Set by Integration before Two Factor creates the provider.
	 *
	 * @var Integration|null
	 */
	private static ?Integration $integration = null;

	/**
	 * Hands the integration to the provider.
	 *
	 * @param Integration $integration The integration.
	 *
	 * @return void
	 */
	public static function use_integration( Integration $integration ): void {
		self::$integration = $integration;
	}

	/**
	 * Key without namespace, for forms and user meta.
	 *
	 * @return string
	 */
	public function get_key() {
		return self::KEY;
	}

	/**
	 * Name in the profile and on the login screen.
	 *
	 * @return string
	 */
	public function get_label() {
		return _x( 'Cardano wallet', 'Provider label', 'cardano-wallet-login' );
	}

	/**
	 * Prints the fields of the login step.
	 *
	 * @param mixed $user User from the password step.
	 *
	 * @return void
	 */
	public function authentication_page( $user ) {
		if ( self::$integration instanceof Integration && $user instanceof WP_User ) {
			echo self::$integration->authentication_markup( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Integration.
		}
	}

	/**
	 * Checks the submitted signature. Two Factor has verified its login nonce
	 * and applies its rate limit before it calls this.
	 *
	 * @param mixed $user User from the password step.
	 *
	 * @return bool
	 */
	public function validate_authentication( $user ) {
		if ( ! self::$integration instanceof Integration || ! $user instanceof WP_User ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Two Factor checks its login nonce first.
		$signature = sanitize_text_field( wp_unslash( Value::string( $_POST[ Integration::SIGNATURE_FIELD ] ?? '' ) ) );
		$key       = sanitize_text_field( wp_unslash( Value::string( $_POST[ Integration::KEY_FIELD ] ?? '' ) ) );
		// phpcs:enable

		return self::$integration->validate( $user, $signature, $key );
	}

	/**
	 * Available once the user has linked a wallet.
	 *
	 * @param mixed $user The user.
	 *
	 * @return bool
	 */
	public function is_available_for_user( $user ) {
		return self::$integration instanceof Integration && $user instanceof WP_User && self::$integration->available( $user );
	}
}
