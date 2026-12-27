<?php
/**
 * A component that adds its own hooks.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin;

/**
 * Implemented by the parts the plugin registers on plugins_loaded.
 */
interface Hookable {

	/**
	 * Adds the actions and filters of the component.
	 *
	 * @return void
	 */
	public function register(): void;
}
