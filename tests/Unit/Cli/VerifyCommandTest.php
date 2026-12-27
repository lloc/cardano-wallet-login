<?php
/**
 * Tests for the WP-CLI verify command.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Cli;

use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use lloc\CardanoWalletLogin\Cli\VerifyCommand;
use lloc\CardanoWalletLogin\Tests\TestCase;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WP_CLI;
use WP_CLI\ExitException;
use WP_CLI\Loggers\Execution;

/**
 * The verify command against the real WP_CLI class, which Composer's autoloader
 * loads before any mock could replace it.
 */
final class VerifyCommandTest extends TestCase {

	private const NAME = 'cardano-wallet-login verify';

	/**
	 * Captures the output of WP-CLI.
	 *
	 * @var Execution
	 */
	private Execution $logger;

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = new Execution();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		self::set_wp_cli( null, false );
		parent::tearDown();
	}

	/**
	 * Sets the private state of WP_CLI: there is no public way to make error()
	 * throw instead of exit.
	 *
	 * @param Execution|null $logger       Logger.
	 * @param bool           $capture_exit Whether error() throws.
	 */
	private static function set_wp_cli( ?Execution $logger, bool $capture_exit ): void {
		$wp_cli = new \ReflectionClass( WP_CLI::class );
		$wp_cli->setStaticPropertyValue( 'logger', $logger );
		$wp_cli->setStaticPropertyValue( 'capture_exit', $capture_exit );
	}

	/**
	 * Runs the command with a verifier that returns the given result.
	 *
	 * @param VerificationResult $result Result of the verifier.
	 */
	private function run_command( VerificationResult $result ): void {
		$verifier = Mockery::mock( SignatureVerifierInterface::class );
		$verifier->expects( 'verify' )->once()->andReturn( $result );
		self::set_wp_cli( $this->logger, true );

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}

	/**
	 * Defines the WP_CLI constant, so it runs in its own process.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_does_nothing_outside_wp_cli(): void {
		define( 'WP_CLI', false );

		( new VerifyCommand( Mockery::mock( SignatureVerifierInterface::class ) ) )->register();

		$this->assertArrayNotHasKey( self::NAME, WP_CLI::get_deferred_additions() );
	}

	/**
	 * WP-CLI defers the command until its parent exists. Defines the WP_CLI
	 * constant, so it runs in its own process.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_adds_the_command_under_the_plugin_name(): void {
		define( 'WP_CLI', true );
		// What the wp executable sets up at startup.
		define( 'WP_CLI_ROOT', dirname( (string) ( new \ReflectionClass( WP_CLI::class ) )->getFileName(), 2 ) );
		require_once WP_CLI_ROOT . '/php/utils.php';
		$command = new VerifyCommand( Mockery::mock( SignatureVerifierInterface::class ) );

		$command->register();

		$this->assertSame( $command, WP_CLI::get_deferred_additions()[ self::NAME ]['callable'] ?? null );
	}

	public function test_passes_arguments_and_options_to_the_verifier(): void {
		$verifier = Mockery::mock( SignatureVerifierInterface::class );
		$verifier->expects( 'verify' )->once()->with(
			Mockery::on(
				static fn ( VerifySignatureCommand $command ): bool => 'sig' === $command->signature
					&& 'key' === $command->public_key
					&& 'hello' === $command->message
					&& 'stake_test1abc' === $command->address
			)
		)->andReturn( VerificationResult::valid( address: 'stake_test1abc' ) );

		( new VerifyCommand( $verifier ) )(
			array( 'sig', 'key' ),
			array(
				'message' => 'hello',
				'address' => 'stake_test1abc',
			)
		);
	}

	public function test_prints_warnings_the_stake_address_and_the_signer(): void {
		$this->run_command(
			VerificationResult::valid( address: 'addr_test1xyz', stake_key: 'stake_test1abc', warnings: array( 'payload_not_checked' ) )
		);

		$this->assertSame( "Warning: payload_not_checked\n", $this->logger->stderr );
		$this->assertSame( "Stake address: stake_test1abc\nSuccess: Signature verified for addr_test1xyz.\n", $this->logger->stdout );
	}

	public function test_says_when_the_signer_is_unknown(): void {
		$this->run_command( VerificationResult::valid() );

		$this->assertSame( "Success: Signature verified, signer address unknown.\n", $this->logger->stdout );
		$this->assertSame( '', $this->logger->stderr );
	}

	public function test_fails_with_the_error_code_of_an_invalid_result(): void {
		try {
			$this->run_command( VerificationResult::invalid( VerificationErrorCode::INVALID_SIGNATURE ) );
			$this->fail( 'Expected ExitException.' );
		} catch ( ExitException $exit ) {
			$this->assertSame( 1, $exit->getCode() );
		}

		// WP-CLI adds a warning about its own config, which only the wp executable loads.
		$this->assertStringStartsWith( "Error: Verification failed: invalid_signature\n", $this->logger->stderr );
		$this->assertSame( '', $this->logger->stdout );
	}
}
