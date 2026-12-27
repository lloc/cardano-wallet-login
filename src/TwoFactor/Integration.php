<?php
/**
 * Second factor for the Two Factor plugin.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\TwoFactor;

use lloc\CardanoWalletLogin\Challenge\Challenges;
use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\Login\LoginFailed;
use lloc\CardanoWalletLogin\Login\WalletAuthenticator;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use WP_User;

/**
 * Registers WalletProvider with the Two Factor plugin (WordPress/two-factor)
 * and holds what the provider does, so it can be tested without that plugin.
 * Without Two Factor the filters never run (docs/specs/decisions.md, 4).
 *
 * Nothing here may load WalletProvider before Two Factor does: it extends
 * Two_Factor_Provider, so loading it without that plugin is a fatal error.
 * That is why the key lives here and not in WalletProvider. WalletProvider::class
 * is fine, it does not load the class.
 */
class Integration implements Hookable {

	public const PROVIDER_KEY = 'Cardano_Wallet_Login_Two_Factor';

	public const SIGNATURE_FIELD = 'cardano_wallet_login_signature';
	public const KEY_FIELD       = 'cardano_wallet_login_key';

	/**
	 * Constructor.
	 *
	 * @param Challenges          $challenges    Issues the challenge.
	 * @param WalletAuthenticator $authenticator Checks the signature.
	 * @param StakeAddresses      $addresses     Linked stake addresses.
	 * @param Assets              $assets        Script and style.
	 */
	public function __construct(
		private Challenges $challenges,
		private WalletAuthenticator $authenticator,
		private StakeAddresses $addresses,
		private Assets $assets
	) {
	}

	/**
	 * Adds the provider to the Two Factor plugin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'two_factor_providers', array( $this, 'add_provider' ) );
		add_filter( 'two_factor_provider_classname_' . self::PROVIDER_KEY, array( $this, 'class_name' ) );
	}

	/**
	 * Registers the provider file. Two Factor loads it and creates the
	 * provider with get_instance().
	 *
	 * @param array<string, string> $providers Provider keys and files.
	 *
	 * @return array<string, string>
	 */
	public function add_provider( array $providers ): array {
		$providers[ self::PROVIDER_KEY ] = __DIR__ . '/WalletProvider.php';

		return $providers;
	}

	/**
	 * The provider key has no namespace, because Two Factor sends it through
	 * forms and user meta. This maps it to the class.
	 *
	 * @return string
	 */
	public function class_name(): string {
		// Two Factor has loaded Two_Factor_Provider and required our file by now.
		WalletProvider::use_integration( $this );

		return WalletProvider::class;
	}

	/**
	 * Available once the user has linked a wallet.
	 *
	 * @param WP_User $user The user.
	 *
	 * @return bool
	 */
	public function available( WP_User $user ): bool {
		return array() !== $this->addresses->of_user( $user->ID );
	}

	/**
	 * Fields inside the Two Factor login form: a challenge bound to the user,
	 * the wallet buttons, and the hidden fields the script fills before it
	 * submits the form.
	 *
	 * @param WP_User $user User from the password step.
	 *
	 * @return string
	 */
	public function authentication_markup( WP_User $user ): string {
		$challenge = $this->challenges->issue(
			'2fa',
			self::uri(),
			WalletAuthenticator::second_factor_browser( $user->ID ),
			$user->ID
		);

		$this->assets->enqueue();

		return sprintf(
			'<p>%1$s</p><div class="cardano-wallet-login" data-action="2fa" data-payload-hex="%2$s" hidden></div><input type="hidden" name="%3$s" value=""><input type="hidden" name="%4$s" value="">',
			esc_html__( 'Sign with a Cardano wallet you linked to your account.', 'cardano-wallet-login' ),
			esc_attr( $challenge->payload_hex() ),
			esc_attr( self::SIGNATURE_FIELD ),
			esc_attr( self::KEY_FIELD )
		);
	}

	/**
	 * Checks the signature from the submitted form.
	 *
	 * @param WP_User $user      User from the password step.
	 * @param string  $signature COSE_Sign1, hex.
	 * @param string  $key       COSE_Key, hex.
	 *
	 * @return bool
	 */
	public function validate( WP_User $user, string $signature, string $key ): bool {
		if ( ! self::is_hex( $signature, 8192 ) || ! self::is_hex( $key, 512 ) ) {
			do_action( 'cardano_wallet_login_failed', 'payload_invalid', 'second_factor_input' );

			return false;
		}

		try {
			$this->authenticator->second_factor( $user, $signature, $key, self::uri() );
		} catch ( LoginFailed $failed ) {
			do_action( 'cardano_wallet_login_failed', $failed->failure->value, $failed->detail );

			return false;
		}

		return true;
	}

	/**
	 * Form action of the Two Factor login step, as it appears in the payload.
	 *
	 * @return string
	 */
	public static function uri(): string {
		return site_url( 'wp-login.php?action=validate_2fa', 'login_post' );
	}

	/**
	 * Non-empty hex of at most the given length.
	 *
	 * @param string $value Input.
	 * @param int    $max   Longest allowed.
	 *
	 * @return bool
	 */
	private static function is_hex( string $value, int $max ): bool {
		return '' !== $value && strlen( $value ) <= $max && ctype_xdigit( $value );
	}
}
