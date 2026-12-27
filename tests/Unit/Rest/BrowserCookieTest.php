<?php
/**
 * Tests for BrowserCookie.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Rest;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Rest\BrowserCookie;
use lloc\CardanoWalletLogin\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The pre-session cookie.
 */
final class BrowserCookieTest extends TestCase {

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();
		unset( $_COOKIE[ BrowserCookie::NAME ] );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'is_ssl' )->justReturn( true );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		unset( $_COOKIE[ BrowserCookie::NAME ] );
		parent::tearDown();
	}

	public function test_ensure_sets_a_strict_cookie_once(): void {
		$calls  = array();
		$cookie = new BrowserCookie(
			static function ( string $name, string $value, array $options ) use ( &$calls ): bool {
				$calls[] = array( $name, $value, $options );

				return true;
			}
		);

		$id = $cookie->ensure();

		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $id );
		$this->assertSame( $id, $cookie->ensure() );
		$this->assertCount( 1, $calls );
		$this->assertSame( BrowserCookie::NAME, $calls[0][0] );
		$this->assertTrue( $calls[0][2]['httponly'] );
		$this->assertTrue( $calls[0][2]['secure'] );
		$this->assertSame( 'Lax', $calls[0][2]['samesite'] );
	}

	public function test_current_returns_a_valid_id(): void {
		$id                             = str_repeat( 'a1', 32 );
		$_COOKIE[ BrowserCookie::NAME ] = $id;

		$this->assertSame( $id, ( new BrowserCookie() )->current() );
	}

	/**
	 * @param mixed $value Cookie value.
	 */
	#[DataProvider( 'malformed_provider' )]
	public function test_current_ignores_malformed_values( mixed $value ): void {
		$_COOKIE[ BrowserCookie::NAME ] = $value;

		$this->assertNull( ( new BrowserCookie() )->current() );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function malformed_provider(): array {
		return array(
			'empty'     => array( '' ),
			'too short' => array( str_repeat( 'a', 63 ) ),
			'too long'  => array( str_repeat( 'a', 65 ) ),
			'uppercase' => array( str_repeat( 'A', 64 ) ),
			'not hex'   => array( str_repeat( 'g', 64 ) ),
			'array'     => array( array( str_repeat( 'a', 64 ) ) ),
		);
	}
}
