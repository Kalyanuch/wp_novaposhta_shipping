<?php
/**
 * Plugin Name: Nova Poshta for WooCommerce
 * Description: Nova Poshta shipping with locally synchronized cities and departments.
 * Version: 1.1.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * Text Domain: novaposhta
 */

defined( 'ABSPATH' ) || exit;

define( 'NP_VERSION', '1.1.1' );
define( 'NP_FILE', __FILE__ );
define( 'NP_PATH', plugin_dir_path( __FILE__ ) );
define( 'NP_URL', plugin_dir_url( __FILE__ ) );

require_once NP_PATH . 'includes/class-np-installer.php';

register_activation_hook( __FILE__, array( 'NP_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NP_Installer', 'deactivate' ) );

add_action(
	'woocommerce_blocks_loaded',
	static function () {
		if ( interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
			require_once NP_PATH . 'includes/class-np-blocks-integration.php';
			add_action(
				'woocommerce_blocks_checkout_block_registration',
				static function ( $registry ) {
					$registry->register( new NP_Blocks_Integration() );
				}
			);
		}
	}
);

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' .
						esc_html__( 'Nova Poshta for WooCommerce requires WooCommerce to be installed and active.', 'novaposhta' ) .
						'</p></div>';
				}
			);
			return;
		}

		require_once NP_PATH . 'includes/class-np-cache.php';
		require_once NP_PATH . 'includes/class-np-api.php';
		require_once NP_PATH . 'includes/class-np-sync.php';
		require_once NP_PATH . 'includes/class-np-admin.php';
		require_once NP_PATH . 'includes/class-np-shipping-method.php';
		require_once NP_PATH . 'includes/class-np-checkout.php';

		NP_Sync::init();
		NP_Admin::init();
		NP_Checkout::init();

		add_filter(
			'woocommerce_shipping_methods',
			static function ( $methods ) {
				$methods['novaposhta'] = 'NP_Shipping_Method';
				return $methods;
			}
		);
	}
);
