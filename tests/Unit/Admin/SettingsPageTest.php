<?php
/**
 * Tests for SettingsPage.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Admin\SettingsPage;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Plugin;
use lloc\CardanoWalletLogin\Tests\Support\TestableSettingsPage;
use lloc\CardanoWalletLogin\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Network and excluded roles.
 */
final class SettingsPageTest extends TestCase {

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		unset( $_POST[ Plugin::OPTION_NETWORK ], $_POST[ RolePolicy::OPTION ], $_GET['updated'] );
		parent::tearDown();
	}

	/**
	 * A page with fixed roles that records the redirect.
	 *
	 * @return TestableSettingsPage
	 */
	private static function page(): TestableSettingsPage {
		return new TestableSettingsPage();
	}

	public function test_registers_network_hooks_on_multisite(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		$page = self::page();

		$page->register();

		$this->assertNotFalse( has_action( 'network_admin_menu', array( $page, 'add_network_page' ) ) );
		$this->assertNotFalse( has_action( 'network_admin_edit_' . SettingsPage::ACTION, array( $page, 'save_network' ) ) );
		$this->assertFalse( has_action( 'admin_menu', array( $page, 'add_page' ) ) );
	}

	public function test_registers_settings_api_hooks_on_a_single_site(): void {
		Functions\when( 'is_multisite' )->justReturn( false );
		$page = self::page();

		$page->register();

		$this->assertNotFalse( has_action( 'admin_menu', array( $page, 'add_page' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( $page, 'register_settings' ) ) );
	}

	/**
	 * @param int   $expected Expected network ID.
	 * @param mixed $value    Submitted value.
	 */
	#[DataProvider( 'network_provider' )]
	public function test_sanitize_network_accepts_testnet_and_defaults_to_mainnet( int $expected, mixed $value ): void {
		$this->assertSame( $expected, SettingsPage::sanitize_network( $value ) );
	}

	/**
	 * @return array<string, array{int, mixed}>
	 */
	public static function network_provider(): array {
		return array(
			'testnet'         => array( 0, '0' ),
			'mainnet'         => array( 1, '1' ),
			'unknown network' => array( 1, '7' ),
			'null'            => array( 1, null ),
			'array'           => array( 1, array( 0 ) ),
		);
	}

	public function test_sanitize_roles_keeps_known_slugs_once(): void {
		$this->assertSame(
			array( 'administrator', 'editor' ),
			self::page()->sanitize_roles( array( 'administrator', 'editor', 'editor', 'ghost', 5, array( 'x' ) ) )
		);
		$this->assertSame( array(), self::page()->sanitize_roles( 'administrator' ) );
	}

	public function test_sanitize_roles_keeps_stored_roles_of_other_sites(): void {
		Functions\when( 'get_site_option' )->justReturn( array( 'shop_manager' ) );

		$this->assertSame( array( 'shop_manager' ), self::page()->sanitize_roles( array( 'shop_manager', 'ghost' ) ) );
	}

	public function test_save_network_checks_nonce_saves_and_redirects(): void {
		$_POST[ Plugin::OPTION_NETWORK ] = '0';
		$_POST[ RolePolicy::OPTION ]     = array( 'administrator', 'ghost' );
		$saved                           = array();

		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'check_admin_referer' )->once()->with( SettingsPage::ACTION );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'update_site_option' )->alias(
			static function ( string $name, $value ) use ( &$saved ): bool {
				$saved[ $name ] = $value;

				return true;
			}
		);
		Functions\when( 'network_admin_url' )->alias( static fn ( string $path ): string => 'https://example.com/wp-admin/network/' . $path );
		Functions\when( 'add_query_arg' )->alias( static fn ( array $args, string $url ): string => $url . '?' . http_build_query( $args ) );

		$page = self::page();
		$page->save_network();

		$this->assertSame(
			array(
				Plugin::OPTION_NETWORK => 0,
				RolePolicy::OPTION     => array( 'administrator' ),
			),
			$saved
		);
		$this->assertSame( 'https://example.com/wp-admin/network/settings.php?page=cardano-wallet-login&updated=true', $page->redirected_to );
	}

	public function test_save_network_without_capability_stops(): void {
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\expect( 'wp_die' )->once()->andThrow( new \RuntimeException( 'died' ) );
		Functions\expect( 'update_site_option' )->never();

		$this->expectExceptionMessage( 'died' );

		self::page()->save_network();
	}

	public function test_save_network_without_roles_clears_them(): void {
		$_POST[ Plugin::OPTION_NETWORK ] = '1';
		$saved                           = array();

		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'update_site_option' )->alias(
			static function ( string $name, $value ) use ( &$saved ): bool {
				$saved[ $name ] = $value;

				return true;
			}
		);
		Functions\when( 'network_admin_url' )->justReturn( '' );
		Functions\when( 'add_query_arg' )->justReturn( '' );

		self::page()->save_network();

		$this->assertSame( array(), $saved[ RolePolicy::OPTION ] );
	}

	public function test_render_marks_the_current_values(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'get_site_option' )->alias(
			static fn ( string $name, $fallback = false ) => array(
				Plugin::OPTION_NETWORK => 0,
				RolePolicy::OPTION     => array( 'editor', 'shop_manager' ),
			)[ $name ] ?? $fallback
		);
		// Roles added by code must not end up in the option.
		\Brain\Monkey\Filters\expectApplied( 'cardano_wallet_login_excluded_roles' )->never();
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'esc_html' )->returnArg();
		Functions\when( 'esc_attr' )->returnArg();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'network_admin_url' )->alias( static fn ( string $path ): string => '/wp-admin/network/' . $path );
		Functions\when( 'translate_user_role' )->returnArg();
		Functions\when( 'checked' )->alias( static fn ( $a, $b ): string => $a === $b ? ' checked' : '' );
		Functions\expect( 'wp_nonce_field' )->once()->with( SettingsPage::ACTION );
		Functions\expect( 'submit_button' )->once();

		ob_start();
		self::page()->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'action="/wp-admin/network/edit.php?action=cardano_wallet_login_settings"', $html );
		$this->assertStringContainsString( 'value="0" checked', $html );
		$this->assertStringContainsString( 'value="editor" checked', $html );
		$this->assertStringContainsString( 'value="shop_manager" checked', $html );
		$this->assertStringNotContainsString( 'value="administrator" checked', $html );
	}
}
