<?php
/**
 * Tests for ProfileSection.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Ui;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\Ui\ProfileSection;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use Mockery;
use WP_User;

/**
 * Wallets on the profile screen.
 */
final class ProfileSectionTest extends TestCase {

	private const STAKE = 'stake_test1uq0000000000000000000000000000000000000000000000000';

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'esc_html' )->returnArg();
		Functions\when( 'esc_attr' )->returnArg();
	}

	/**
	 * A user with an ID.
	 *
	 * @param int          $id    User ID.
	 * @param list<string> $roles Roles on the current site.
	 *
	 * @return WP_User
	 */
	private static function user( int $id, array $roles = array() ): WP_User {
		$user        = new WP_User();
		$user->ID    = $id;
		$user->roles = $roles;

		return $user;
	}

	/**
	 * Renders the section and returns the output.
	 *
	 * @param int          $viewer    Current user.
	 * @param int          $edited    User being edited.
	 * @param list<string> $addresses Linked addresses.
	 * @param list<string> $roles     Roles of the edited user.
	 *
	 * @return string
	 */
	private function render( int $viewer, int $edited, array $addresses, array $roles = array() ): string {
		Functions\when( 'get_current_user_id' )->justReturn( $viewer );

		$store = Mockery::mock( StakeAddresses::class );
		$store->allows( 'of_user' )->with( $edited )->andReturn( $addresses );

		ob_start();
		( new ProfileSection( Mockery::mock( Assets::class ), $store ) )->render( self::user( $edited, $roles ) );

		return (string) ob_get_clean();
	}

	public function test_own_profile_lists_addresses_and_offers_to_connect(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$html = $this->render( 3, 3, array( self::STAKE ) );

		$this->assertStringContainsString( '<code>' . self::STAKE . '</code>', $html );
		$this->assertStringContainsString( 'data-cardano-unlink="' . self::STAKE . '" data-user="3"', $html );
		$this->assertStringContainsString( 'data-action="link"', $html );
		// The empty note follows the list directly, so the CSS sibling rule hides it.
		$this->assertStringContainsString( '</ul><p class="description cardano-wallet-login__empty">', $html );
	}

	public function test_admin_can_remove_but_not_connect_for_another_user(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		$html = $this->render( 1, 3, array( self::STAKE ) );

		$this->assertStringContainsString( 'data-user="3"', $html );
		$this->assertStringNotContainsString( 'data-action="link"', $html );
	}

	public function test_empty_list_says_so(): void {
		Functions\when( 'current_user_can' )->justReturn( true );

		// No whitespace inside an empty list, or :empty would not match.
		$this->assertStringContainsString( '<ul class="cardano-wallet-login__addresses"></ul><p class="description cardano-wallet-login__empty">No wallet linked yet.', $this->render( 3, 3, array() ) );
	}

	public function test_nothing_without_edit_user(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->assertSame( '', $this->render( 2, 3, array( self::STAKE ) ) );
	}

	public function test_enqueue_only_on_profile_screens(): void {
		$assets = Mockery::mock( Assets::class );
		$assets->expects( 'enqueue' )->twice();
		$section = new ProfileSection( $assets, Mockery::mock( StakeAddresses::class ) );

		$section->enqueue( 'profile.php' );
		$section->enqueue( 'user-edit.php' );
		$section->enqueue( 'index.php' );
	}

	public function test_excluded_role_sees_a_note_instead_of_connect(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'get_site_option' )->justReturn( array( 'subscriber' ) );

		$html = $this->render( 3, 3, array(), array( 'subscriber' ) );

		$this->assertStringNotContainsString( 'data-action="link"', $html );
		$this->assertStringContainsString( 'not available for your role', $html );
	}

	public function test_excluded_role_can_link_as_second_factor_while_two_factor_is_active(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		Functions\when( 'get_current_user_id' )->justReturn( 3 );

		$store = Mockery::mock( StakeAddresses::class );
		$store->allows( 'of_user' )->andReturn( array() );

		ob_start();
		( new ProfileSection( Mockery::mock( Assets::class ), $store, new RolePolicy( true ) ) )->render( self::user( 3, array( 'administrator' ) ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-action="link"', $html );
		$this->assertStringContainsString( 'works as a second factor', $html );
	}
}
