<?php
/**
 * WooCommerce login form.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Integrations;

use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\Ui\LoginButtons;

/**
 * Adds the wallet buttons to the login form of My Account and the checkout,
 * instead of a shortcode (docs/specs/decisions.md). Without WooCommerce the
 * hooks never fire.
 */
class WooCommerce implements Hookable {

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Script and style.
	 */
	public function __construct( private Assets $assets ) {
	}

	/**
	 * Hooks into the login form and the assets.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_login_form', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueues the assets where WooCommerce shows its login form.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( is_user_logged_in() || ! self::shows_login_form() ) {
			return;
		}

		$my_account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';

		$this->assets->enqueue( is_string( $my_account ) ? $my_account : '' );
	}

	/**
	 * Prints the container inside the login form.
	 *
	 * @return void
	 */
	public function render(): void {
		echo LoginButtons::markup( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in LoginButtons.
	}

	/**
	 * My Account or the checkout.
	 *
	 * @return bool
	 */
	private static function shows_login_form(): bool {
		return ( function_exists( 'is_account_page' ) && is_account_page() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() );
	}
}
