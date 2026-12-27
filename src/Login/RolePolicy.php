<?php
/**
 * Roles that may not use wallet login.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Login;

use WP_User;

/**
 * Sites with a second factor for some roles can keep those roles on the
 * password (spec F). Excluded roles cannot log in or link a wallet. Default:
 * none.
 */
class RolePolicy {

	public const OPTION = 'cardano_wallet_login_excluded_roles';

	/**
	 * Role slugs from the network option and the filter.
	 *
	 * @return list<string>
	 */
	public function excluded_roles(): array {
		$roles    = self::strings( get_site_option( self::OPTION, array() ) );
		$filtered = apply_filters( 'cardano_wallet_login_excluded_roles', $roles );

		return is_array( $filtered ) ? self::strings( $filtered ) : $roles;
	}

	/**
	 * Whether the user may use wallet login on the current site.
	 *
	 * @param WP_User $user The user.
	 *
	 * @return bool
	 */
	public function allows( WP_User $user ): bool {
		$excluded = $this->excluded_roles();

		if ( array() === $excluded ) {
			return true;
		}

		if ( array() !== array_intersect( $user->roles, $excluded ) ) {
			return false;
		}

		// A super admin may have no role on a site but still administers it.
		return ! ( in_array( 'administrator', $excluded, true ) && is_multisite() && is_super_admin( $user->ID ) );
	}

	/**
	 * The strings of a value, or none.
	 *
	 * @param mixed $value Option or filter value.
	 *
	 * @return list<string>
	 */
	private static function strings( mixed $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_string' ) ) : array();
	}
}
