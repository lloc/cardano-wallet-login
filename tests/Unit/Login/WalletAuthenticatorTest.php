<?php
/**
 * Tests for WalletAuthenticator.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Login;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Login\Failure;
use lloc\CardanoWalletLogin\Login\LoginFailed;
use lloc\CardanoWalletLogin\Login\PayloadValidator;
use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Tests\Support\WalletSigner;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use WP_User;

/**
 * The login and link flow with real signatures and the native verifier.
 */
final class WalletAuthenticatorTest extends TestCase {

	private const LOGIN_URI      = 'https://example.com/wp-json/cardano-wallet-login/v1/login';
	private const LINK_URI       = 'https://example.com/wp-json/cardano-wallet-login/v1/link';
	private const TWO_FACTOR_URI = 'https://example.com/wp-login.php?action=validate_2fa';
	private const BROWSER        = 'browser-one';

	/**
	 * Challenge store.
	 *
	 * @var Challenges
	 */
	private Challenges $challenges;

	/**
	 * Stake addresses, mocked.
	 *
	 * @var StakeAddresses&\Mockery\MockInterface
	 */
	private $addresses;

	/**
	 * Unit under test.
	 *
	 * @var WalletAuthenticator
	 */
	private WalletAuthenticator $authenticator;

	/**
	 * The test wallet.
	 *
	 * @var WalletSigner
	 */
	private WalletSigner $wallet;

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->challenges    = new Challenges( 0 );
		$this->addresses     = \Mockery::mock( StakeAddresses::class );
		$this->wallet        = new WalletSigner( 'a' );
		$this->authenticator = new WalletAuthenticator(
			new NativeVerifier( 0 ),
			new PayloadValidator( 'example.com', 0 ),
			$this->challenges,
			$this->addresses
		);

