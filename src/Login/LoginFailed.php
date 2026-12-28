<?php
/**
 * Exception for a failed login step.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Login;

/**
 * Thrown inside the login flow, turned into a generic WP_Error at the edge.
 */
final class LoginFailed extends \RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param Failure $failure Why the attempt failed.
	 * @param string  $detail  Extra detail for the log, never for the client.
	 */
	public function __construct( public readonly Failure $failure, public readonly string $detail = '' ) {
		parent::__construct( $failure->value );
	}
}
