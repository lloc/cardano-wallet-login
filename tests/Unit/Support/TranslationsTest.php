<?php
/**
 * Tests for Translations.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Support;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Support\Translations;
use lloc\CardanoWalletLogin\Tests\TestCase;

/**
 * Text domain loading.
 */
final class TranslationsTest extends TestCase {

	public function test_loads_on_init(): void {
		$translations = new Translations( '/plugins/cardano-wallet-login/cardano-wallet-login.php' );

		$translations->register();

		$this->assertNotFalse( has_action( 'init', array( $translations, 'load' ) ) );
	}

	public function test_load_uses_the_languages_folder_of_the_plugin(): void {
		Functions\when( 'plugin_basename' )->justReturn( 'cardano-wallet-login/cardano-wallet-login.php' );
		Functions\expect( 'load_plugin_textdomain' )
			->once()
			->with( 'cardano-wallet-login', false, 'cardano-wallet-login/languages' );

		( new Translations( '/plugins/cardano-wallet-login/cardano-wallet-login.php' ) )->load();
	}

	public function test_every_translation_has_a_compiled_file_for_php_and_the_script(): void {
		$languages = dirname( __DIR__, 3 ) . '/languages';
		$script    = md5( 'assets/js/wallet-login.js' );

		foreach ( array( 'de_DE', 'it_IT' ) as $locale ) {
			$this->assertFileExists( "{$languages}/cardano-wallet-login-{$locale}.po" );
			$this->assertFileExists( "{$languages}/cardano-wallet-login-{$locale}.mo" );
			$this->assertFileExists( "{$languages}/cardano-wallet-login-{$locale}-{$script}.json" );
		}
	}
}
