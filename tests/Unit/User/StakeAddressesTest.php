<?php
/**
 * Tests for StakeAddresses.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\User;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\User\StakeAddresses;

/**
 * Stake addresses in user meta.
 */
final class StakeAddressesTest extends TestCase {

	private const STAKE = 'stake_test1uq0000000000000000000000000000000000000000000000000';

	public function test_find_user_searches_network_wide(): void {
		Functions\expect( 'get_users' )
			->once()
			->with(
				\Mockery::on(
					static fn ( array $args ): bool => 0 === $args['blog_id']
						&& StakeAddresses::META_KEY === $args['meta_key']
						&& self::STAKE === $args['meta_value']
				)
			)
			->andReturn( array( '12' ) );

		$this->assertSame( 12, ( new StakeAddresses() )->find_user( self::STAKE ) );
	}

	public function test_find_user_returns_null_for_none_or_several(): void {
		$addresses = new StakeAddresses();

		Functions\when( 'get_users' )->justReturn( array() );
		$this->assertNull( $addresses->find_user( self::STAKE ) );

		Functions\when( 'get_users' )->justReturn( array( 1, 2 ) );
		$this->assertNull( $addresses->find_user( self::STAKE ) );
	}

	public function test_find_user_accepts_a_duplicate_row_of_one_user(): void {
		Functions\when( 'get_users' )->justReturn( array( '5', '5' ) );

		$this->assertSame( 5, ( new StakeAddresses() )->find_user( self::STAKE ) );
	}

	public function test_link_steps_back_if_another_user_was_faster(): void {
		Functions\expect( 'get_users' )->twice()->andReturn( array(), array( 5, 6 ) );
		Functions\expect( 'add_user_meta' )->once()->andReturn( 99 );
		Functions\expect( 'delete_user_meta' )->once()->with( 5, StakeAddresses::META_KEY, self::STAKE )->andReturn( true );

		$this->assertFalse( ( new StakeAddresses() )->link( 5, self::STAKE ) );
	}

	public function test_link_adds_meta_for_a_new_address(): void {
		Functions\expect( 'get_users' )->twice()->andReturn( array(), array( 5 ) );
		Functions\expect( 'add_user_meta' )->once()->with( 5, StakeAddresses::META_KEY, self::STAKE )->andReturn( 99 );

		$this->assertTrue( ( new StakeAddresses() )->link( 5, self::STAKE ) );
	}

	public function test_link_refuses_an_address_of_another_user(): void {
		Functions\when( 'get_users' )->justReturn( array( 6 ) );
		Functions\expect( 'add_user_meta' )->never();

		$this->assertFalse( ( new StakeAddresses() )->link( 5, self::STAKE ) );
	}

	public function test_link_is_idempotent_for_the_same_user(): void {
		Functions\when( 'get_users' )->justReturn( array( 5 ) );
		Functions\expect( 'add_user_meta' )->never();

		$this->assertTrue( ( new StakeAddresses() )->link( 5, self::STAKE ) );
	}

	public function test_of_user_keeps_only_strings(): void {
		Functions\when( 'get_user_meta' )->justReturn( array( self::STAKE, 7, array() ) );

		$this->assertSame( array( self::STAKE ), ( new StakeAddresses() )->of_user( 5 ) );
	}

	public function test_unlink_deletes_the_meta_value(): void {
		Functions\expect( 'delete_user_meta' )->once()->with( 5, StakeAddresses::META_KEY, self::STAKE )->andReturn( true );

		$this->assertTrue( ( new StakeAddresses() )->unlink( 5, self::STAKE ) );
	}

	public function test_nothing_happens_without_a_valid_user(): void {
		Functions\expect( 'get_users' )->never();
		Functions\expect( 'add_user_meta' )->never();
		Functions\expect( 'get_user_meta' )->never();
		Functions\expect( 'delete_user_meta' )->never();
		$addresses = new StakeAddresses();

		$this->assertFalse( $addresses->link( 0, self::STAKE ) );
		$this->assertSame( array(), $addresses->of_user( 0 ) );
		$this->assertFalse( $addresses->unlink( 0, self::STAKE ) );
	}
}
