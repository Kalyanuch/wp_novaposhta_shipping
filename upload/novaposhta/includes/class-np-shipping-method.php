<?php

defined( 'ABSPATH' ) || exit;

class NP_Shipping_Method extends WC_Shipping_Method {
	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'novaposhta';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Nova Poshta', 'novaposhta' );
		$this->method_description = __( 'Delivery to a customer-selected Nova Poshta department.', 'novaposhta' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

		$this->init();
	}

	private function init() {
		$this->instance_form_fields = array(
			'title' => array(
				'title'       => __( 'Method title', 'novaposhta' ),
				'type'        => 'text',
				'default'     => __( 'Nova Poshta', 'novaposhta' ),
				'description' => __( 'Shown to customers during checkout.', 'novaposhta' ),
				'desc_tip'    => true,
			),
			'cost'  => array(
				'title'             => __( 'Shipping cost', 'novaposhta' ),
				'type'              => 'price',
				'default'           => '0',
				'description'       => __( 'Flat shipping amount. Enter 0 for free shipping.', 'novaposhta' ),
				'desc_tip'          => true,
				'sanitize_callback' => array( $this, 'sanitize_cost' ),
			),
		);

		$this->title = $this->get_option( 'title', __( 'Nova Poshta', 'novaposhta' ) );
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function sanitize_cost( $value ) {
		return wc_format_decimal( $value );
	}

	public function is_available( $package ) {
		if ( ! parent::is_available( $package ) ) {
			return false;
		}

		$settings = get_option( 'novaposhta_settings', array() );
		$minimum  = isset( $settings['minimum_cart_total'] ) ? (float) $settings['minimum_cart_total'] : 0.0;
		if ( $minimum <= 0 ) {
			return true;
		}

		$total = WC()->cart ? (float) WC()->cart->get_cart_contents_total() : (float) ( $package['contents_cost'] ?? 0 );
		return $total >= $minimum;
	}

	public function calculate_shipping( $package = array() ) {
		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => $this->title,
				'cost'    => max( 0, (float) $this->get_option( 'cost', 0 ) ),
				'package' => $package,
			)
		);
	}
}
