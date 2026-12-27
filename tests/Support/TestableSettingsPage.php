<?php
/**
 * SettingsPage with fixed roles and a recorded redirect.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Support;

use lloc\CardanoWalletLogin\Admin\SettingsPage;

/**
 * Avoids wp_roles() and exit in tests.
 */
class TestableSettingsPage extends SettingsPage {

	/**
	 * Last redirect target.
	 *
	 * @var string
	 */
	public string $redirected_to = '';

	/**
	 * {@inheritDoc}
	 */
	protected function roles(): array {
		return array(
			'administrator' => 'Administrator',
			'editor'        => 'Editor',
			'subscriber'    => 'Subscriber',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function redirect( string $url ): void {
		$this->redirected_to = $url;
	}
}
