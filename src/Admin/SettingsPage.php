<?php
/**
 * Settings screen.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Admin;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Plugin;
use lloc\CardanoWalletLogin\Support\Value;

/**
 * Network and excluded roles. On a multisite the page sits under Network
 * Admin, Settings and saves network options through its own handler, because
 * the Settings API only saves site options. On a single site it is a normal
 * Settings API page; get_site_option() reads the same options there.
 */
class SettingsPage implements Hookable {

	public const SLUG   = 'cardano-wallet-login';
	public const GROUP  = 'cardano_wallet_login';
	public const ACTION = 'cardano_wallet_login_settings';

	/**
	 * Adds the page and, on a single site, registers the settings.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( is_multisite() ) {
			add_action( 'network_admin_menu', array( $this, 'add_network_page' ) );
			add_action( 'network_admin_edit_' . self::ACTION, array( $this, 'save_network' ) );

			return;
		}

		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Settings, Cardano Wallet Login on a single site.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Cardano Wallet Login', 'cardano-wallet-login' ),
			__( 'Cardano Wallet Login', 'cardano-wallet-login' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Network Admin, Settings, Cardano Wallet Login on a multisite.
	 *
	 * @return void
	 */
	public function add_network_page(): void {
		add_submenu_page(
			'settings.php',
			__( 'Cardano Wallet Login', 'cardano-wallet-login' ),
			__( 'Cardano Wallet Login', 'cardano-wallet-login' ),
			'manage_network_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers both options for options.php on a single site.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Plugin::OPTION_NETWORK,
			array(
				'type'              => 'integer',
				'default'           => Address::NETWORK_MAINNET,
				'sanitize_callback' => array( self::class, 'sanitize_network' ),
			)
		);

		register_setting(
			self::GROUP,
			RolePolicy::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_roles' ),
			)
		);
	}

	/**
	 * Saves the network options. Runs on network_admin_edit_{action}.
	 *
	 * @return void
	 */
	public function save_network(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage options for this network.', 'cardano-wallet-login' ), 403 );
		}

		check_admin_referer( self::ACTION );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The sanitize methods below check every value.
		update_site_option( Plugin::OPTION_NETWORK, self::sanitize_network( wp_unslash( $_POST[ Plugin::OPTION_NETWORK ] ?? null ) ) );
		update_site_option( RolePolicy::OPTION, $this->sanitize_roles( wp_unslash( $_POST[ RolePolicy::OPTION ] ?? array() ) ) );
		// phpcs:enable

		$this->redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'updated' => 'true',
				),
				network_admin_url( 'settings.php' )
			)
		);
	}

	/**
	 * Mainnet unless the value says testnet.
	 *
	 * @param mixed $value Submitted value.
	 *
	 * @return int
	 */
	public static function sanitize_network( mixed $value ): int {
		return Address::NETWORK_TESTNET === Value::int( $value, Address::NETWORK_MAINNET )
			? Address::NETWORK_TESTNET
			: Address::NETWORK_MAINNET;
	}

	/**
	 * Only selectable role slugs, each once.
	 *
	 * @param mixed $value Submitted value.
	 *
	 * @return list<string>
	 */
	public function sanitize_roles( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$known = array_keys( $this->selectable_roles() );

		return array_values( array_unique( array_intersect( array_filter( $value, 'is_string' ), $known ) ) );
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render(): void {
		$network  = Plugin::network();
		$excluded = RolePolicy::stored_roles();
		$multi    = is_multisite();

		echo '<div class="wrap"><h1>' . esc_html__( 'Cardano Wallet Login', 'cardano-wallet-login' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, set by the redirect after saving.
		if ( $multi && isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cardano-wallet-login' ) . '</p></div>';
		}

		if ( $multi ) {
			printf( '<form method="post" action="%s">', esc_url( network_admin_url( 'edit.php?action=' . self::ACTION ) ) );
			wp_nonce_field( self::ACTION );
		} else {
			echo '<form method="post" action="options.php">';
			settings_fields( self::GROUP );
		}

		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">' . esc_html__( 'Cardano network', 'cardano-wallet-login' ) . '</th><td><fieldset>';
		foreach ( $this->networks() as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s" value="%2$d"%3$s> %4$s</label><br>',
				esc_attr( Plugin::OPTION_NETWORK ),
				(int) $value,
				checked( $network, $value, false ),
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Wallets must use the same network. Stake addresses differ between networks, so a wallet linked on one network does not log in on the other.', 'cardano-wallet-login' ) . '</p>';
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Roles without wallet login', 'cardano-wallet-login' ) . '</th><td><fieldset>';
		foreach ( $this->selectable_roles() as $slug => $name ) {
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %4$s</label><br>',
				esc_attr( RolePolicy::OPTION ),
				esc_attr( $slug ),
				checked( in_array( $slug, $excluded, true ), true, false ),
				esc_html( translate_user_role( $name ) )
			);
		}
		echo '<p class="description">' . esc_html__( 'Users with one of these roles keep logging in with their password. With the Two Factor plugin they can use a linked wallet as a second factor. Excluding Administrator also excludes super admins.', 'cardano-wallet-login' ) . '</p>';
		echo '</fieldset></td></tr>';

		echo '</table>';
		submit_button();
		echo '</form></div>';
	}

	/**
	 * The roles of this site plus stored ones it does not know, for example a
	 * role of another site in the network, so that saving does not drop them.
	 *
	 * @return array<string, string>
	 */
	private function selectable_roles(): array {
		$stored = RolePolicy::stored_roles();

		return $this->roles() + array_combine( $stored, $stored );
	}

	/**
	 * Role slugs and names. On a multisite these are the roles of the main
	 * site, which is where the network admin screens run.
	 *
	 * @return array<string, string>
	 */
	protected function roles(): array {
		$roles = array();

		foreach ( wp_roles()->get_names() as $slug => $name ) {
			if ( is_string( $slug ) ) {
				$roles[ $slug ] = $name;
			}
		}

		return $roles;
	}

	/**
	 * Selectable networks.
	 *
	 * @return array<int, string>
	 */
	private function networks(): array {
		return array(
			Address::NETWORK_MAINNET => __( 'Mainnet', 'cardano-wallet-login' ),
			Address::NETWORK_TESTNET => __( 'Testnet (preprod, preview)', 'cardano-wallet-login' ),
		);
	}

	/**
	 * Redirects and ends the request.
	 *
	 * @param string $url Target.
	 *
	 * @return void
	 */
	protected function redirect( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}
}
