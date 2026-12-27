<?php
/**
 * WP-CLI command to verify a wallet signature.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Cli;

use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use lloc\CardanoWalletLogin\Hookable;
use WP_CLI;

/**
 * `wp cardano-wallet-login verify`: checks a CIP-30 signature with the same
 * verifier and network as the login. Moved here from the verifier library
 * (docs/specs/decisions.md in cardano-signature-verifier, 2026-12-27).
 */
class VerifyCommand implements Hookable {

	public const NAME = 'cardano-wallet-login verify';

	/**
	 * Constructor.
	 *
	 * @param SignatureVerifierInterface $verifier Verifier of the login.
	 */
	public function __construct( private SignatureVerifierInterface $verifier ) {
	}

	/**
	 * Adds the command when WP-CLI runs.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( self::NAME, $this );
		}
	}

	/**
	 * Verifies a Cardano CIP-30 signature (CIP-8 COSE_Sign1).
	 *
	 * ## OPTIONS
	 *
	 * <signature>
	 * : The COSE_Sign1 signature, hex.
	 *
	 * <public-key>
	 * : The COSE_Key, hex.
	 *
	 * [--address=<address>]
	 * : Expected signing address, Bech32.
	 *
	 * [--message=<message>]
	 * : Expected signed message. Without it, any payload is accepted.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cardano-wallet-login verify <signature> <key> --address=stake_test1...
	 *
	 * @when after_wp_load
	 *
	 * @param string[]              $args       Positional arguments.
	 * @phpstan-param list<string>  $args
	 * @param array<string, string> $assoc_args Options.
	 *
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$result = $this->verifier->verify(
			new VerifySignatureCommand(
				message: $assoc_args['message'] ?? null,
				signature: $args[0] ?? '',
				public_key: $args[1] ?? '',
				address: $assoc_args['address'] ?? null,
			)
		);

		foreach ( $result->warnings as $warning ) {
			WP_CLI::warning( $warning );
		}

		if ( ! $result->valid ) {
			WP_CLI::error( sprintf( 'Verification failed: %s', $result->error_code->value ?? 'unknown' ) );

			return;
		}

		if ( null !== $result->stake_key ) {
			WP_CLI::log( sprintf( 'Stake address: %s', $result->stake_key ) );
		}

		// Name the signer: "verified" alone hides who signed.
		WP_CLI::success(
			null === $result->address
				? 'Signature verified, signer address unknown.'
				: sprintf( 'Signature verified for %s.', $result->address )
		);
	}
}
