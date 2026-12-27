<?php
/**
 * Removes the linked stake addresses and the settings when the plugin is
 * deleted. Challenges and rate limits are transients and expire on their own.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin;

use lloc\CardanoWalletLogin\Login\RolePolicy;
use lloc\CardanoWalletLogin\User\StakeAddresses;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

delete_metadata( 'user', 0, StakeAddresses::META_KEY, '', true );
delete_site_option( Plugin::OPTION_NETWORK );
delete_site_option( RolePolicy::OPTION );
