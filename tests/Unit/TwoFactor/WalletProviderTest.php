<?php
/**
 * Tests for WalletProvider.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\TwoFactor;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\TwoFactor\Integration;
use lloc\CardanoWalletLogin\TwoFactor\WalletProvider;
use Mockery;
use WP_User;

/**
 * The provider adapts Integration to the Two Factor API.
 */
final class WalletProviderTest extends TestCase {

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		unset( $_POST[ Integration::SIGNATURE_FIELD ], $_POST[ Integration::KEY_FIELD ] );
		parent::tearDown();
	}

	public function test_key_has_no_namespace_and_label_is_translated(): void {
		Functions\when( '_x' )->returnArg();
		$provider = WalletProvider::get_instance();

		$this->assertSame( 'Cardano_Wallet_Login_Two_Factor', $provider->get_key() );
		$this->assertSame( 'Cardano wallet', $provider->get_label() );
	}

	public function test_delegates_to_the_integration(): void {
		$user        = new WP_User();
		$user->ID    = 3;
		$integration = Mockery::mock( Integration::class );
		$integration->allows( 'available' )->with( $user )->andReturn( true );
		$integration->allows( 'authentication_markup' )->with( $user )->andReturn( '<p>fields</p>' );
		$integration->expects( 'validate' )->with( $user, 'aa', 'bb' )->andReturn( true );

		$_POST[ Integration::SIGNATURE_FIELD ] = 'aa';
		$_POST[ Integration::KEY_FIELD ]       = 'bb';
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();

		WalletProvider::use_integration( $integration );
		$provider = WalletProvider::get_instance();

		$this->assertTrue( $provider->is_available_for_user( $user ) );
		$this->assertTrue( $provider->validate_authentication( $user ) );
		$this->expectOutputString( '<p>fields</p>' );
		$provider->authentication_page( $user );
	}

	public function test_refuses_anything_but_a_user(): void {
		WalletProvider::use_integration( Mockery::mock( Integration::class ) );
		$provider = WalletProvider::get_instance();

		$this->assertFalse( $provider->is_available_for_user( 3 ) );
		$this->assertFalse( $provider->validate_authentication( null ) );
	}
}
