<?php
/**
 * Builds CIP-30 DataSignatures with libsodium for tests.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Support;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\KeyHash;

/**
 * A test wallet with one key, signing like a CIP-30 wallet's signData().
 */
final class WalletSigner {

	/**
	 * Ed25519 key pair.
	 *
	 * @var string
	 */
	private string $key_pair;

	/**
	 * Constructor.
	 *
	 * @param string $seed_char Character repeated to a 32-byte seed.
	 */
	public function __construct( string $seed_char ) {
		$seed = str_repeat( $seed_char, SODIUM_CRYPTO_SIGN_SEEDBYTES );

		if ( '' === $seed ) {
			throw new \LogicException( 'Empty seed.' );
		}

		$this->key_pair = sodium_crypto_sign_seed_keypair( $seed );
	}

	/**
	 * Testnet reward address of this key.
	 *
	 * @return Address
	 */
	public function reward_address(): Address {
		return Address::from_bytes( "\xe0" . $this->key_hash() );
	}

	/**
	 * Testnet enterprise address of this key.
	 *
	 * @return Address
	 */
	public function enterprise_address(): Address {
		return Address::from_bytes( "\x60" . $this->key_hash() );
	}

	/**
	 * Signs a payload for an address.
	 *
	 * @param Address $address Address put into the protected header.
	 * @param string  $payload Payload bytes.
	 *
	 * @return array{signature: string, key: string} Hex encoded.
	 */
	public function sign( Address $address, string $payload ): array {
		$protected = "\xa2\x01\x27\x67address" . self::bytes( $address->bytes );
		$to_sign   = "\x84\x6aSignature1" . self::bytes( $protected ) . "\x40" . self::bytes( $payload );
		$signature = sodium_crypto_sign_detached( $to_sign, sodium_crypto_sign_secretkey( $this->key_pair ) );
		$sign1     = "\x84" . self::bytes( $protected ) . "\xa1\x66hashed\xf4" . self::bytes( $payload ) . self::bytes( $signature );
		$key       = "\xa4\x01\x01\x03\x27\x20\x06\x21" . self::bytes( sodium_crypto_sign_publickey( $this->key_pair ) );

		return array(
			'signature' => bin2hex( $sign1 ),
			'key'       => bin2hex( $key ),
		);
	}

	/**
	 * Blake2b-224 of the public key.
	 *
	 * @return string
	 */
	private function key_hash(): string {
		return KeyHash::from_public_key( sodium_crypto_sign_publickey( $this->key_pair ) );
	}

	/**
	 * CBOR byte string.
	 *
	 * @param string $bytes Bytes.
	 *
	 * @return string
	 */
	private static function bytes( string $bytes ): string {
		$length = strlen( $bytes );

		$head = match ( true ) {
			$length < 24 => chr( 0x40 | $length ),
			$length < 256 => "\x58" . chr( $length ),
			default => "\x59" . pack( 'n', $length ),
		};

		return $head . $bytes;
	}
}
