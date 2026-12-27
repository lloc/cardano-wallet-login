<?php
/**
 * Tests for the Two Factor integration.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\TwoFactor;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Login\Failure;
use lloc\CardanoWalletLogin\Login\LoginFailed;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\TwoFactor\Integration;
use lloc\CardanoWalletLogin\TwoFactor\WalletProvider;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WP_User;

/**
 * Provider registration, login step and validation.
 */
final class IntegrationTest extends TestCase {

	private const URI = 'https://example.com/wp-login.php?action=validate_2fa';

	/**
	 * Authenticator.
	 *
	 * @var WalletAuthenticator&MockInterface
	 */
	private WalletAuthenticator $authenticator;

	/**
	 * Stake address store.
	 *
	 * @var StakeAddresses&MockInterface
	 */
	private StakeAddresses $addresses;

	/**
	 * Script and style.
	 *
	 * @var Assets&MockInterface
	 */
	private Assets $assets;

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->authenticator = Mockery::mock( WalletAuthenticator::class );
		$this->addresses     = Mockery::mock( StakeAddresses::class );
		$this->assets        = Mockery::mock( Assets::class );

		Functions\when( 'site_url' )->justReturn( self::URI );
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'esc_attr' )->returnArg();
	}

	/**
	 * Integration with a real challenge store.
	 *
	 * @return Integration
	 */
	private function integration(): Integration {
		return new Integration( new Challenges( 0 ), $this->authenticator, $this->addresses, $this->assets );
	}

	/**
	 * A user with an ID.
	 *
	 * @param int $id User ID.
	 *
	 * @return WP_User
	 */
	private static function user( int $id ): WP_User {
		$user     = new WP_User();
		$user->ID = $id;

		return $user;
	}

	public function test_registers_the_provider_file_and_its_class(): void {
		$integration = $this->integration();
		$providers   = $integration->add_provider( array( 'Two_Factor_Totp' => '/totp.php' ) );

		$this->assertArrayHasKey( 'Two_Factor_Totp', $providers );
		$this->assertFileExists( $providers[ Integration::PROVIDER_KEY ] );
		$this->assertSame( WalletProvider::class, $integration->class_name() );
	}

	public function test_hooks_into_two_factor(): void {
		$integration = $this->integration();

		$integration->register();

		$this->assertNotFalse( has_filter( 'two_factor_providers', array( $integration, 'add_provider' ) ) );
		$this->assertNotFalse( has_filter( 'two_factor_provider_classname_' . Integration::PROVIDER_KEY, array( $integration, 'class_name' ) ) );
	}

	/**
	 * Without Two Factor, WalletProvider must stay unloaded: it extends a class
	 * that only Two Factor defines. Own process, because other tests load it.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_registering_does_not_load_the_provider_class(): void {
		$integration = $this->integration();

		$integration->register();
		$integration->add_provider( array() );

		$this->assertFalse( class_exists( WalletProvider::class, false ) );
	}

	public function test_available_once_a_wallet_is_linked(): void {
		$this->addresses->allows( 'of_user' )->with( 3 )->andReturn( array( 'stake_test1uq' ) );
		$this->addresses->allows( 'of_user' )->with( 4 )->andReturn( array() );

		$this->assertTrue( $this->integration()->available( self::user( 3 ) ) );
		$this->assertFalse( $this->integration()->available( self::user( 4 ) ) );
	}

	public function test_login_step_carries_a_challenge_for_the_user(): void {
		$this->assets->expects( 'enqueue' )->once();

		$html = $this->integration()->authentication_markup( self::user( 3 ) );

		$this->assertMatchesRegularExpression( '/data-action="2fa" data-payload-hex="([0-9a-f]+)"/', $html );
		$this->assertStringContainsString( 'name="' . Integration::SIGNATURE_FIELD . '"', $html );
		$this->assertStringContainsString( 'name="' . Integration::KEY_FIELD . '"', $html );

		preg_match( '/data-payload-hex="([0-9a-f]+)"/', $html, $match );
		$payload = json_decode( (string) hex2bin( $match[1] ), true );

		$this->assertIsArray( $payload );
		$this->assertSame( '2fa', $payload['action'] );
		$this->assertSame( self::URI, $payload['uri'] );
	}

	public function test_validate_passes_the_signature_to_the_authenticator(): void {
		$user = self::user( 3 );
		$this->authenticator->expects( 'second_factor' )->with( $user, 'aa', 'bb', self::URI )->andReturn( 'stake_test1uq' );

		$this->assertTrue( $this->integration()->validate( $user, 'aa', 'bb' ) );
	}

	public function test_validate_logs_and_refuses_a_failed_check(): void {
		$this->authenticator->expects( 'second_factor' )->andThrow( new LoginFailed( Failure::UNKNOWN_WALLET, 'second_factor' ) );
		Actions\expectDone( 'cardano_wallet_login_failed' )->once()->with( 'unknown_wallet', 'second_factor' );

		$this->assertFalse( $this->integration()->validate( self::user( 3 ), 'aa', 'bb' ) );
	}

	/**
	 * @param string $signature Submitted signature.
	 * @param string $key       Submitted key.
	 */
	#[DataProvider( 'not_hex_provider' )]
	public function test_validate_refuses_input_that_is_not_hex( string $signature, string $key ): void {
		$this->authenticator->expects( 'second_factor' )->never();

		$this->assertFalse( $this->integration()->validate( self::user( 3 ), $signature, $key ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function not_hex_provider(): array {
		return array(
			'empty signature'   => array( '', 'bb' ),
			'signature not hex' => array( 'zz', 'bb' ),
			'key too long'      => array( 'aa', str_repeat( 'b', 514 ) ),
		);
	}
}
