<?php
/**
 * Cardano wallets on the profile screen.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Ui;

use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use WP_User;

/**
 * Lists the linked stake addresses with a remove button. On the own profile,
 * the script adds one "Connect" button per wallet: a wallet can only be linked
 * by the user who signs with it.
 */
class ProfileSection implements Hookable {

	/**
	 * Constructor.
	 *
	 * @param Assets         $assets    Script and style.
	 * @param StakeAddresses $addresses Linked stake addresses.
	 * @param RolePolicy     $roles     Roles excluded from wallet login.
	 */
	public function __construct(
		private Assets $assets,
		private StakeAddresses $addresses,
		private RolePolicy $roles = new RolePolicy()
	) {
	}

	/**
	 * Hooks into the profile screens.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
	}

	/**
	 * Enqueues the assets on profile.php and user-edit.php.
	 *
	 * @param string $hook_suffix Current admin page.
	 *
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( in_array( $hook_suffix, array( 'profile.php', 'user-edit.php' ), true ) ) {
			$this->assets->enqueue();
		}
	}

	/**
	 * Prints the section.
	 *
	 * @param WP_User $user The user being edited.
	 *
	 * @return void
	 */
	public function render( WP_User $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}

		$own       = get_current_user_id() === $user->ID;
		$addresses = $this->addresses->of_user( $user->ID );

		echo '<h2>' . esc_html__( 'Cardano wallets', 'cardano-wallet-login' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tr><th scope="row">';
		echo esc_html__( 'Linked stake addresses', 'cardano-wallet-login' );
		echo '</th><td>';

		echo '<ul class="cardano-wallet-login__addresses">';
		foreach ( $addresses as $address ) {
			printf(
				'<li><code>%1$s</code> <button type="button" class="button-link button-link-delete" data-cardano-unlink="%2$s" data-user="%3$d">%4$s</button></li>',
				esc_html( $address ),
				esc_attr( $address ),
				(int) $user->ID,
				esc_html__( 'Remove', 'cardano-wallet-login' )
			);
		}
		echo '</ul>';

		// Always printed: CSS hides it while the list has items, so it shows after the last removal.
		echo '<p class="description cardano-wallet-login__empty">' . esc_html__( 'No wallet linked yet.', 'cardano-wallet-login' ) . '</p>';

		if ( $own && $this->roles->only_second_factor( $user ) ) {
			echo '<p class="description">' . esc_html__( 'Your role cannot log in with a wallet alone. A linked wallet works as a second factor.', 'cardano-wallet-login' ) . '</p>';
			echo '<div class="cardano-wallet-login" data-action="link"></div>';
		} elseif ( $own && $this->roles->allows( $user ) ) {
			echo '<div class="cardano-wallet-login" data-action="link"></div>';
		} elseif ( $own ) {
			echo '<p class="description">' . esc_html__( 'Wallet login is not available for your role on this site.', 'cardano-wallet-login' ) . '</p>';
		}

		echo '</td></tr></table>';
	}
}
