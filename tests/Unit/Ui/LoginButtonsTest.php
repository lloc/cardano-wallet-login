<?php
/**
 * Tests for LoginButtons.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Ui;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\Ui\LoginButtons;

/**
 * Login container markup.
 */
final class LoginButtonsTest extends TestCase {

	public function test_with_separator(): void {
		Functions\when( 'esc_html__' )->returnArg();

		$this->assertSame(
			'<div class="cardano-wallet-login" data-action="login" hidden><p class="cardano-wallet-login__separator">or</p></div>',
			LoginButtons::markup( true )
		);
	}

	public function test_without_separator_and_with_block_attributes(): void {
		$this->assertSame(
			'<div class="wp-block-cardano-wallet-login-login cardano-wallet-login" data-action="login" hidden></div>',
			LoginButtons::markup( false, 'class="wp-block-cardano-wallet-login-login cardano-wallet-login"' )
		);
	}
}
