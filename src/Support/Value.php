<?php
/**
 * Narrows mixed values from WordPress APIs.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Support;

/**
 * Options, transients, filters, superglobals and REST parameters return mixed.
 * These helpers turn them into the expected type or a default, without casting
 * arrays or objects.
 */
final class Value {

	/**
	 * An integer, or the default if the value is not numeric.
	 *
	 * @param mixed $value   Any value.
	 * @param int   $fallback Fallback.
	 *
	 * @return int
	 */
	public static function int( mixed $value, int $fallback = 0 ): int {
		if ( is_int( $value ) ) {
			return $value;
		}

		return is_numeric( $value ) ? (int) $value : $fallback;
	}

	/**
	 * A string, or the default if the value is not a string.
	 *
	 * @param mixed  $value   Any value.
	 * @param string $fallback Fallback.
	 *
	 * @return string
	 */
	public static function string( mixed $value, string $fallback = '' ): string {
		return is_string( $value ) ? $value : $fallback;
	}
}
