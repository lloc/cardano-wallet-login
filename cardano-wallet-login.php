<?php
/**
 * Plugin Name:       Cardano Wallet Login
 * Plugin URI:        https://github.com/lloc/cardano-wallet-login
 * Description:       Log in to WordPress with a Cardano wallet (CIP-30). The signature is verified on your server: no chain access, no third-party service.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.3
 * Author:            Dennis Ploetner
 * Author URI:        https://ploetner.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cardano-wallet-login
 * Domain Path:       /languages
 * Network:           true
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action( 'plugins_loaded', static fn () => Plugin::create( __FILE__ )->register() );
