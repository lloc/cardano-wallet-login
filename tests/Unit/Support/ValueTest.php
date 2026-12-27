<?php
/**
 * Tests for Value.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Support;

use lloc\CardanoWalletLogin\Support\Value;
use lloc\CardanoWalletLogin\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Narrowing mixed values.
 */
final class ValueTest extends TestCase {

	/**
	 * @param int   $expected Expected result.
	 * @param mixed $value    Value to narrow.
	 * @param int   $fallback Fallback.
	 */
	#[DataProvider( 'int_provider' )]
	public function test_int( int $expected, mixed $value, int $fallback ): void {
		$this->assertSame( $expected, Value::int( $value, $fallback ) );
	}

	/**
	 * @return array<string, array{int, mixed, int}>
	 */
	public static function int_provider(): array {
		return array(
			'integer'        => array( 7, 7, 1 ),
			'zero string'    => array( 0, '0', 1 ),
			'numeric string' => array( 12, '12', 1 ),
			'false'          => array( 1, false, 1 ),
			'text'           => array( 1, 'abc', 1 ),
			'array'          => array( 1, array( 5 ), 1 ),
			'null'           => array( 1, null, 1 ),
		);
	}

	/**
	 * @param string $expected Expected result.
	 * @param mixed  $value    Value to narrow.
	 * @param string $fallback Fallback.
	 */
	#[DataProvider( 'string_provider' )]
	public function test_string( string $expected, mixed $value, string $fallback ): void {
		$this->assertSame( $expected, Value::string( $value, $fallback ) );
	}

	/**
	 * @return array<string, array{string, mixed, string}>
	 */
	public static function string_provider(): array {
		return array(
			'string'  => array( 'a', 'a', '/' ),
			'array'   => array( '/', array( 'a' ), '/' ),
			'integer' => array( '/', 5, '/' ),
		);
	}

	public function test_fallbacks_default_to_empty_values(): void {
		$this->assertSame( 0, Value::int( null ) );
		$this->assertSame( '', Value::string( null ) );
	}
}
