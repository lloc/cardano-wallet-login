<?php
/**
 * Tests for PersonalData.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Privacy;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Privacy\PersonalData;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use Mockery;
use Mockery\MockInterface;
use WP_User;

/**
 * Exporter and eraser.
 */
final class PersonalDataTest extends TestCase {

	private const EMAIL  = 'dennis@example.com';
	private const STAKE1 = 'stake_test1uq0000000000000000000000000000000000000000000000000';
	private const STAKE2 = 'stake_test1uq1111111111111111111111111111111111111111111111111';

	/**
	 * Stake address store.
	 *
	 * @var StakeAddresses&MockInterface
	 */
	private StakeAddresses $addresses;

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->addresses = Mockery::mock( StakeAddresses::class );
	}

	/**
	 * Lets get_user_by() find user 6 by the test address only.
	 *
	 * @return void
	 */
	private static function known_user(): void {
		$user     = new WP_User();
		$user->ID = 6;

		Functions\when( 'get_user_by' )->alias(
			static fn ( string $field, string $value ) => 'email' === $field && self::EMAIL === $value ? $user : false
		);
	}

	public function test_registers_exporter_and_eraser_under_one_id(): void {
		$data      = new PersonalData( $this->addresses );
		$exporters = $data->add_exporter( array( 'other' => array() ) );
		$erasers   = $data->add_eraser( array() );

		$this->assertArrayHasKey( 'other', $exporters );
		$this->assertSame( array( $data, 'export' ), $exporters[ PersonalData::ID ]['callback'] );
		$this->assertSame( array( $data, 'erase' ), $erasers[ PersonalData::ID ]['callback'] );
	}

	public function test_export_lists_each_stake_address(): void {
		self::known_user();
		$this->addresses->allows( 'of_user' )->with( 6 )->andReturn( array( self::STAKE1, self::STAKE2 ) );

		$result = ( new PersonalData( $this->addresses ) )->export( self::EMAIL );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 2, $result['data'] );
		$this->assertSame( 'cardano-wallet-login-2', $result['data'][1]['item_id'] );
		$this->assertSame( self::STAKE2, $result['data'][1]['data'][0]['value'] );
	}

	public function test_export_of_an_unknown_email_is_empty(): void {
		self::known_user();
		$this->addresses->expects( 'of_user' )->never();

		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			( new PersonalData( $this->addresses ) )->export( 'nobody@example.com' )
		);
	}

	public function test_erase_unlinks_every_address(): void {
		self::known_user();
		$this->addresses->allows( 'of_user' )->with( 6 )->andReturn( array( self::STAKE1, self::STAKE2 ) );
		$this->addresses->expects( 'unlink' )->with( 6, self::STAKE1 )->andReturn( true );
		$this->addresses->expects( 'unlink' )->with( 6, self::STAKE2 )->andReturn( true );
		Actions\expectDone( 'cardano_wallet_login_unlinked' )->twice();

		$result = ( new PersonalData( $this->addresses ) )->erase( self::EMAIL );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
	}

	public function test_erase_without_addresses_removes_nothing(): void {
		self::known_user();
		$this->addresses->allows( 'of_user' )->andReturn( array() );

		$this->assertFalse( ( new PersonalData( $this->addresses ) )->erase( self::EMAIL )['items_removed'] );
	}

	public function test_suggests_privacy_policy_text(): void {
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\expect( 'wp_add_privacy_policy_content' )
			->once()
			->with( 'Cardano Wallet Login', \Mockery::on( static fn ( string $text ): bool => str_contains( $text, 'public on the Cardano blockchain' ) ) );

		( new PersonalData( $this->addresses ) )->add_policy_text();
	}
}
