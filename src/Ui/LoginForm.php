<?php
/**
 * Wallet buttons on wp-login.php.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Ui;

use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\Support\Value;

/**
 * Adds a container to the login form. The script fills it with one button per
 * wallet it finds and leaves it hidden when there is none.
 */
class LoginForm implements Hookable {

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Script and style.
	 */
	public function __construct( private Assets $assets ) {
	}

	/**
	 * Hooks into the login screen.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'login_form', array( $this, 'render' ) );
	}

	/**
	 * Enqueues the assets. The redirect is checked again on the server.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, as on wp-login.php.
		$redirect_to = sanitize_url( wp_unslash( Value::string( $_REQUEST['redirect_to'] ?? '' ) ) );

		$this->assets->enqueue( $redirect_to );
	}

	/**
	 * Prints the container.
	 *
	 * @return void
	 */
	public function render(): void {
		printf(
			'<div class="cardano-wallet-login" data-action="login" hidden><p class="cardano-wallet-login__separator">%s</p></div>',
			esc_html__( 'or', 'cardano-wallet-login' )
		);
	}
}
