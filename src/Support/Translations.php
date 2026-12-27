<?php
/**
 * Loads the translations shipped with the plugin.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Support;

use lloc\CardanoWalletLogin\Hookable;

/**
 * WordPress loads translations from wp-content/languages on its own. The files
 * in the plugin's languages folder need load_plugin_textdomain(), on init at
 * the earliest (WordPress 6.7). Script translations are set in Ui\Assets.
 */
class Translations implements Hookable {

	public const DOMAIN = 'cardano-wallet-login';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public function __construct( private string $plugin_file ) {
	}

	/**
	 * Loads the text domain on init.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'load' ) );
	}

	/**
	 * Loads the text domain from the languages folder.
	 *
	 * @return void
	 */
	public function load(): void {
		load_plugin_textdomain( self::DOMAIN, false, dirname( plugin_basename( $this->plugin_file ) ) . '/languages' );
	}
}
