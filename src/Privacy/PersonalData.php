<?php
/**
 * Exporter and eraser for the WordPress privacy tools.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Privacy;

use lloc\CardanoWalletLogin\Hookable;
use lloc\CardanoWalletLogin\User\StakeAddresses;
use WP_User;

/**
 * A linked stake address is personal data: it is public on the blockchain and
 * ties the account to the wallet's holdings and history. Tools, Export and
 * Erase Personal Data list and remove it.
 */
class PersonalData implements Hookable {

	public const ID = 'cardano-wallet-login';

	/**
	 * Constructor.
	 *
	 * @param StakeAddresses $addresses Linked stake addresses.
	 */
	public function __construct( private StakeAddresses $addresses ) {
	}

	/**
	 * Registers exporter and eraser.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
	}

	/**
	 * Suggests text for the privacy policy (Settings, Privacy, Policy Guide).
	 *
	 * @return void
	 */
	public function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$text = sprintf(
			'<p class="privacy-policy-tutorial">%1$s</p><p>%2$s</p><p>%3$s</p>',
			esc_html__( 'Suggested text for sites where users can log in with a Cardano wallet.', 'cardano-wallet-login' ),
			esc_html__( 'If you link a Cardano wallet to your account, we store its stake address with your account so you can log in with the wallet. A stake address is public on the Cardano blockchain: anyone who knows it can see the wallet\'s holdings and transactions. Linking it to your account connects that information to you.', 'cardano-wallet-login' ),
			esc_html__( 'The signature is verified on this server. No data is sent to third parties. You can remove a linked wallet in your profile at any time, and it is included when you request an export or erasure of your personal data.', 'cardano-wallet-login' )
		);

		wp_add_privacy_policy_content( __( 'Cardano Wallet Login', 'cardano-wallet-login' ), wp_kses_post( $text ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array<string, mixed> $exporters Registered exporters.
	 *
	 * @return array<string, mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Cardano Wallet Login', 'cardano-wallet-login' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array<string, mixed> $erasers Registered erasers.
	 *
	 * @return array<string, mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Cardano Wallet Login', 'cardano-wallet-login' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * The linked stake addresses of the user with this email address. Core
	 * also passes a page number; one page is enough, as a user links a
	 * handful of wallets at most.
	 *
	 * @param string $email Email address from the request.
	 *
	 * @return array{data: list<array{group_id: string, group_label: string, group_description: string, item_id: string, data: list<array{name: string, value: string}>}>, done: bool}
	 */
	public function export( string $email ): array {
		$data = array();

		foreach ( $this->addresses_of( $email ) as $index => $address ) {
			$data[] = array(
				'group_id'          => self::ID,
				'group_label'       => __( 'Cardano wallets', 'cardano-wallet-login' ),
				'group_description' => __( 'Stake addresses linked for wallet login. They are public on the Cardano blockchain.', 'cardano-wallet-login' ),
				'item_id'           => self::ID . '-' . ( $index + 1 ),
				'data'              => array(
					array(
						'name'  => __( 'Stake address', 'cardano-wallet-login' ),
						'value' => $address,
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Unlinks all stake addresses of the user with this email address, in one
	 * pass.
	 *
	 * @param string $email Email address from the request.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email ): array {
		$user    = get_user_by( 'email', $email );
		$removed = false;

		if ( $user instanceof WP_User ) {
			foreach ( $this->addresses->of_user( $user->ID ) as $address ) {
				if ( $this->addresses->unlink( $user->ID, $address ) ) {
					$removed = true;
					do_action( 'cardano_wallet_login_unlinked', $user->ID, $address );
				}
			}
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Stake addresses of the user with this email address.
	 *
	 * @param string $email Email address.
	 *
	 * @return list<string>
	 */
	private function addresses_of( string $email ): array {
		$user = get_user_by( 'email', $email );

		return $user instanceof WP_User ? $this->addresses->of_user( $user->ID ) : array();
	}
}
