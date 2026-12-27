<?php
/**
 * Tests for Assets.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Ui;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\Ui\Assets;

/**
 * Script, style and configuration.
 */
final class AssetsTest extends TestCase {

	public function test_enqueue_adds_script_style_config_and_translations(): void {
		$inline = '';

		Functions\when( 'wp_script_is' )->justReturn( false );
		Functions\when( 'rest_url' )->alias( static fn ( string $path ): string => 'https://example.com/wp-json/' . $path );
		Functions\when( 'plugins_url' )->alias( static fn ( string $path ): string => 'https://example.com/wp-content/plugins/cwl/' . $path );
		Functions\expect( 'wp_enqueue_style' )->once()->with( Assets::HANDLE, 'https://example.com/wp-content/plugins/cwl/assets/css/wallet-login.css', array(), '0.1.0' );
		Functions\expect( 'wp_enqueue_script' )
			->once()
			->with(
				Assets::HANDLE,
				'https://example.com/wp-content/plugins/cwl/assets/js/wallet-login.js',
				array( 'wp-api-fetch', 'wp-i18n' ),
				'0.1.0',
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		Functions\expect( 'wp_add_inline_script' )->once()->andReturnUsing(
			static function ( string $handle, string $data, string $position ) use ( &$inline ): bool {
				$inline = $position . ' ' . $data;

				return true;
			}
		);
		Functions\expect( 'wp_set_script_translations' )->once()->with( Assets::HANDLE, 'cardano-wallet-login', '/plugins/cwl/languages' );

		( new Assets( '/plugins/cwl/cardano-wallet-login.php', '0.1.0', 0 ) )->enqueue( '/wp-admin/edit.php' );

		$this->assertSame(
			'before window.cardanoWalletLoginConfig = {"namespace":"cardano-wallet-login\/v1","restUrl":"https:\/\/example.com\/wp-json\/cardano-wallet-login\/v1","network":0,"redirectTo":"\/wp-admin\/edit.php"};',
			$inline
		);
	}

	public function test_enqueue_runs_once_per_page(): void {
		Functions\when( 'wp_script_is' )->justReturn( true );
		Functions\expect( 'wp_enqueue_script' )->never();
		Functions\expect( 'wp_add_inline_script' )->never();

		( new Assets( '/plugins/cwl/cardano-wallet-login.php', '0.1.0', 0 ) )->enqueue();
	}
}
