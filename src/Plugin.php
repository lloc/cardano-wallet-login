<?php
/**
 * Plugin bootstrap.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin;

use lloc\CardanoAddress\Address;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoWalletLogin\Admin\SettingsPage;
use lloc\CardanoWalletLogin\Cli\VerifyCommand;
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Integrations\WooCommerce;
use lloc\CardanoWalletLogin\Login\PayloadValidator;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Privacy\PersonalData;
use lloc\CardanoWalletLogin\Rest\BrowserCookie;
use lloc\CardanoWalletLogin\Rest\Routes;
use lloc\CardanoWalletLogin\Support\Translations;
use lloc\CardanoWalletLogin\TwoFactor\Integration;
use lloc\CardanoWalletLogin\Support\Value;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\Ui\LoginBlock;
use lloc\CardanoWalletLogin\Ui\LoginForm;
use lloc\CardanoWalletLogin\Ui\ProfileSection;
use lloc\CardanoWalletLogin\User\StakeAddresses;

/**
 * Composition root: builds the components and hooks them into WordPress.
 * One factory method per area keeps create() short (docs/specs/decisions.md, 5).
 */
class Plugin {

	public const OPTION_NETWORK = 'cardano_wallet_login_network';

	public const VERSION = '0.1.0';

	/**
	 * Components with their own hooks.
	 *
	 * @var list<Hookable>
	 */
	private array $parts;

	/**
	 * Constructor.
	 *
	 * @param Routes   $routes   REST routes, registered on rest_api_init.
	 * @param Hookable ...$parts Components with their own hooks.
	 */
	public function __construct( private Routes $routes, Hookable ...$parts ) {
		$this->parts = array_values( $parts );
	}

	/**
	 * Builds the plugin with its dependencies.
	 *
	 * @param string $plugin_file Main plugin file.
	 *
	 * @return self
	 */
	public static function create( string $plugin_file ): self {
		$network       = self::network();
		$addresses     = new StakeAddresses();
		$roles         = new RolePolicy();
		$assets        = new Assets( $plugin_file, self::VERSION, $network );
		$challenges    = new Challenges( $network );
		$verifier      = new NativeVerifier( $network );
		$authenticator = self::authenticator( $verifier, $network, $challenges, $addresses, $roles );

		return new self(
			new Routes( $challenges, $authenticator, new BrowserCookie(), $addresses ),
			new Translations( $plugin_file ),
			new LoginForm( $assets ),
			new LoginBlock( $assets ),
			new WooCommerce( $assets ),
			new ProfileSection( $assets, $addresses, $roles ),
			new PersonalData( $addresses ),
			new SettingsPage(),
			new Integration( $challenges, $authenticator, $addresses, $assets ),
			new VerifyCommand( $verifier )
		);
	}

	/**
	 * Hooks the plugin into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this->routes, 'register' ) );

		foreach ( $this->parts as $part ) {
			$part->register();
		}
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

	/**
	 * Login flow: signature, payload, challenge, user.
	 *
	 * @param SignatureVerifierInterface $verifier   Signature verifier.
	 * @param int                        $network    Network the site accepts.
	 * @param Challenges                 $challenges Challenge store.
	 * @param StakeAddresses             $addresses  Linked stake addresses.
	 * @param RolePolicy                 $roles      Roles excluded from wallet login.
	 *
	 * @return WalletAuthenticator
	 */
	private static function authenticator( SignatureVerifierInterface $verifier, int $network, Challenges $challenges, StakeAddresses $addresses, RolePolicy $roles ): WalletAuthenticator {
		return new WalletAuthenticator(
			$verifier,
			new PayloadValidator( Challenges::domain(), $network ),
			$challenges,
			$addresses,
			$roles
		);
	}
}
