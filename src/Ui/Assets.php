<?php
/**
 * Script and style of the front end.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Ui;

use lloc\CardanoWalletLogin\Rest\Routes;

/**
 * Registers and enqueues the wallet script. No build step: a plain script
 * that uses wp.apiFetch and wp.i18n.
 */
class Assets {

	public const HANDLE = 'cardano-wallet-login';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Main plugin file.
	 * @param string $version     Asset version.
	 * @param int    $network     Network the site accepts (0 testnet, 1 mainnet).
	 */
	public function __construct(
		private string $plugin_file,
		private string $version,
		private int $network
	) {
	}

	/**
	 * Enqueues script and style with the configuration for the page. The first
	 * call decides the redirect.
	 *
	 * @param string $redirect_to Page to open after a login, may be empty.
	 *
	 * @return void
	 */
	public function enqueue( string $redirect_to = '' ): void {
		// Once per page: several blocks, or a block on a page with a login form.
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style(
			self::HANDLE,
			plugins_url( 'assets/css/wallet-login.css', $this->plugin_file ),
			array(),
			$this->version
		);

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/wallet-login.js', $this->plugin_file ),
			array( 'wp-api-fetch', 'wp-i18n' ),
			$this->version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_add_inline_script( self::HANDLE, 'window.cardanoWalletLoginConfig = ' . wp_json_encode( $this->config( $redirect_to ) ) . ';', 'before' );
		wp_set_script_translations( self::HANDLE, 'cardano-wallet-login', dirname( $this->plugin_file ) . '/languages' );
	}

	/**
	 * Data the script needs.
	 *
	 * @param string $redirect_to Page to open after a login, may be empty.
	 *
	 * @return array{namespace: string, restUrl: string, network: int, redirectTo: string}
	 */
	public function config( string $redirect_to = '' ): array {
		return array(
			'namespace'  => Routes::REST_NAMESPACE,
			'restUrl'    => rest_url( Routes::REST_NAMESPACE ),
			'network'    => $this->network,
			'redirectTo' => $redirect_to,
		);
	}
}
