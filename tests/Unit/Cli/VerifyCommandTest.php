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
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Mockery's alias mock defines the WP_CLI class, so every test runs in its own
 * process.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class VerifyCommandTest extends TestCase {

	public function test_register_does_nothing_outside_wp_cli(): void {
		$cli = Mockery::mock( 'alias:WP_CLI' );
		$cli->expects( 'add_command' )->never();

		( new VerifyCommand( Mockery::mock( SignatureVerifierInterface::class ) ) )->register();
	}

	public function test_register_adds_the_command_under_the_plugin_name(): void {
		define( 'WP_CLI', true );

		$command = new VerifyCommand( Mockery::mock( SignatureVerifierInterface::class ) );
		$cli     = Mockery::mock( 'alias:WP_CLI' );
		$cli->expects( 'add_command' )->once()->with( 'cardano-wallet-login verify', $command );

		$command->register();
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

		$cli = Mockery::mock( 'alias:WP_CLI' );
		$cli->expects( 'success' )->once();

		( new VerifyCommand( $verifier ) )(
			array( 'sig', 'key' ),
			array(
				'message' => 'hello',
				'address' => 'stake_test1abc',
			)
		);
	}

	public function test_prints_warnings_the_stake_address_and_the_signer(): void {
		$verifier = Mockery::mock( SignatureVerifierInterface::class );
		$verifier->expects( 'verify' )->once()->andReturn(
			VerificationResult::valid( address: 'addr_test1xyz', stake_key: 'stake_test1abc', warnings: array( 'payload_not_checked' ) )
		);

		$cli = Mockery::mock( 'alias:WP_CLI' );
		$cli->expects( 'warning' )->once()->with( 'payload_not_checked' );
		$cli->expects( 'log' )->once()->with( 'Stake address: stake_test1abc' );
		$cli->expects( 'success' )->once()->with( 'Signature verified for addr_test1xyz.' );
		$cli->expects( 'error' )->never();

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}

	public function test_says_when_the_signer_is_unknown(): void {
		$verifier = Mockery::mock( SignatureVerifierInterface::class );
		$verifier->expects( 'verify' )->once()->andReturn( VerificationResult::valid() );

		$cli = Mockery::mock( 'alias:WP_CLI' );
		$cli->expects( 'log' )->never();
		$cli->expects( 'success' )->once()->with( 'Signature verified, signer address unknown.' );

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}

	public function test_fails_with_the_error_code_of_an_invalid_result(): void {
		$verifier = Mockery::mock( SignatureVerifierInterface::class );
		$verifier->expects( 'verify' )->once()->andReturn( VerificationResult::invalid( VerificationErrorCode::INVALID_SIGNATURE ) );

		$cli = Mockery::mock( 'alias:WP_CLI' );
		$cli->expects( 'error' )->once()->with( 'Verification failed: invalid_signature' );
		$cli->expects( 'success' )->never();

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}
}
