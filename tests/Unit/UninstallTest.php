<?php
/**
 * Tests for uninstall.php.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;

/**
 * Data removed with the plugin.
 */
final class UninstallTest extends TestCase {

	public function test_uninstall_removes_addresses_and_settings(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'cardano-wallet-login/cardano-wallet-login.php' );
		}

		Functions\expect( 'delete_metadata' )->once()->with( 'user', 0, 'cardano_wallet_login_stake', '', true );
		Functions\expect( 'delete_site_option' )->once()->with( 'cardano_wallet_login_network' );
		Functions\expect( 'delete_site_option' )->once()->with( 'cardano_wallet_login_excluded_roles' );

		require dirname( __DIR__, 2 ) . '/uninstall.php';
	}
}
