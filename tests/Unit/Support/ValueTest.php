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

/**
 * Narrowing mixed values.
 */
final class ValueTest extends TestCase {

	public function test_int_keeps_integers_and_numeric_strings(): void {
		$this->assertSame( 7, Value::int( 7 ) );
		$this->assertSame( 0, Value::int( '0', 1 ) );
		$this->assertSame( 12, Value::int( '12' ) );
	}

	public function test_int_falls_back_for_anything_else(): void {
		$this->assertSame( 1, Value::int( false, 1 ) );
		$this->assertSame( 1, Value::int( 'abc', 1 ) );
		$this->assertSame( 1, Value::int( array( 5 ), 1 ) );
		$this->assertSame( 0, Value::int( null ) );
	}

	public function test_string_keeps_strings_only(): void {
		$this->assertSame( 'a', Value::string( 'a' ) );
		$this->assertSame( '', Value::string( array( 'a' ) ) );
		$this->assertSame( '/', Value::string( 5, '/' ) );
	}
}
