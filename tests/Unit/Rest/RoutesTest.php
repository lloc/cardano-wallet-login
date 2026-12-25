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
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Rest\BrowserCookie;
use lloc\CardanoWalletLogin\Rest\Routes;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use Mockery;
use Mockery\MockInterface;
use WP_REST_Request;
use WP_User;

/**
 * Unlinking and the redirect after a login.
 */
final class RoutesTest extends TestCase {

	private const STAKE = 'stake_test1uq0000000000000000000000000000000000000000000000000';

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

		Functions\when( 'admin_url' )->justReturn( 'https://example.com/wp-admin/' );
		Functions\when( 'wp_validate_redirect' )->alias(
			static fn ( string $location, string $fallback ): string => str_starts_with( $location, 'https://example.com/' ) || str_starts_with( $location, '/' )
				? $location
				: $fallback
		);
	}

	/**
	 * Routes with the mocked store.
	 *
	 * @return Routes
	 */
	private function routes(): Routes {
		return new Routes(
			new Challenges( 0 ),
			Mockery::mock( WalletAuthenticator::class ),
			new BrowserCookie(),
			$this->addresses
		);
	}

	/**
	 * A DELETE /link request.
	 *
	 * @param int $user_id User whose address is removed.
	 *
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private static function unlink_request( int $user_id ): WP_REST_Request {
		$request = new WP_REST_Request( 'DELETE', '/' . Routes::NAMESPACE . '/link' );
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

	public function test_redirect_defaults_to_the_dashboard(): void {
		$this->assertSame( 'https://example.com/wp-admin/', Routes::redirect( '', new WP_User() ) );
	}

	public function test_redirect_keeps_a_local_target(): void {
		$this->assertSame( 'https://example.com/shop/', Routes::redirect( 'https://example.com/shop/', new WP_User() ) );
	}

	public function test_redirect_drops_a_foreign_target(): void {
		$this->assertSame( 'https://example.com/wp-admin/', Routes::redirect( 'https://evil.example/', new WP_User() ) );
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
