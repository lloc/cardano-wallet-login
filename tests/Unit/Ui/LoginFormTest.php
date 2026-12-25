<?php
/**
 * Tests for LoginForm.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Ui;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\Ui\LoginForm;
use Mockery;

/**
 * Container on wp-login.php.
 */
final class LoginFormTest extends TestCase {

	/**
	 * {@inheritDoc}
	 */
	protected function tearDown(): void {
		unset( $_REQUEST['redirect_to'] );
		parent::tearDown();
	}

	public function test_render_prints_a_hidden_login_container(): void {
		Functions\when( 'esc_html__' )->returnArg();

		$this->expectOutputString( '<div class="cardano-wallet-login" data-action="login" hidden><p class="cardano-wallet-login__separator">or</p></div>' );

		( new LoginForm( Mockery::mock( Assets::class ) ) )->render();
	}

	public function test_enqueue_passes_the_requested_redirect(): void {
		$_REQUEST['redirect_to'] = 'https://example.com/shop/';
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_url' )->returnArg();

		$assets = Mockery::mock( Assets::class );
		$assets->expects( 'enqueue' )->with( 'https://example.com/shop/' );

		( new LoginForm( $assets ) )->enqueue();
	}
}
