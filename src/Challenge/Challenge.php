<?php
/**
 * An issued challenge.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Challenge;

/**
 * The payload a wallet signs, and the nonce that identifies it.
 */
final readonly class Challenge {

	/**
	 * Constructor.
	 *
	 * @param string $nonce   Random, base64url, single use.
	 * @param string $payload JSON the wallet signs as UTF-8 bytes.
	 */
	public function __construct( public string $nonce, public string $payload ) {
	}

	/**
	 * The payload as hex, the form CIP-30 signData() expects.
	 *
	 * @return string
	 */
	public function payload_hex(): string {
		return bin2hex( $this->payload );
	}
}
