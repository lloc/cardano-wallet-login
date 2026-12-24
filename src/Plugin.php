<?php
/**
 * Plugin bootstrap.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Login\PayloadValidator;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Rest\BrowserCookie;
use lloc\CardanoWalletLogin\Rest\Routes;
use lloc\CardanoWalletLogin\User\StakeAddresses;

/**
 * Wires the components to WordPress.
 */
class Plugin {

	public const OPTION_NETWORK = 'cardano_wallet_login_network';

	/**
	 * Constructor.
	 *
	 * @param Routes $routes REST routes.
	 */
	public function __construct( private Routes $routes ) {
	}

	/**
	 * Builds the plugin with its dependencies.
	 *
	 * @return self
	 */
	public static function create(): self {
		$network    = self::network();
		$challenges = new Challenges( $network );

		$authenticator = new WalletAuthenticator(
			new NativeVerifier( $network ),
			new PayloadValidator( Challenges::domain(), $network ),
			$challenges,
			new StakeAddresses()
		);

		return new self( new Routes( $challenges, $authenticator, new BrowserCookie() ) );
	}

	/**
	 * Hooks the plugin into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this->routes, 'register' ) );
	}

	/**
	 * Network the site accepts: mainnet unless the network option says testnet.
	 *
	 * @return int
	 */
	public static function network(): int {
		$network = (int) get_site_option( self::OPTION_NETWORK, Address::NETWORK_MAINNET );

		return Address::NETWORK_TESTNET === $network ? Address::NETWORK_TESTNET : Address::NETWORK_MAINNET;
	}
}
