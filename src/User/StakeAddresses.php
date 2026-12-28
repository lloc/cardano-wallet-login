<?php
/**
 * Stake addresses linked to users.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\User;

/**
 * Stores the Bech32 stake addresses of a user as user meta.
 *
 * User meta is network-wide in a multisite, so a linked wallet works on every
 * site the user belongs to. A stake address belongs to at most one user; a
 * user can link several.
 */
class StakeAddresses {

	public const META_KEY = 'cardano_wallet_login_stake';

	/**
	 * The user a stake address belongs to.
	 *
	 * @param string $stake_address Bech32 stake address.
	 *
	 * @return int|null User ID, or null if none or more than one user has it.
	 */
	public function find_user( string $stake_address ): ?int {
		$ids = get_users(
			array(
				'blog_id'     => 0,
				'meta_key'    => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $stake_address, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'      => 'ID',
				'count_total' => false,
			)
		);

		// Two links at the same time can store the address twice for one user.
		$ids = array_unique( array_map( 'intval', $ids ) );

		return 1 === count( $ids ) ? $ids[0] : null;
	}

	/**
	 * Stake addresses of a user.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return list<string>
	 */
	public function of_user( int $user_id ): array {
		if ( $user_id < 1 ) {
			return array();
		}

		$values = get_user_meta( $user_id, self::META_KEY, false );

		return is_array( $values ) ? array_values( array_filter( $values, 'is_string' ) ) : array();
	}

	/**
	 * Links a stake address to a user.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $stake_address Bech32 stake address.
	 *
	 * @return bool False if another user has it already, or without a valid user.
	 */
	public function link( int $user_id, string $stake_address ): bool {
		if ( $user_id < 1 ) {
			return false;
		}

		$owner = $this->find_user( $stake_address );

		if ( null !== $owner ) {
			return $owner === $user_id;
		}

		if ( false === add_user_meta( $user_id, self::META_KEY, $stake_address ) ) {
			return false;
		}

		// Someone else may have linked it since the check: then step back.
		if ( $this->find_user( $stake_address ) !== $user_id ) {
			$this->unlink( $user_id, $stake_address );

			return false;
		}

		return true;
	}

	/**
	 * Removes a stake address from a user.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $stake_address Bech32 stake address.
	 *
	 * @return bool False without a valid user.
	 */
	public function unlink( int $user_id, string $stake_address ): bool {
		if ( $user_id < 1 ) {
			return false;
		}

		return delete_user_meta( $user_id, self::META_KEY, $stake_address );
	}
}
