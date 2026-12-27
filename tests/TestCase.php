<?php
/**
 * Base test case wiring Brain Monkey into PHPUnit.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Sets up Brain Monkey and an in-memory store for transients and the object cache.
 */
abstract class TestCase extends PHPUnitTestCase {

	use MockeryPHPUnitIntegration;

	/**
	 * Transients by key.
	 *
	 * @var array<string, mixed>
	 */
	protected array $transients = array();

	/**
	 * Object cache entries by group and key.
	 *
	 * @var array<string, mixed>
	 */
	protected array $cache = array();

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$this->transients = array();
		$this->cache      = array();

		Functions\when( 'home_url' )->justReturn( 'https://example.com' );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( '__' )->returnArg();
		Functions\when( 'get_site_option' )->alias( static fn ( string $name, $fallback = false ) => $fallback );
		Functions\when( 'set_transient' )->alias(
			function ( string $key, $value ): bool {
				$this->transients[ $key ] = $value;

				return true;
			}
		);
		Functions\when( 'get_transient' )->alias(
			fn ( string $key ) => $this->transients[ $key ] ?? false
		);
		Functions\when( 'delete_transient' )->alias(
			function ( string $key ): bool {
				$existed = isset( $this->transients[ $key ] );
				unset( $this->transients[ $key ] );

				return $existed;
			}
		);
		Functions\when( 'wp_cache_add' )->alias(
			function ( string $key, $value, string $group = '' ): bool {
				if ( isset( $this->cache[ $group . ':' . $key ] ) ) {
					return false;
				}

				$this->cache[ $group . ':' . $key ] = $value;

				return true;
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}
