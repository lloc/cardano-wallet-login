<?php
/**
 * Container for the wallet buttons.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Ui;

/**
 * The script fills the container with one button per wallet it finds and
 * leaves it hidden when there is none. Used on wp-login.php, in the block and
 * in the WooCommerce login form.
 */
class LoginButtons {

	/**
	 * Markup of the login container.
	 *
	 * @param bool   $separator  Print "or" above the buttons, below a password form.
	 * @param string $attributes Extra attributes for the container, already escaped.
	 *
	 * @return string
	 */
	public static function markup( bool $separator, string $attributes = 'class="cardano-wallet-login"' ): string {
		$inner = $separator
			? sprintf( '<p class="cardano-wallet-login__separator">%s</p>', esc_html__( 'or', 'cardano-wallet-login' ) )
			: '';

		return sprintf( '<div %s data-action="login" hidden>%s</div>', $attributes, $inner );
	}
}
