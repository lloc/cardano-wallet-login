<?php
/**
 * Tests for Routes.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Rest;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Login\PayloadValidator;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Rest\BrowserCookie;
use lloc\CardanoWalletLogin\Rest\Routes;
use lloc\CardanoWalletLogin\Tests\Support\WalletSigner;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;
use WP_REST_Request;
use WP_User;

/**
 * Challenges, login, unlinking and the redirect after a login.
 */
final class RoutesTest extends TestCase {

	private const STAKE   = 'stake_test1uq0000000000000000000000000000000000000000000000000';
	private const BROWSER = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	/**
	 * Stake address store.
	 *
	 * @var StakeAddresses&MockInterface
	 */
	private StakeAddresses $addresses;

	/**
	 * Challenge store.
	 *
	 * @var Challenges
	 */
	private Challenges $challenges;

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->addresses  = Mockery::mock( StakeAddresses::class );
		$this->challenges = new Challenges( 0 );
		unset( $_COOKIE[ BrowserCookie::NAME ] );

		Functions\when( 'get_dashboard_url' )->justReturn( 'https://example.com/wp-admin/' );
		Functions\when( 'rest_url' )->alias( static fn ( string $path ): string => 'https://example.com/wp-json/' . $path );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'is_ssl' )->justReturn( true );
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'wp_validate_redirect' )->alias(
			static fn ( string $location, string $fallback ): string => str_starts_with( $location, 'https://example.com/' ) || str_starts_with( $location, '/' )
				? $location
				: $fallback
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		unset( $_COOKIE[ BrowserCookie::NAME ], $_SERVER['REMOTE_ADDR'] );
		parent::tearDown();
	}

	/**
	 * Routes with the mocked store, a real authenticator and a cookie setter that sends nothing.
	 *
	 * @return Routes
	 */
	private function routes(): Routes {
		return new Routes(
			$this->challenges,
			new WalletAuthenticator(
				new NativeVerifier( 0 ),
				new PayloadValidator( 'example.com', 0 ),
				$this->challenges,
				$this->addresses
			),
			new BrowserCookie( static fn (): bool => true ),
			$this->addresses
		);
	}

	/**
	 * A POST /login request with a signed login challenge, issued to self::BROWSER.
	 *
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private function login_request(): WP_REST_Request {
		$wallet    = new WalletSigner( 'a' );
		$challenge = $this->challenges->issue( 'login', Routes::uri( 'login' ), self::BROWSER );
		$signed    = $wallet->sign( $wallet->reward_address(), $challenge->payload );
		$request   = new WP_REST_Request( 'POST', '/' . Routes::REST_NAMESPACE . '/login' );
		$request->set_param( 'signature', $signed['signature'] );
		$request->set_param( 'key', $signed['key'] );
		$request->set_param( 'redirect_to', '' );

		return $request;
	}

	/**
	 * A POST /challenge request.
	 *
	 * @param string $action The action.
	 *
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private static function challenge_request( string $action ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/' . Routes::REST_NAMESPACE . '/challenge' );
		$request->set_param( 'action', $action );

		return $request;
	}

	public function test_link_challenge_needs_a_logged_in_user(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );

		$this->assertFalse( $this->routes()->can_request_challenge( self::challenge_request( 'link' ) ) );
		$this->assertTrue( $this->routes()->can_request_challenge( self::challenge_request( 'login' ) ) );
	}

	public function test_challenge_is_throttled_per_client(): void {
		$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
		$routes                 = $this->routes();

		for ( $i = 0; $i < Challenges::RATE_LIMIT; $i++ ) {
			$this->assertArrayHasKey( 'payloadHex', $routes->challenge( self::challenge_request( 'login' ) )->get_data() );
		}

		$error = $routes->challenge( self::challenge_request( 'login' ) );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( array( 'status' => 429 ), $error->get_error_data() );
	}

	public function test_login_sets_the_auth_cookie_and_fires_wp_login(): void {
		$_COOKIE[ BrowserCookie::NAME ] = self::BROWSER;
		$user                           = new WP_User();
		$user->ID                       = 3;
		$user->user_login               = 'user3';
		$this->addresses->allows( 'find_user' )->andReturn( 3 );
		Functions\when( 'get_user_by' )->justReturn( $user );
		Functions\expect( 'wp_set_current_user' )->once()->with( 3 );
		Functions\expect( 'wp_set_auth_cookie' )->once()->with( 3, false, true );
		Actions\expectDone( 'wp_login' )->once()->with( 'user3', $user );

		$response = $this->routes()->login( $this->login_request() );

		$this->assertSame( array( 'redirect' => 'https://example.com/wp-admin/' ), $response->get_data() );
	}

	public function test_login_without_the_browser_cookie_fails_generically(): void {
		Functions\expect( 'wp_set_auth_cookie' )->never();
		Actions\expectDone( 'cardano_wallet_login_failed' )->once()->with( 'challenge_invalid', '' );

		$error = $this->routes()->login( $this->login_request() );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'cardano_wallet_login_failed', $error->get_error_code() );
		$this->assertSame( array( 'status' => 403 ), $error->get_error_data() );
	}

	/**
	 * A DELETE /link request.
	 *
	 * @param int $user_id User whose address is removed.
	 *
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private static function unlink_request( int $user_id ): WP_REST_Request {
		$request = new WP_REST_Request( 'DELETE', '/' . Routes::REST_NAMESPACE . '/link' );
		$request->set_param( 'user_id', $user_id );
		$request->set_param( 'stake_address', self::STAKE );

		return $request;
	}

	public function test_can_unlink_needs_edit_user_on_that_user(): void {
		Functions\expect( 'current_user_can' )->once()->with( 'edit_user', 7 )->andReturn( false );

		$this->assertFalse( $this->routes()->can_unlink( self::unlink_request( 7 ) ) );
	}

	public function test_can_unlink_refuses_a_missing_user(): void {
		Functions\expect( 'current_user_can' )->never();

		$this->assertFalse( $this->routes()->can_unlink( self::unlink_request( 0 ) ) );
	}

	public function test_unlink_removes_the_address_and_fires_an_action(): void {
		$this->addresses->expects( 'unlink' )->with( 7, self::STAKE )->andReturn( true );
		Actions\expectDone( 'cardano_wallet_login_unlinked' )->once()->with( 7, self::STAKE );

		$response = $this->routes()->unlink( self::unlink_request( 7 ) );

		$this->assertSame( array( 'unlinked' => true ), $response->get_data() );
	}

	public function test_unlink_reports_an_unknown_address(): void {
		$this->addresses->expects( 'unlink' )->andReturn( false );
		Actions\expectDone( 'cardano_wallet_login_unlinked' )->never();

		$this->assertSame( array( 'unlinked' => false ), $this->routes()->unlink( self::unlink_request( 7 ) )->get_data() );
	}

	/**
	 * @param string $expected  Expected URL.
	 * @param string $requested Requested redirect.
	 */
	#[DataProvider( 'redirect_provider' )]
	public function test_redirect_keeps_only_local_targets( string $expected, string $requested ): void {
		$this->assertSame( $expected, Routes::redirect( $requested, new WP_User() ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function redirect_provider(): array {
		return array(
			'no target'      => array( 'https://example.com/wp-admin/', '' ),
			'local target'   => array( 'https://example.com/shop/', 'https://example.com/shop/' ),
			'foreign target' => array( 'https://example.com/wp-admin/', 'https://evil.example/' ),
		);
	}

	public function test_redirect_applies_login_redirect_and_checks_its_result(): void {
		$user = new WP_User();

		Filters\expectApplied( 'login_redirect' )
			->once()
			->with( 'https://example.com/wp-admin/', '', $user )
			->andReturn( 'https://evil.example/' );

		$this->assertSame( 'https://example.com/wp-admin/', Routes::redirect( '', $user ) );
	}
}
