<?php
/**
 * Tests for PayloadValidator.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Login;

use lloc\CardanoWalletLogin\Login\Failure;
use lloc\CardanoWalletLogin\Login\LoginFailed;
use lloc\CardanoWalletLogin\Login\PayloadValidator;
use lloc\CardanoWalletLogin\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Checks of the signed payload.
 */
final class PayloadValidatorTest extends TestCase {

	private const URI   = 'https://example.com/wp-json/cardano-wallet-login/v1/login';
	private const NOW   = 1800000000;
	private const NONCE = 'AAAAAAAAAAAAAAAAAAAAAA';

	/**
	 * A valid payload with some fields changed.
	 *
	 * @param array<string, mixed> $changes Fields to override.
	 *
	 * @return string
	 */
	private static function payload( array $changes = array() ): string {
		return (string) json_encode(
			array_merge(
				array(
					'uri'        => self::URI,
					'action'     => 'login',
					'actionText' => 'Log in to example.com',
					'domain'     => 'example.com',
					'network'    => 0,
					'timestamp'  => self::NOW,
					'nonce'      => self::NONCE,
				),
				$changes
			)
		);
	}

	public function test_returns_the_nonce(): void {
		$validator = new PayloadValidator( 'example.com', 0 );

		$this->assertSame( self::NONCE, $validator->nonce( self::payload(), self::URI, 'login', self::NOW ) );
	}

	public function test_accepts_the_edges_of_the_time_window(): void {
		$validator = new PayloadValidator( 'example.com', 0 );
		$old       = self::payload( array( 'timestamp' => self::NOW - PayloadValidator::MAX_AGE ) );
		$future    = self::payload( array( 'timestamp' => self::NOW + PayloadValidator::MAX_CLOCK_SKEW ) );

		$this->assertSame( self::NONCE, $validator->nonce( $old, self::URI, 'login', self::NOW ) );
		$this->assertSame( self::NONCE, $validator->nonce( $future, self::URI, 'login', self::NOW ) );
	}

	/**
	 * @param string $payload Payload to check.
	 * @param string $detail  Expected detail.
	 */
	#[DataProvider( 'invalid_provider' )]
	public function test_rejects( string $payload, string $detail ): void {
		$validator = new PayloadValidator( 'example.com', 0 );

		try {
			$validator->nonce( $payload, self::URI, 'login', self::NOW );
			$this->fail( 'Expected LoginFailed.' );
		} catch ( LoginFailed $failed ) {
			$this->assertSame( Failure::PAYLOAD_INVALID, $failed->failure );
			$this->assertSame( $detail, $failed->detail );
		}
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function invalid_provider(): array {
		return array(
			'too long'        => array( str_repeat( ' ', 1025 ), 'too_long' ),
			'not json'        => array( 'hello', 'not_json' ),
			'other uri'       => array( self::payload( array( 'uri' => 'https://evil.example/login' ) ), 'uri' ),
			'other action'    => array( self::payload( array( 'action' => 'link' ) ), 'action' ),
			'other domain'    => array( self::payload( array( 'domain' => 'evil.example' ) ), 'domain' ),
			'other network'   => array( self::payload( array( 'network' => 1 ) ), 'network' ),
			'network string'  => array( self::payload( array( 'network' => '0' ) ), 'network' ),
			'too old'         => array( self::payload( array( 'timestamp' => self::NOW - 301 ) ), 'timestamp' ),
			'too far ahead'   => array( self::payload( array( 'timestamp' => self::NOW + 61 ) ), 'timestamp' ),
			'timestamp text'  => array( self::payload( array( 'timestamp' => (string) self::NOW ) ), 'timestamp' ),
			'nonce missing'   => array( self::payload( array( 'nonce' => null ) ), 'nonce' ),
			'nonce too short' => array( self::payload( array( 'nonce' => 'abc' ) ), 'nonce' ),
			'nonce bad chars' => array( self::payload( array( 'nonce' => str_repeat( '/', 22 ) ) ), 'nonce' ),
		);
	}
}
