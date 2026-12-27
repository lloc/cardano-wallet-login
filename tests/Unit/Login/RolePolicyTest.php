<?php
/**
 * Tests for RolePolicy.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Login;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Tests\TestCase;
use WP_User;

/**
 * Roles excluded from wallet login.
 */
final class RolePolicyTest extends TestCase {

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'is_multisite' )->justReturn( false );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		WP_User::$site_roles = array();
		parent::tearDown();
	}

	/**
	 * A user with roles.
	 *
	 * @param list<string> $roles Roles on the current site.
	 *
	 * @return WP_User
	 */
	private static function user( array $roles ): WP_User {
		$user        = new WP_User();
		$user->ID    = 4;
		$user->roles = $roles;

		return $user;
	}

	public function test_everyone_is_allowed_by_default(): void {
		$this->assertSame( array(), ( new RolePolicy() )->excluded_roles() );
		$this->assertTrue( ( new RolePolicy() )->allows( self::user( array( 'administrator' ) ) ) );
	}

	public function test_excluded_role_is_refused_and_others_pass(): void {
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator', 'editor' ) );
		$policy = new RolePolicy();

		$this->assertFalse( $policy->allows( self::user( array( 'editor' ) ) ) );
		$this->assertTrue( $policy->allows( self::user( array( 'subscriber' ) ) ) );
	}

	public function test_option_ignores_values_that_are_not_role_slugs(): void {
		Functions\when( 'get_site_option' )->justReturn( array( 'editor', 5, array( 'x' ) ) );

		$this->assertSame( array( 'editor' ), ( new RolePolicy() )->excluded_roles() );
	}

	public function test_broken_option_means_no_exclusions(): void {
		Functions\when( 'get_site_option' )->justReturn( 'administrator' );

		$this->assertSame( array(), ( new RolePolicy() )->excluded_roles() );
	}

	public function test_filter_can_add_roles(): void {
		Filters\expectApplied( 'cardano_wallet_login_excluded_roles' )->once()->with( array() )->andReturn( array( 'shop_manager' ) );

		$this->assertFalse( ( new RolePolicy() )->allows( self::user( array( 'shop_manager' ) ) ) );
	}

	public function test_a_role_on_another_site_counts_on_multisite(): void {
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_super_admin' )->justReturn( false );
		Functions\when( 'get_blogs_of_user' )->justReturn(
			array(
				1 => (object) array( 'userblog_id' => 1 ),
				2 => (object) array( 'userblog_id' => 2 ),
			)
		);

		WP_User::$site_roles = array(
			1 => array( 'subscriber' ),
			2 => array( 'administrator' ),
		);
		$this->assertFalse( ( new RolePolicy() )->allows( self::user( array( 'subscriber' ) ) ) );

		WP_User::$site_roles = array( 2 => array( 'editor' ) );
		$this->assertTrue( ( new RolePolicy() )->allows( self::user( array( 'subscriber' ) ) ) );
	}

	public function test_super_admin_counts_as_administrator_on_multisite(): void {
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'get_blogs_of_user' )->justReturn( array() );
		Functions\expect( 'is_super_admin' )->once()->with( 4 )->andReturn( true );

		$this->assertFalse( ( new RolePolicy() )->allows( self::user( array() ) ) );
	}

	public function test_excluded_role_can_link_only_as_second_factor(): void {
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		$admin = self::user( array( 'administrator' ) );

		$with    = new RolePolicy( true );
		$without = new RolePolicy( false );

		$this->assertFalse( $with->allows( $admin ) );
		$this->assertTrue( $with->allows_linking( $admin ) );
		$this->assertTrue( $with->only_second_factor( $admin ) );
		$this->assertFalse( $without->allows_linking( $admin ) );
		$this->assertFalse( $without->only_second_factor( $admin ) );
	}

	public function test_allowed_role_is_never_second_factor_only(): void {
		$this->assertFalse( ( new RolePolicy( true ) )->only_second_factor( self::user( array( 'editor' ) ) ) );
	}

	public function test_detects_two_factor_by_its_main_class(): void {
		$this->assertFalse( ( new RolePolicy() )->second_factor_available() );
	}
}
