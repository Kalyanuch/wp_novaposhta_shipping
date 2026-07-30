<?php

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

class NP_Blocks_Integration implements IntegrationInterface {
	public function get_name() {
		return 'novaposhta';
	}

	public function initialize() {
		wp_register_script(
			'np-checkout-block',
			NP_URL . 'assets/js/checkout-block.js',
			array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wp-data', 'wp-element', 'wp-plugins' ),
			NP_VERSION,
			true
		);
		wp_register_style( 'np-checkout-block', NP_URL . 'assets/css/checkout-block.css', array(), NP_VERSION );
		wp_enqueue_style( 'np-checkout-block' );
	}

	public function get_script_handles() {
		return array( 'np-checkout-block' );
	}

	public function get_editor_script_handles() {
		return array();
	}

	public function get_script_data() {
		return array(
			'ajaxUrl'               => admin_url( 'admin-ajax.php' ),
			'nonce'                 => wp_create_nonce( 'np_checkout' ),
			'title'                 => __( 'Nova Poshta delivery', 'novaposhta' ),
			'cityLabel'             => __( 'City', 'novaposhta' ),
			'cityPlaceholder'       => __( 'Type at least 2 characters…', 'novaposhta' ),
			'departmentLabel'       => __( 'Department', 'novaposhta' ),
			'departmentPlaceholder' => __( 'Start typing to find a department…', 'novaposhta' ),
			'loading'               => __( 'Loading…', 'novaposhta' ),
			'loadMore'              => __( 'Load more results', 'novaposhta' ),
		);
	}
}
