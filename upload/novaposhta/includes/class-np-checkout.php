<?php

defined( 'ABSPATH' ) || exit;

class NP_Checkout {
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_store_api_schema' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render_fields' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'store_checkout_selection' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_fields' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_order' ), 20, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'render_admin_order_data' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'render_email_order_data' ), 10, 4 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'save_block_order' ), 20, 2 );
		add_action( 'wp_ajax_np_search_cities', array( __CLASS__, 'ajax_search_cities' ) );
		add_action( 'wp_ajax_nopriv_np_search_cities', array( __CLASS__, 'ajax_search_cities' ) );
		add_action( 'wp_ajax_np_get_departments', array( __CLASS__, 'ajax_get_departments' ) );
		add_action( 'wp_ajax_nopriv_np_get_departments', array( __CLASS__, 'ajax_get_departments' ) );
	}

	public static function register_store_api_schema() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				'namespace'       => 'novaposhta',
				'schema_callback' => static function () {
					$reference_schema = array(
						'type'        => 'string',
						'context'     => array(),
						'arg_options' => array(
							'validate_callback' => static function ( $value ) {
								return is_string( $value ) && strlen( $value ) <= 36;
							},
							'sanitize_callback' => 'sanitize_text_field',
						),
					);

					return array(
						'city_ref'       => $reference_schema,
						'department_ref' => $reference_schema,
					);
				},
				'data_callback'   => static function () {
					return array(
						'city_ref'       => '',
						'department_ref' => '',
					);
				},
			)
		);
	}

	public static function enqueue_assets() {
		if ( ! is_checkout() || is_order_received_page() ) {
			return;
		}

		wp_enqueue_script( 'selectWoo' );
		wp_enqueue_style( 'select2' );
		wp_enqueue_script( 'np-checkout', NP_URL . 'assets/js/checkout.js', array( 'jquery', 'selectWoo', 'wc-checkout' ), NP_VERSION, true );
		wp_enqueue_style( 'np-checkout', NP_URL . 'assets/css/checkout.css', array(), NP_VERSION );
		wp_localize_script(
			'np-checkout',
			'npCheckout',
			array(
				'ajaxUrl'               => admin_url( 'admin-ajax.php' ),
				'nonce'                 => wp_create_nonce( 'np_checkout' ),
				'cityPlaceholder'       => __( 'Search for a city…', 'novaposhta' ),
				'departmentPlaceholder' => __( 'Select a department…', 'novaposhta' ),
				'noResults'             => __( 'No results found', 'novaposhta' ),
			)
		);
	}

	public static function render_fields( $checkout ) {
		$city_ref       = WC()->session ? WC()->session->get( 'np_city_ref', '' ) : '';
		$department_ref = WC()->session ? WC()->session->get( 'np_department_ref', '' ) : '';
		$city            = self::get_city( $city_ref );
		$department      = self::get_department( $department_ref );
		?>
		<div id="novaposhta_checkout_fields" style="display:none">
			<h3><?php esc_html_e( 'Nova Poshta delivery', 'novaposhta' ); ?></h3>
			<p class="form-row form-row-wide validate-required" id="np_city_ref_field">
				<label for="np_city_ref"><?php esc_html_e( 'City', 'novaposhta' ); ?> <abbr class="required" title="<?php esc_attr_e( 'required', 'novaposhta' ); ?>">*</abbr></label>
				<select id="np_city_ref" name="np_city_ref" class="np-autocomplete" data-placeholder="<?php esc_attr_e( 'Search for a city…', 'novaposhta' ); ?>">
					<?php if ( $city ) : ?>
						<option value="<?php echo esc_attr( $city->ref ); ?>" selected><?php echo esc_html( self::city_label( $city ) ); ?></option>
					<?php endif; ?>
				</select>
			</p>
			<p class="form-row form-row-wide validate-required" id="np_department_ref_field">
				<label for="np_department_ref"><?php esc_html_e( 'Department', 'novaposhta' ); ?> <abbr class="required" title="<?php esc_attr_e( 'required', 'novaposhta' ); ?>">*</abbr></label>
				<select id="np_department_ref" name="np_department_ref" class="np-autocomplete" data-placeholder="<?php esc_attr_e( 'Select a department…', 'novaposhta' ); ?>" <?php disabled( ! $city_ref ); ?>>
					<?php if ( $department && $department->city_ref === $city_ref ) : ?>
						<option value="<?php echo esc_attr( $department->ref ); ?>" selected><?php echo esc_html( $department->name ); ?></option>
					<?php endif; ?>
				</select>
			</p>
		</div>
		<?php
	}

	public static function store_checkout_selection( $post_data ) {
		if ( ! WC()->session ) {
			return;
		}
		parse_str( $post_data, $data );
		WC()->session->set( 'np_city_ref', sanitize_text_field( $data['np_city_ref'] ?? '' ) );
		WC()->session->set( 'np_department_ref', sanitize_text_field( $data['np_department_ref'] ?? '' ) );
	}

	public static function validate_fields( $data, $errors ) {
		if ( ! self::is_novaposhta_selected( $data['shipping_method'] ?? array() ) ) {
			return;
		}

		$city_ref       = sanitize_text_field( wp_unslash( $data['np_city_ref'] ?? '' ) );
		$department_ref = sanitize_text_field( wp_unslash( $data['np_department_ref'] ?? '' ) );
		if ( '' === $city_ref ) {
			$errors->add( 'np_city_required', __( 'Please select a Nova Poshta city.', 'novaposhta' ) );
		}
		if ( '' === $department_ref ) {
			$errors->add( 'np_department_required', __( 'Please select a Nova Poshta department.', 'novaposhta' ) );
		}
		if ( '' !== $city_ref && ! self::get_city( $city_ref ) ) {
			$errors->add( 'np_city_invalid', __( 'The selected Nova Poshta city is invalid. Please select it again.', 'novaposhta' ) );
		}
		$department = '' !== $department_ref ? self::get_department( $department_ref ) : null;
		if ( '' !== $department_ref && ( ! $department || $department->city_ref !== $city_ref ) ) {
			$errors->add( 'np_department_invalid', __( 'The selected department does not belong to the selected city.', 'novaposhta' ) );
		}
	}

	public static function save_order( $order, $data ) {
		if ( ! self::is_novaposhta_selected( $data['shipping_method'] ?? array() ) ) {
			return;
		}

		$city       = self::get_city( sanitize_text_field( wp_unslash( $data['np_city_ref'] ?? '' ) ) );
		$department = self::get_department( sanitize_text_field( wp_unslash( $data['np_department_ref'] ?? '' ) ) );
		if ( ! $city || ! $department || $department->city_ref !== $city->ref ) {
			return;
		}

		$order->set_shipping_city( $city->name );
		$order->set_shipping_address_1( $department->name );
		$order->update_meta_data( '_novaposhta_city_ref', $city->ref );
		$order->update_meta_data( '_novaposhta_city', $city->name );
		$order->update_meta_data( '_novaposhta_department_ref', $department->ref );
		$order->update_meta_data( '_novaposhta_department', $department->name );
	}

	public static function save_block_order( $order, $request ) {
		$chosen_methods = WC()->session ? WC()->session->get( "chosen_shipping_methods", array() ) : array();
		if ( ! self::is_novaposhta_selected( $chosen_methods ) ) {
			return;
		}

		$extensions = $request->get_param( "extensions" );
		$selection  = is_array( $extensions ) && isset( $extensions["novaposhta"] ) && is_array( $extensions["novaposhta"] ) ? $extensions["novaposhta"] : array();
		$city       = self::get_city( sanitize_text_field( $selection["city_ref"] ?? "" ) );
		$department = self::get_department( sanitize_text_field( $selection["department_ref"] ?? "" ) );

		if ( ! $city ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( "novaposhta_city_required", __( "Please select a Nova Poshta city.", "novaposhta" ), 400 );
		}
		if ( ! $department || $department->city_ref !== $city->ref ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( "novaposhta_department_required", __( "Please select a valid Nova Poshta department for the selected city.", "novaposhta" ), 400 );
		}

		$order->set_shipping_city( $city->name );
		$order->set_shipping_address_1( $department->name );
		$order->update_meta_data( "_novaposhta_city_ref", $city->ref );
		$order->update_meta_data( "_novaposhta_city", $city->name );
		$order->update_meta_data( "_novaposhta_department_ref", $department->ref );
		$order->update_meta_data( "_novaposhta_department", $department->name );
	}

	public static function render_admin_order_data( $order ) {
		$city       = $order->get_meta( '_novaposhta_city' );
		$department = $order->get_meta( '_novaposhta_department' );
		if ( $city && $department ) {
			echo '<p><strong>' . esc_html__( 'Nova Poshta:', 'novaposhta' ) . '</strong><br>' .
				esc_html( $city ) . '<br>' . esc_html( $department ) . '</p>';
		}
	}

	public static function render_email_order_data( $order, $sent_to_admin, $plain_text, $email ) {
		$city       = $order->get_meta( '_novaposhta_city' );
		$department = $order->get_meta( '_novaposhta_department' );
		if ( ! $city || ! $department ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Nova Poshta delivery', 'novaposhta' ) . ":\n" . esc_html( $city ) . "\n" . esc_html( $department ) . "\n";
		} else {
			echo '<h2>' . esc_html__( 'Nova Poshta delivery', 'novaposhta' ) . '</h2><p>' . esc_html( $city ) . '<br>' . esc_html( $department ) . '</p>';
		}
	}

	public static function ajax_search_cities() {
		check_ajax_referer( 'np_checkout', 'nonce' );
		global $wpdb;

		$term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );
		$page = max( 1, absint( $_GET['page'] ?? 1 ) );
		if ( mb_strlen( $term ) < 2 ) {
			wp_send_json( array( 'results' => array(), 'pagination' => array( 'more' => false ) ) );
		}

		$limit     = 30;
		$offset    = ( $page - 1 ) * $limit;
		$cache_key = 'cities-v2:' . md5( mb_strtolower( $term ) . ':' . $page );
		$response  = NP_Cache::get( $cache_key );
		if ( false === $response ) {
			$contains = '%' . $wpdb->esc_like( $term ) . '%';
			$prefix   = $wpdb->esc_like( $term ) . '%';
			$rows     = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ref,name,area_name FROM {$wpdb->prefix}np_cities
					WHERE name LIKE %s OR name_ru LIKE %s
					ORDER BY CASE WHEN name = %s OR name_ru = %s THEN 0 WHEN name LIKE %s OR name_ru LIKE %s THEN 1 ELSE 2 END, name
					LIMIT %d OFFSET %d",
					$contains,
					$contains,
					$term,
					$term,
					$prefix,
					$prefix,
					$limit + 1,
					$offset
				)
			);
			$more     = count( $rows ) > $limit;
			if ( $more ) {
				array_pop( $rows );
			}
			$response = array(
				'results'    => array_map(
					static function ( $city ) {
						return array( 'id' => $city->ref, 'text' => self::city_label( $city ) );
					},
					$rows
				),
				'pagination' => array( 'more' => $more ),
			);
			NP_Cache::set( $cache_key, $response );
		}
		wp_send_json( $response );
	}

	public static function ajax_get_departments() {
		check_ajax_referer( 'np_checkout', 'nonce' );
		global $wpdb;

		$city_ref = sanitize_text_field( wp_unslash( $_GET['city_ref'] ?? '' ) );
		$term     = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );
		$page     = max( 1, absint( $_GET['page'] ?? 1 ) );
		if ( '' === $city_ref || ! self::get_city( $city_ref ) ) {
			wp_send_json( array( 'results' => array(), 'pagination' => array( 'more' => false ) ) );
		}

		$limit     = 50;
		$offset    = ( $page - 1 ) * $limit;
		$cache_key = 'departments-v2:' . md5( $city_ref . ':' . mb_strtolower( $term ) . ':' . $page );
		$response  = NP_Cache::get( $cache_key );
		if ( false === $response ) {
			if ( '' === $term ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT ref,name FROM {$wpdb->prefix}np_departments WHERE city_ref = %s ORDER BY number,name LIMIT %d OFFSET %d",
						$city_ref,
						$limit + 1,
						$offset
					)
				);
			} else {
				$contains = '%' . $wpdb->esc_like( $term ) . '%';
				$prefix   = $wpdb->esc_like( $term ) . '%';
				$rows     = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT ref,name FROM {$wpdb->prefix}np_departments
						WHERE city_ref = %s AND (name LIKE %s OR name_ru LIKE %s OR short_address LIKE %s)
						ORDER BY CASE WHEN name LIKE %s OR name_ru LIKE %s THEN 0 ELSE 1 END, number,name
						LIMIT %d OFFSET %d",
						$city_ref,
						$contains,
						$contains,
						$contains,
						$prefix,
						$prefix,
						$limit + 1,
						$offset
					)
				);
			}

			$more = count( $rows ) > $limit;
			if ( $more ) {
				array_pop( $rows );
			}
			$response = array(
				'results'    => array_map(
					static function ( $department ) {
						return array( 'id' => $department->ref, 'text' => $department->name );
					},
					$rows
				),
				'pagination' => array( 'more' => $more ),
			);
			NP_Cache::set( $cache_key, $response );
		}
		wp_send_json( $response );
	}

	public static function is_novaposhta_selected( $methods ) {
		foreach ( (array) $methods as $method ) {
			if ( 'novaposhta' === $method || 0 === strpos( $method, 'novaposhta:' ) ) {
				return true;
			}
		}
		return false;
	}

	public static function get_city( $ref ) {
		global $wpdb;
		if ( '' === (string) $ref ) {
			return null;
		}
		$key   = 'city:' . $ref;
		$value = NP_Cache::get( $key );
		if ( false === $value ) {
			$value = $wpdb->get_row( $wpdb->prepare( "SELECT ref,name,area_name FROM {$wpdb->prefix}np_cities WHERE ref = %s", $ref ) );
			NP_Cache::set( $key, $value ?: 0 );
		}
		return $value ?: null;
	}

	public static function get_department( $ref ) {
		global $wpdb;
		if ( '' === (string) $ref ) {
			return null;
		}
		$key   = 'department:' . $ref;
		$value = NP_Cache::get( $key );
		if ( false === $value ) {
			$value = $wpdb->get_row( $wpdb->prepare( "SELECT ref,city_ref,name FROM {$wpdb->prefix}np_departments WHERE ref = %s", $ref ) );
			NP_Cache::set( $key, $value ?: 0 );
		}
		return $value ?: null;
	}

	private static function city_label( $city ) {
		return $city->area_name ? sprintf( '%1$s — %2$s', $city->name, $city->area_name ) : $city->name;
	}
}
