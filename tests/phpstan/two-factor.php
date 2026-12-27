<?php
/**
 * Stubs of the Two Factor plugin (WordPress/two-factor) for PHPStan, limited
 * to what WalletProvider uses.
 *
 * @package CardanoWalletLogin
 */

// phpcs:disable

/**
 * Base class of all providers.
 */
abstract class Two_Factor_Provider {

	protected function __construct() {
	}

	/**
	 * @return static
	 */
	public static function get_instance() {
	}

	/**
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * @return string
	 */
	public function get_key() {
	}

	/**
	 * @param WP_User $user
	 * @return void
	 */
	abstract public function authentication_page( $user );

	/**
	 * @param WP_User $user
	 * @return bool
	 */
	abstract public function validate_authentication( $user );

	/**
	 * @param WP_User $user
	 * @return bool
	 */
	abstract public function is_available_for_user( $user );
}
