<?php
/**
 * Checks the signed challenge payload.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Login;

/**
 * Validates the JSON payload that came back signed from the wallet.
 *
 * The signature only proves who signed. This class checks what was signed:
 * the endpoint, the action, the site, the network and the time window.
 */
class PayloadValidator {

	public const MAX_BYTES      = 1024;
	public const MAX_AGE        = 300;
	public const MAX_CLOCK_SKEW = 60;

	/**
	 * Constructor.
	 *
	 * @param string $domain  Host of this site.
	 * @param int    $network Address network the site expects.
	 */
	public function __construct( private string $domain, private int $network ) {
	}

	/**
	 * Returns the nonce of a valid payload.
	 *
	 * @param string $payload Signed payload, raw bytes.
	 * @param string $uri     Endpoint that is redeeming it.
	 * @param string $action  Expected action.
	 * @param int    $now     Current Unix time.
	 *
	 * @return string The nonce.
	 *
	 * @throws LoginFailed When the payload does not match this request.
	 */
	public function nonce( string $payload, string $uri, string $action, int $now ): string {
		if ( strlen( $payload ) > self::MAX_BYTES ) {
			throw new LoginFailed( Failure::PAYLOAD_INVALID, 'too_long' );
		}

		$data = json_decode( $payload, true );

		if ( ! is_array( $data ) ) {
			throw new LoginFailed( Failure::PAYLOAD_INVALID, 'not_json' );
		}

		$expected = array(
			'uri'     => $uri,
			'action'  => $action,
			'domain'  => $this->domain,
			'network' => $this->network,
		);

		foreach ( $expected as $field => $value ) {
			if ( ( $data[ $field ] ?? null ) !== $value ) {
				throw new LoginFailed( Failure::PAYLOAD_INVALID, $field );
			}
		}

		$timestamp = $data['timestamp'] ?? null;

		if ( ! is_int( $timestamp ) || $now - $timestamp > self::MAX_AGE || $timestamp - $now > self::MAX_CLOCK_SKEW ) {
			throw new LoginFailed( Failure::PAYLOAD_INVALID, 'timestamp' );
		}

		$nonce = $data['nonce'] ?? null;

		if ( ! is_string( $nonce ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $nonce ) ) {
			throw new LoginFailed( Failure::PAYLOAD_INVALID, 'nonce' );
		}

		return $nonce;
	}
}
