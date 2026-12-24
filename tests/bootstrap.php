<?php
/**
 * PHPUnit bootstrap: Composer autoloader and minimal WordPress stand-ins.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! class_exists( 'WP_User' ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting
	/**
	 * Minimal stand-in for WP_User.
	 */
	class WP_User {
		/**
		 * User ID.
		 *
		 * @var int
		 */
		public $ID = 0;

		/**
		 * Login name.
		 *
		 * @var string
		 */
		public $user_login = '';
	}
	// phpcs:enable
}
