<?php
/**
 * Tests for WooCommerce.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Integrations;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Integrations\WooCommerce;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\Ui\Assets;
use Mockery;
use Mockery\MockInterface;

/**
 * Buttons in the WooCommerce login form.
 */
final class WooCommerceTest extends TestCase {

	/**
	 * Script and style.
	 *
	 * @var Assets&MockInterface
	 */
	private Assets $assets;

	/**
	 * {@inheritDoc}
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->assets = Mockery::mock( Assets::class );

		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'is_account_page' )->justReturn( false );
		Functions\when( 'is_checkout' )->justReturn( false );
		Functions\when( 'wc_get_page_permalink' )->justReturn( 'https://example.com/my-account/' );
	}

	public function test_hooks_into_the_login_form_and_the_assets(): void {
		$woo = new WooCommerce( $this->assets );

		$woo->register();

		$this->assertNotFalse( has_action( 'woocommerce_login_form', array( $woo, 'render' ) ) );
		$this->assertNotFalse( has_action( 'wp_enqueue_scripts', array( $woo, 'enqueue' ) ) );
	}

	public function test_enqueues_on_my_account_with_my_account_as_redirect(): void {
		Functions\when( 'is_account_page' )->justReturn( true );
		$this->assets->expects( 'enqueue' )->with( 'https://example.com/my-account/' );

		( new WooCommerce( $this->assets ) )->enqueue();
	}

	public function test_enqueues_on_the_checkout(): void {
		Functions\when( 'is_checkout' )->justReturn( true );
		$this->assets->expects( 'enqueue' )->once();

		( new WooCommerce( $this->assets ) )->enqueue();
	}

	public function test_skips_other_pages_and_logged_in_users(): void {
		$this->assets->expects( 'enqueue' )->never();
		$woo = new WooCommerce( $this->assets );

		$woo->enqueue();

		Functions\when( 'is_account_page' )->justReturn( true );
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$woo->enqueue();
	}

	public function test_render_prints_the_container_with_separator(): void {
		Functions\when( 'esc_html__' )->returnArg();

		$this->expectOutputRegex( '/data-action="login" hidden><p class="cardano-wallet-login__separator">or<\/p>/' );

		( new WooCommerce( $this->assets ) )->render();
	}
}
