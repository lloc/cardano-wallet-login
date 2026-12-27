<?php
/**
 * Turns a signed challenge into a user.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Login;

use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use WP_User;

/**
 * The login and link flow from docs/specs/wallet-login.md (B and C), without
 * cookies or HTTP: the REST layer handles those.
 */
class WalletAuthenticator {

	/**
	 * Constructor.
	 *
	 * @param SignatureVerifierInterface $verifier   Verifies the CIP-30 signature.
	 * @param PayloadValidator           $validator  Checks what was signed.
	 * @param Challenges                 $challenges Redeems the nonce.
	 * @param StakeAddresses             $addresses  Stake address to user.
	 * @param RolePolicy                 $roles      Roles excluded from wallet login.
	 */
	public function __construct(
		private SignatureVerifierInterface $verifier,
		private PayloadValidator $validator,
		private Challenges $challenges,
		private StakeAddresses $addresses,
		private RolePolicy $roles = new RolePolicy()
	) {
	}

	/**
	 * The user who signed the login challenge.
	 *
	 * @param string $signature  COSE_Sign1, hex.
	 * @param string $key        COSE_Key, hex.
	 * @param string $uri        Endpoint redeeming the challenge.
	 * @param string $browser_id Random ID from the pre-session cookie.
	 *
	 * @return WP_User
	 *
	 * @throws LoginFailed When any step fails.
	 */
	public function login( string $signature, string $key, string $uri, string $browser_id ): WP_User {
		$stake_address = $this->verified_stake_address( $signature, $key, $uri, 'login', $browser_id, null );
		$user_id       = $this->addresses->find_user( $stake_address );
		$user          = null === $user_id ? false : get_user_by( 'id', $user_id );

		if ( ! $user instanceof WP_User ) {
			throw new LoginFailed( Failure::UNKNOWN_WALLET );
		}

		// Core checks spam users in the authenticate filter, which this flow skips.
		if ( is_multisite() && is_user_spammy( $user ) ) {
			throw new LoginFailed( Failure::NOT_ALLOWED, 'spam' );
		}

		if ( ! $this->roles->allows( $user ) ) {
			throw new LoginFailed( Failure::NOT_ALLOWED, 'role' );
		}

		// Let plugins that lock or block accounts have their say.
		$checked = apply_filters( 'wp_authenticate_user', $user, '' );
		$allowed = apply_filters( 'cardano_wallet_login_allowed_user', $checked instanceof WP_User, $user, $stake_address );

		if ( ! $checked instanceof WP_User || true !== $allowed ) {
			throw new LoginFailed( Failure::NOT_ALLOWED );
		}

		return $user;
	}

	/**
	 * Links the wallet that signed the link challenge to a user.
	 *
	 * @param int    $user_id    Logged-in user.
	 * @param string $signature  COSE_Sign1, hex.
	 * @param string $key        COSE_Key, hex.
	 * @param string $uri        Endpoint redeeming the challenge.
	 * @param string $browser_id Random ID from the pre-session cookie.
	 *
	 * @return string The linked stake address.
	 *
	 * @throws LoginFailed When any step fails or another user has the wallet.
	 */
	public function link( int $user_id, string $signature, string $key, string $uri, string $browser_id ): string {
		$user = get_user_by( 'id', $user_id );

		if ( ! $user instanceof WP_User || ! $this->roles->allows_linking( $user ) ) {
			throw new LoginFailed( Failure::NOT_ALLOWED, 'role' );
		}

		$stake_address = $this->verified_stake_address( $signature, $key, $uri, 'link', $browser_id, $user_id );

		if ( ! $this->addresses->link( $user_id, $stake_address ) ) {
			throw new LoginFailed( Failure::ALREADY_LINKED );
		}

		do_action( 'cardano_wallet_login_linked', $user_id, $stake_address );

		return $stake_address;
	}

	/**
	 * Checks the second factor of a user who just passed the password step.
	 * The challenge is bound to that user; the Two Factor plugin's login nonce
	 * binds the form to the browser, so no pre-session cookie is needed. The
	 * excluded roles do not apply: the second factor is meant for them.
	 *
	 * @param WP_User $user      User from the password step.
	 * @param string  $signature COSE_Sign1, hex.
	 * @param string  $key       COSE_Key, hex.
	 * @param string  $uri       Form action that redeems the challenge.
	 *
	 * @return string The stake address that signed.
	 *
	 * @throws LoginFailed When any step fails or the wallet belongs to someone else.
	 */
	public function second_factor( WP_User $user, string $signature, string $key, string $uri ): string {
		$stake_address = $this->verified_stake_address( $signature, $key, $uri, '2fa', self::second_factor_browser( $user->ID ), $user->ID );

		if ( ! in_array( $stake_address, $this->addresses->of_user( $user->ID ), true ) ) {
			throw new LoginFailed( Failure::UNKNOWN_WALLET, 'second_factor' );
		}

		return $stake_address;
	}

	/**
	 * Fixed browser binding of a second-factor challenge.
	 *
	 * @param int $user_id User from the password step.
	 *
	 * @return string
	 */
	public static function second_factor_browser( int $user_id ): string {
		return 'two-factor:' . $user_id;
	}

	/**
	 * Verifies signature, payload and challenge, and returns the stake address.
	 *
	 * @param string   $signature  COSE_Sign1, hex.
	 * @param string   $key        COSE_Key, hex.
	 * @param string   $uri        Endpoint redeeming the challenge.
	 * @param string   $action     Expected action.
	 * @param string   $browser_id Random ID from the pre-session cookie.
	 * @param int|null $user_id    User the challenge must be bound to.
	 *
	 * @return string
	 *
	 * @throws LoginFailed When any step fails.
	 */
	private function verified_stake_address(
		string $signature,
		string $key,
		string $uri,
		string $action,
		string $browser_id,
		?int $user_id
	): string {
		$result = $this->verifier->verify(
			new VerifySignatureCommand( message: null, signature: $signature, public_key: $key )
		);

		if ( ! $result->valid ) {
			throw new LoginFailed( Failure::SIGNATURE_INVALID, (string) $result->error_code?->value );
		}

		// v1 accepts only signatures made with the reward address (spec, Decisions).
		if ( ! $result->stake_key_signed || null === $result->stake_key ) {
			throw new LoginFailed( Failure::STAKE_KEY_REQUIRED );
		}

		$nonce = $this->validator->nonce( (string) $result->message, $uri, $action, time() );

		if ( ! $this->challenges->redeem( $nonce, $action, $browser_id, $user_id ) ) {
			throw new LoginFailed( Failure::CHALLENGE_INVALID );
		}

		return $result->stake_key;
	}
}
