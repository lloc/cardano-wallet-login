<?php
/**
 * Login block.
 *
 * @package CardanoWalletLogin
 */

declare(strict_types=1);

namespace lloc\CardanoWalletLogin\Ui;

use lloc\CardanoWalletLogin\Hookable;

/**
 * A PHP-only block (WordPress 7.0, supports.autoRegister): no build step, the
 * editor shows a server-side preview. On the site it prints the same
 * container as wp-login.php, for visitors who are not logged in.
 */
class LoginBlock implements Hookable {

	public const NAME = 'cardano-wallet-login/login';

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Script and style.
	 */
	public function __construct( private Assets $assets ) {
	}

	/**
	 * Registers the block on init.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Registers the block type.
	 *
	 * @return void
	 */
	public function register_block(): void {
		register_block_type(
			self::NAME,
			array(
				'title'           => __( 'Cardano Wallet Login', 'cardano-wallet-login' ),
				'description'     => __( 'Buttons to log in with a Cardano wallet. Hidden for logged-in users and in browsers without a wallet.', 'cardano-wallet-login' ),
				'category'        => 'widgets',
				'icon'            => 'lock',
				'keywords'        => array( 'cardano', 'wallet', 'login' ),
				'render_callback' => array( $this, 'render' ),
				'supports'        => array(
					'autoRegister' => true,
					'html'         => false,
					'spacing'      => array( 'margin' => true ),
				),
			)
		);
	}

	/**
	 * Markup of the block. The editor preview runs as a REST request by a
	 * logged-in user, so it gets a static placeholder instead.
	 *
	 * @param array<string, mixed> $attributes Block attributes (none).
	 *
	 * @return string
	 */
	public function render( array $attributes = array() ): string {
		if ( wp_is_serving_rest_request() ) {
			return sprintf(
				'<div %s><button type="button" class="button" disabled>%s</button></div>',
				get_block_wrapper_attributes( array( 'class' => 'cardano-wallet-login' ) ),
				esc_html__( 'Log in with a Cardano wallet', 'cardano-wallet-login' )
			);
		}

		if ( is_user_logged_in() ) {
			return '';
		}

		$this->assets->enqueue( self::current_url() );

		return LoginButtons::markup( false, get_block_wrapper_attributes( array( 'class' => 'cardano-wallet-login' ) ) );
	}

	/**
	 * Page to return to after the login.
	 *
	 * @return string
	 */
	private static function current_url(): string {
		$permalink = is_singular() ? get_permalink() : false;

		return is_string( $permalink ) ? $permalink : home_url( '/' );
	}
}
