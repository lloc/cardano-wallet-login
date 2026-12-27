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

// Real WordPress classes for REST requests, responses and errors.
$wp_includes = dirname( __DIR__ ) . '/vendor/roots/wordpress-no-content/wp-includes';

require_once $wp_includes . '/class-wp-error.php';
require_once $wp_includes . '/class-wp-http-response.php';
require_once $wp_includes . '/rest-api/class-wp-rest-response.php';
require_once $wp_includes . '/rest-api/class-wp-rest-request.php';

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

		/**
		 * Roles on the current site.
		 *
		 * @var string[]
		 */
		public $roles = array();
	}
	// phpcs:enable
}
