<?php
/**
 * Tests for LoginBlock.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Tests\Unit\Ui;

use Brain\Monkey\Functions;
use lloc\CardanoWalletLogin\Tests\TestCase;
use lloc\CardanoWalletLogin\Ui\Assets;
use lloc\CardanoWalletLogin\Ui\LoginBlock;
use Mockery;
use Mockery\MockInterface;

/**
 * PHP-only login block.
 */
final class LoginBlockTest extends TestCase {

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

		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'get_block_wrapper_attributes' )->justReturn( 'class="wp-block-cardano-wallet-login-login cardano-wallet-login"' );
		Functions\when( 'wp_is_serving_rest_request' )->justReturn( false );
		Functions\when( 'is_user_logged_in' )->justReturn( false );
	}

	public function test_registers_a_php_only_block(): void {
		$block = new LoginBlock( $this->assets );

		Functions\expect( 'register_block_type' )
			->once()
			->with(
				LoginBlock::NAME,
				Mockery::on(
					static fn ( array $args ): bool => true === $args['supports']['autoRegister']
						&& array( $block, 'render' ) === $args['render_callback']
				)
			);

		$block->register_block();
	}

	public function test_visitor_gets_the_container_and_the_page_as_redirect(): void {
		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/members/' );
		$this->assets->expects( 'enqueue' )->with( 'https://example.com/members/' );

		$html = ( new LoginBlock( $this->assets ) )->render();

		$this->assertSame( '<div class="wp-block-cardano-wallet-login-login cardano-wallet-login" data-action="login" hidden></div>', $html );
	}

	public function test_archive_redirects_home(): void {
		Functions\when( 'is_singular' )->justReturn( false );
		Functions\when( 'home_url' )->justReturn( 'https://example.com/' );
		$this->assets->expects( 'enqueue' )->with( 'https://example.com/' );

		( new LoginBlock( $this->assets ) )->render();
	}

	public function test_logged_in_user_sees_nothing(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		$this->assets->expects( 'enqueue' )->never();

		$this->assertSame( '', ( new LoginBlock( $this->assets ) )->render() );
	}

	public function test_editor_preview_is_a_static_button(): void {
		Functions\when( 'wp_is_serving_rest_request' )->justReturn( true );
		$this->assets->expects( 'enqueue' )->never();

		$html = ( new LoginBlock( $this->assets ) )->render();

		$this->assertStringContainsString( '<button type="button" class="button" disabled>Log in with a Cardano wallet</button>', $html );
		$this->assertStringNotContainsString( 'hidden', $html );
	}
}
