<?php
/**
 * Tests for Challenges.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Challenge;

use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Issuing and redeeming challenges.
 */
final class ChallengesTest extends TestCase {

	private const URI     = 'https://example.com/wp-json/cardano-wallet-login/v1/login';
	private const BROWSER = 'browser-one';

	public function test_issue_builds_the_payload(): void {
		$challenge = ( new Challenges( 0 ) )->issue( 'login', self::URI, self::BROWSER );
		$payload   = json_decode( $challenge->payload, true );

		$this->assertIsArray( $payload );
		$this->assertSame( self::URI, $payload['uri'] );
		$this->assertSame( 'login', $payload['action'] );
		$this->assertSame( 'Log in to example.com', $payload['actionText'] );
		$this->assertSame( 'example.com', $payload['domain'] );
		$this->assertSame( 0, $payload['network'] );
		$this->assertEqualsWithDelta( time(), $payload['timestamp'], 2 );
		$this->assertSame( $challenge->nonce, $payload['nonce'] );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{22}$/', $challenge->nonce );
		$this->assertSame( bin2hex( $challenge->payload ), $challenge->payload_hex() );
	}

	public function test_issue_stores_only_a_hash_of_the_browser_id(): void {
		$challenge = ( new Challenges( 1 ) )->issue( 'login', self::URI, self::BROWSER );
		$stored    = $this->transients[ 'cardano_wallet_login_challenge_' . $challenge->nonce ];

		$this->assertSame( hash( 'sha256', self::BROWSER ), $stored['browser'] );
		$this->assertNull( $stored['user_id'] );
	}

	public function test_throttled_counts_per_client(): void {
		$challenges = new Challenges( 0 );

		for ( $i = 0; $i < Challenges::RATE_LIMIT; $i++ ) {
			$this->assertFalse( $challenges->throttled( '192.0.2.1', 1200 ) );
		}

		$this->assertTrue( $challenges->throttled( '192.0.2.1', 1200 ) );
		$this->assertFalse( $challenges->throttled( '192.0.2.2', 1200 ) );
	}

	public function test_throttled_starts_again_every_minute(): void {
		$challenges = new Challenges( 0 );

		// One request every 50 seconds never reaches the limit.
		for ( $i = 0; $i < 3 * Challenges::RATE_LIMIT; $i++ ) {
			$this->assertFalse( $challenges->throttled( '192.0.2.1', 1200 + 50 * $i ) );
		}
	}

	public function test_throttled_can_be_switched_off(): void {
		\Brain\Monkey\Filters\expectApplied( 'cardano_wallet_login_rate_limit' )->andReturn( 0 );

		$this->assertFalse( ( new Challenges( 0 ) )->throttled( '192.0.2.1', 1200 ) );
		$this->assertSame( array(), $this->transients );
	}

	public function test_redeem_works_once(): void {
		$challenges = new Challenges( 0 );
		$challenge  = $challenges->issue( 'login', self::URI, self::BROWSER );

		$this->assertTrue( $challenges->redeem( $challenge->nonce, 'login', self::BROWSER ) );
		$this->assertFalse( $challenges->redeem( $challenge->nonce, 'login', self::BROWSER ) );
	}

	public function test_redeem_fails_if_another_request_deleted_the_challenge(): void {
		$challenges = new Challenges( 0 );
		$challenge  = $challenges->issue( 'login', self::URI, self::BROWSER );
		\Brain\Monkey\Functions\when( 'delete_transient' )->justReturn( false );

		$this->assertFalse( $challenges->redeem( $challenge->nonce, 'login', self::BROWSER ) );
	}

	public function test_redeem_fails_after_the_transient_expired(): void {
		$challenges       = new Challenges( 0 );
		$challenge        = $challenges->issue( 'login', self::URI, self::BROWSER );
		$this->transients = array();

		$this->assertFalse( $challenges->redeem( $challenge->nonce, 'login', self::BROWSER ) );
	}

	/**
	 * @param string   $action     Action at redemption.
	 * @param string   $browser    Browser at redemption.
	 * @param int|null $user_id    User at redemption.
	 */
	#[DataProvider( 'mismatch_provider' )]
	public function test_redeem_rejects_mismatches( string $action, string $browser, ?int $user_id ): void {
		$challenges = new Challenges( 0 );
		$challenge  = $challenges->issue( 'link', self::URI, self::BROWSER, 7 );

		$this->assertFalse( $challenges->redeem( $challenge->nonce, $action, $browser, $user_id ) );
	}

	/**
	 * @return array<string, array{string, string, int|null}>
	 */
	public static function mismatch_provider(): array {
		return array(
			'other action'  => array( 'login', self::BROWSER, 7 ),
			'other browser' => array( 'link', 'browser-two', 7 ),
			'other user'    => array( 'link', self::BROWSER, 8 ),
			'no user'       => array( 'link', self::BROWSER, null ),
		);
	}

	public function test_redeem_accepts_the_bound_user(): void {
		$challenges = new Challenges( 0 );
		$challenge  = $challenges->issue( 'link', self::URI, self::BROWSER, 7 );

		$this->assertTrue( $challenges->redeem( $challenge->nonce, 'link', self::BROWSER, 7 ) );
	}
}
