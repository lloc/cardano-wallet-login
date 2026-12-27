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
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Privacy\PersonalData;
use lloc\CardanoWalletLogin\Rest\BrowserCookie;
use lloc\CardanoWalletLogin\Rest\Routes;
use lloc\CardanoWalletLogin\Support\Value;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\Ui\LoginForm;
use lloc\CardanoWalletLogin\Ui\ProfileSection;
use lloc\CardanoWalletLogin\User\StakeAddresses;

/**
 * Wires the components to WordPress.
 */
class Plugin {

	public const OPTION_NETWORK = 'cardano_wallet_login_network';

	public const VERSION = '0.1.0';

	/**
	 * Constructor.
	 *
	 * @param Routes         $routes  REST routes.
	 * @param LoginForm      $login   Buttons on wp-login.php.
	 * @param ProfileSection $profile Wallets on the profile screen.
	 * @param PersonalData   $privacy Exporter and eraser.
	 */
	public function __construct(
		private Routes $routes,
		private LoginForm $login,
		private ProfileSection $profile,
		private PersonalData $privacy
	) {
	}

	/**
	 * Builds the plugin with its dependencies.
	 *
	 * @param string $plugin_file Main plugin file.
	 *
	 * @return self
	 */
	public static function create( string $plugin_file ): self {
		$network    = self::network();
		$challenges = new Challenges( $network );
		$addresses  = new StakeAddresses();
		$roles      = new RolePolicy();
		$assets     = new Assets( $plugin_file, self::VERSION, $network );

		$authenticator = new WalletAuthenticator(
			new NativeVerifier( $network ),
			new PayloadValidator( Challenges::domain(), $network ),
			$challenges,
			$addresses,
			$roles
		);

		return new self(
			new Routes( $challenges, $authenticator, new BrowserCookie(), $addresses ),
			new LoginForm( $assets ),
			new ProfileSection( $assets, $addresses, $roles ),
			new PersonalData( $addresses )
		);
	}

	/**
	 * Hooks the plugin into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this->routes, 'register' ) );
		$this->login->register();
		$this->profile->register();
		$this->privacy->register();
	}

	/**
	 * Network the site accepts: mainnet unless the network option says testnet.
	 *
	 * @return int
	 */
	public static function network(): int {
		$network = Value::int( get_site_option( self::OPTION_NETWORK, Address::NETWORK_MAINNET ), Address::NETWORK_MAINNET );

		return Address::NETWORK_TESTNET === $network ? Address::NETWORK_TESTNET : Address::NETWORK_MAINNET;
	}
}