		Functions\when( 'is_multisite' )->justReturn( false );
	}

	/**
	 * A user stand-in.
	 *
	 * @param int $id User ID.
	 *
	 * @return WP_User
	 */
	private static function user( int $id ): WP_User {
		$user             = new WP_User();
		$user->ID         = $id;
		$user->user_login = 'user' . $id;

		return $user;
	}

	/**
	 * Issues a challenge and signs it with the wallet's reward address.
	 *
	 * @param string   $action  Challenge action.
	 * @param string   $uri     Endpoint URI.
	 * @param int|null $user_id Bound user.
	 *
	 * @return array{signature: string, key: string}
	 */
	private function signed_challenge( string $action, string $uri, ?int $user_id = null ): array {
		$challenge = $this->challenges->issue( $action, $uri, self::BROWSER, $user_id );

		return $this->wallet->sign( $this->wallet->reward_address(), $challenge->payload );
	}

	/**
	 * Asserts that a call fails with a reason.
	 *
	 * @param Failure  $expected Expected reason.
	 * @param callable $call     The call.
	 */
	private function assert_fails( Failure $expected, callable $call ): void {
		try {
			$call();
			$this->fail( 'Expected LoginFailed.' );
		} catch ( LoginFailed $failed ) {
			$this->assertSame( $expected, $failed->failure, $failed->detail );
		}
	}

	public function test_login_returns_the_linked_user(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );
		$user   = self::user( 3 );
		$this->addresses->shouldReceive( 'find_user' )
			->once()
			->with( $this->wallet->reward_address()->to_bech32() )
			->andReturn( 3 );
		Functions\expect( 'get_user_by' )->once()->with( 'id', 3 )->andReturn( $user );

		$result = $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER );

		$this->assertSame( $user, $result );
	}

	public function test_login_cannot_be_replayed(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );
		$this->addresses->shouldReceive( 'find_user' )->andReturn( 3 );
		Functions\when( 'get_user_by' )->justReturn( self::user( 3 ) );

		$this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER );

		$this->assert_fails(
			Failure::CHALLENGE_INVALID,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_from_another_browser_fails(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );

		$this->assert_fails(
			Failure::CHALLENGE_INVALID,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, 'browser-two' )
		);
	}

	public function test_login_requires_the_stake_key(): void {
		$challenge = $this->challenges->issue( 'login', self::LOGIN_URI, self::BROWSER );
		$signed    = $this->wallet->sign( $this->wallet->enterprise_address(), $challenge->payload );

		$this->assert_fails(
			Failure::STAKE_KEY_REQUIRED,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_rejects_a_broken_signature(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );

		$this->assert_fails(
			Failure::SIGNATURE_INVALID,
			fn () => $this->authenticator->login( 'ab' . $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_rejects_a_challenge_for_another_endpoint(): void {
		$signed = $this->signed_challenge( 'login', self::LINK_URI );

		$this->assert_fails(
			Failure::PAYLOAD_INVALID,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_rejects_an_unknown_wallet(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );
		$this->addresses->shouldReceive( 'find_user' )->andReturn( null );

		$this->assert_fails(
			Failure::UNKNOWN_WALLET,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_respects_blocking_plugins(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );
		$this->addresses->shouldReceive( 'find_user' )->andReturn( 3 );
		Functions\when( 'get_user_by' )->justReturn( self::user( 3 ) );
		Filters\expectApplied( 'wp_authenticate_user' )->once()->andReturn( null );

		$this->assert_fails(
			Failure::NOT_ALLOWED,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_refuses_a_spam_user_on_multisite(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );
		$user   = self::user( 3 );
		$this->addresses->shouldReceive( 'find_user' )->andReturn( 3 );
		Functions\when( 'get_user_by' )->justReturn( $user );
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\expect( 'is_user_spammy' )->once()->with( $user )->andReturn( true );

		$this->assert_fails(
			Failure::NOT_ALLOWED,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_login_respects_the_allowed_user_filter(): void {
		$signed = $this->signed_challenge( 'login', self::LOGIN_URI );
		$this->addresses->shouldReceive( 'find_user' )->andReturn( 3 );
		Functions\when( 'get_user_by' )->justReturn( self::user( 3 ) );
		Filters\expectApplied( 'cardano_wallet_login_allowed_user' )->once()->andReturn( false );

		$this->assert_fails(
			Failure::NOT_ALLOWED,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_link_stores_the_stake_address(): void {
		Functions\when( 'get_user_by' )->justReturn( self::user( 9 ) );
		$signed = $this->signed_challenge( 'link', self::LINK_URI, 9 );
		$stake  = $this->wallet->reward_address()->to_bech32();
		$this->addresses->shouldReceive( 'link' )->once()->with( 9, $stake )->andReturn( true );
		Actions\expectDone( 'cardano_wallet_login_linked' )->once()->with( 9, $stake );

		$this->assertSame( $stake, $this->authenticator->link( 9, $signed['signature'], $signed['key'], self::LINK_URI, self::BROWSER ) );
	}

	public function test_link_with_a_challenge_of_another_user_fails(): void {
		Functions\when( 'get_user_by' )->justReturn( self::user( 10 ) );
		$signed = $this->signed_challenge( 'link', self::LINK_URI, 9 );

		$this->assert_fails(
			Failure::CHALLENGE_INVALID,
			fn () => $this->authenticator->link( 10, $signed['signature'], $signed['key'], self::LINK_URI, self::BROWSER )
		);
	}

	public function test_link_refuses_a_wallet_of_another_user(): void {
		Functions\when( 'get_user_by' )->justReturn( self::user( 9 ) );
		$signed = $this->signed_challenge( 'link', self::LINK_URI, 9 );
		$this->addresses->shouldReceive( 'link' )->andReturn( false );

		$this->assert_fails(
			Failure::ALREADY_LINKED,
			fn () => $this->authenticator->link( 9, $signed['signature'], $signed['key'], self::LINK_URI, self::BROWSER )
		);
	}

	public function test_login_refuses_an_excluded_role(): void {
		$signed      = $this->signed_challenge( 'login', self::LOGIN_URI );
		$user        = self::user( 3 );
		$user->roles = array( 'administrator' );
		$this->addresses->shouldReceive( 'find_user' )->andReturn( 3 );
		Functions\when( 'get_user_by' )->justReturn( $user );
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );

		$this->assert_fails(
			Failure::NOT_ALLOWED,
			fn () => $this->authenticator->login( $signed['signature'], $signed['key'], self::LOGIN_URI, self::BROWSER )
		);
	}

	public function test_link_refuses_an_excluded_role_before_redeeming_the_challenge(): void {
		$user        = self::user( 9 );
		$user->roles = array( 'administrator' );
		Functions\when( 'get_user_by' )->justReturn( $user );
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		$signed = $this->signed_challenge( 'link', self::LINK_URI, 9 );
		$this->addresses->shouldReceive( 'link' )->never();

		$this->assert_fails(
			Failure::NOT_ALLOWED,
			fn () => $this->authenticator->link( 9, $signed['signature'], $signed['key'], self::LINK_URI, self::BROWSER )
		);
	}

	/**
	 * A second-factor challenge for a user, signed by the test wallet.
	 *
	 * @param int $user_id User from the password step.
	 *
	 * @return array{signature: string, key: string}
	 */
	private function signed_second_factor( int $user_id ): array {
		$challenge = $this->challenges->issue( '2fa', self::TWO_FACTOR_URI, WalletAuthenticator::second_factor_browser( $user_id ), $user_id );

		return $this->wallet->sign( $this->wallet->reward_address(), $challenge->payload );
	}

	public function test_second_factor_accepts_a_linked_wallet(): void {
		$signed = $this->signed_second_factor( 5 );
		$stake  = $this->wallet->reward_address()->to_bech32();
		$this->addresses->shouldReceive( 'of_user' )->with( 5 )->andReturn( array( $stake ) );

		$this->assertSame( $stake, $this->authenticator->second_factor( self::user( 5 ), $signed['signature'], $signed['key'], self::TWO_FACTOR_URI ) );
	}

	public function test_second_factor_refuses_a_wallet_of_someone_else(): void {
		$signed = $this->signed_second_factor( 5 );
		$this->addresses->shouldReceive( 'of_user' )->with( 5 )->andReturn( array( 'stake_test1uqother' ) );

		$this->assert_fails(
			Failure::UNKNOWN_WALLET,
			fn () => $this->authenticator->second_factor( self::user( 5 ), $signed['signature'], $signed['key'], self::TWO_FACTOR_URI )
		);
	}

	public function test_second_factor_refuses_a_challenge_of_another_user(): void {
		$signed = $this->signed_second_factor( 6 );
		$this->addresses->shouldReceive( 'of_user' )->never();

		$this->assert_fails(
			Failure::CHALLENGE_INVALID,
			fn () => $this->authenticator->second_factor( self::user( 5 ), $signed['signature'], $signed['key'], self::TWO_FACTOR_URI )
		);
	}

	public function test_second_factor_refuses_a_login_challenge(): void {
		$signed = $this->signed_challenge( 'login', self::TWO_FACTOR_URI );

		$this->assert_fails(
			Failure::PAYLOAD_INVALID,
			fn () => $this->authenticator->second_factor( self::user( 5 ), $signed['signature'], $signed['key'], self::TWO_FACTOR_URI )
		);
	}

	public function test_second_factor_ignores_excluded_roles(): void {
		$user        = self::user( 5 );
		$user->roles = array( 'administrator' );
		$signed      = $this->signed_second_factor( 5 );
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		$this->addresses->shouldReceive( 'of_user' )->andReturn( array( $this->wallet->reward_address()->to_bech32() ) );

		$this->assertNotSame( '', $this->authenticator->second_factor( $user, $signed['signature'], $signed['key'], self::TWO_FACTOR_URI ) );
	}

	public function test_link_allows_an_excluded_role_while_two_factor_is_active(): void {
		$user        = self::user( 9 );
		$user->roles = array( 'administrator' );
		$auth        = new WalletAuthenticator(
			new NativeVerifier( 0 ),
			new PayloadValidator( 'example.com', 0 ),
			$this->challenges,
			$this->addresses,
			new RolePolicy( true )
		);
		Functions\when( 'get_user_by' )->justReturn( $user );
		Functions\when( 'get_site_option' )->justReturn( array( 'administrator' ) );
		$signed = $this->signed_challenge( 'link', self::LINK_URI, 9 );
		$this->addresses->shouldReceive( 'link' )->once()->andReturn( true );

		$this->assertNotSame( '', $auth->link( 9, $signed['signature'], $signed['key'], self::LINK_URI, self::BROWSER ) );
	}
}
