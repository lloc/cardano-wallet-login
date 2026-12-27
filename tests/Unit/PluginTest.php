<?php
/**
 * Tests for Plugin.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\Plugin;
use lloc\CardanoWalletLogin\Rest\Routes;
use lloc\CardanoWalletLogin\Tests\TestCase;
use Mockery;

/**
 * Composition root.
 */
final class PluginTest extends TestCase {

	public function test_register_hooks_the_routes_and_every_part(): void {
		$routes = Mockery::mock( Routes::class );
		$first  = Mockery::mock( Hookable::class );
		$second = Mockery::mock( Hookable::class );
		$first->expects( 'register' )->once();
		$second->expects( 'register' )->once();

		( new Plugin( $routes, $first, $second ) )->register();

		$this->assertNotFalse( has_action( 'rest_api_init', array( $routes, 'register' ) ) );
	}

	public function test_create_builds_without_errors(): void {
		Functions\when( 'is_multisite' )->justReturn( false );

		$this->assertInstanceOf( Plugin::class, Plugin::create( '/plugins/cardano-wallet-login/cardano-wallet-login.php' ) );
	}

	public function test_network_reads_testnet_and_falls_back_to_mainnet(): void {
		Functions\when( 'get_site_option' )->justReturn( '0' );
		$this->assertSame( 0, Plugin::network() );

		Functions\when( 'get_site_option' )->justReturn( 'nonsense' );
		$this->assertSame( 1, Plugin::network() );
	}
}
