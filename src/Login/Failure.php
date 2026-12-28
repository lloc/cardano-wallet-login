<?php
/**
 * Reasons a wallet login or link can fail.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Login;

/**
 * Why a login or link attempt failed. Logged, never shown to the client.
 */
enum Failure: string {

	case SIGNATURE_INVALID  = 'signature_invalid';
	case STAKE_KEY_REQUIRED = 'stake_key_required';
	case PAYLOAD_INVALID    = 'payload_invalid';
	case CHALLENGE_INVALID  = 'challenge_invalid';
	case UNKNOWN_WALLET     = 'unknown_wallet';
	case NOT_ALLOWED        = 'not_allowed';
	case ALREADY_LINKED     = 'already_linked';
}
