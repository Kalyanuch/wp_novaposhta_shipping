<?php

defined( 'ABSPATH' ) || exit;

class NP_Admin {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_novaposhta_start_sync', array( __CLASS__, 'ajax_start_sync' ) );
		add_action( 'wp_ajax_novaposhta_process_sync', array( __CLASS__, 'ajax_process_sync' ) );
		add_action( 'admin_post_novaposhta_clear_cache', array( __CLASS__, 'handle_clear_cache' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Nova Poshta', 'novaposhta' ),
			__( 'Nova Poshta', 'novaposhta' ),
			'manage_woocommerce',
			'novaposhta',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'novaposhta',
			'novaposhta_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'api_key'            => sanitize_text_field( $input['api_key'] ?? '' ),
			'minimum_cart_total' => wc_format_decimal( $input['minimum_cart_total'] ?? '' ),
		);
	}

	public static function enqueue_assets( $hook ) {
		if ( 'woocommerce_page_novaposhta' !== $hook ) {
			return;
		}

		wp_enqueue_script( 'np-admin', NP_URL . 'assets/js/admin.js', array( 'jquery' ), NP_VERSION, true );
		wp_enqueue_style( 'np-admin', NP_URL . 'assets/css/admin.css', array(), NP_VERSION );
		wp_localize_script(
			'np-admin',
			'npAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'novaposhta_admin_sync' ),
				'starting'   => __( 'Starting synchronization…', 'novaposhta' ),
				'processing' => __( 'Receiving page %1$d… Received: %2$d, updated: %3$d, new: %4$d.', 'novaposhta' ),
				'complete'   => __( 'Complete. Received: %1$d, updated: %2$d, new: %3$d.', 'novaposhta' ),
				'retry'      => __( 'The update stopped: %s You can click the button to retry from the same page.', 'novaposhta' ),
				'buttonBusy' => __( 'Updating…', 'novaposhta' ),
			)
		);
	}

	public static function ajax_start_sync() {
		self::authorize_ajax();
		$result = NP_Sync::start( sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ), 'manual' );
		self::send_ajax_result( $result );
	}

	public static function ajax_process_sync() {
		self::authorize_ajax();
		$result = NP_Sync::process_batch(
			sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ),
			sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) )
		);
		self::send_ajax_result( $result );
	}

	private static function send_ajax_result( $result ) {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	private static function authorize_ajax() {
		check_ajax_referer( 'novaposhta_admin_sync', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to update Nova Poshta data.', 'novaposhta' ) ), 403 );
		}
	}

	public static function handle_clear_cache() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Nova Poshta settings.', 'novaposhta' ) );
		}
		check_admin_referer( 'novaposhta_clear_cache' );
		NP_Cache::flush();
		wp_safe_redirect( add_query_arg( 'np_cache_cleared', 1, admin_url( 'admin.php?page=novaposhta' ) ) );
		exit;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		global $wpdb;
		$settings = get_option( 'novaposhta_settings', array() );
		$counts   = array(
			'cities'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}np_cities" ),
			'departments' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}np_departments" ),
		);
		?>
		<div class="wrap np-admin-wrap">
			<h1><?php esc_html_e( 'Nova Poshta', 'novaposhta' ); ?></h1>
			<?php if ( isset( $_GET['np_cache_cleared'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Nova Poshta cache cleared.', 'novaposhta' ); ?></p></div>
			<?php endif; ?>

			<div id="np-sync-notice" class="notice inline np-sync-notice" hidden><p aria-live="polite"></p></div>

			<div class="np-card">
				<h2><?php esc_html_e( 'Settings', 'novaposhta' ); ?></h2>
				<form method="post" action="options.php">
					<?php settings_fields( 'novaposhta' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="novaposhta_api_key"><?php esc_html_e( 'API key', 'novaposhta' ); ?></label></th>
							<td>
								<input type="password" class="regular-text" id="novaposhta_api_key" name="novaposhta_settings[api_key]" value="<?php echo esc_attr( $settings['api_key'] ?? '' ); ?>" autocomplete="off">
								<p class="description"><?php esc_html_e( 'Used only for secure server-to-server directory requests.', 'novaposhta' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="novaposhta_minimum"><?php esc_html_e( 'Minimum cart total', 'novaposhta' ); ?></label></th>
							<td>
								<input type="number" min="0" step="0.01" id="novaposhta_minimum" name="novaposhta_settings[minimum_cart_total]" value="<?php echo esc_attr( $settings['minimum_cart_total'] ?? '' ); ?>">
								<p class="description"><?php printf( esc_html__( 'Minimum discounted cart contents total in %s. Leave empty or enter 0 for no minimum.', 'novaposhta' ), esc_html( get_woocommerce_currency() ) ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save settings', 'novaposhta' ) ); ?>
				</form>
			</div>

			<h2 class="np-section-title"><?php esc_html_e( 'Directory data', 'novaposhta' ); ?></h2>
			<p><?php esc_html_e( 'Updates run in small batches to prevent server timeouts. Keep this page open until the selected update finishes. WP-Cron performs the same process automatically each day.', 'novaposhta' ); ?></p>

			<div class="np-directory-grid">
				<?php self::render_sync_card( 'cities', __( 'Cities', 'novaposhta' ), $counts['cities'] ); ?>
				<?php self::render_sync_card( 'departments', __( 'Departments', 'novaposhta' ), $counts['departments'] ); ?>
			</div>

			<div class="np-cache-row">
				<div>
					<strong><?php esc_html_e( 'Checkout cache', 'novaposhta' ); ?></strong>
					<p class="description"><?php esc_html_e( 'Clear cached city searches and department lists after troubleshooting or external data changes.', 'novaposhta' ); ?></p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="novaposhta_clear_cache">
					<?php wp_nonce_field( 'novaposhta_clear_cache' ); ?>
					<?php submit_button( __( 'Clear cache', 'novaposhta' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	private static function render_sync_card( $type, $title, $count ) {
		$last  = get_option( 'novaposhta_last_sync_' . $type, array() );
		$error = get_option( 'novaposhta_last_sync_error_' . $type, '' );
		?>
		<section class="np-directory-card" data-type="<?php echo esc_attr( $type ); ?>">
			<h3><?php echo esc_html( $title ); ?></h3>
			<p class="np-record-count"><span><?php echo esc_html( number_format_i18n( $count ) ); ?></span> <?php esc_html_e( 'stored records', 'novaposhta' ); ?></p>
			<div class="np-last-result">
				<?php if ( ! empty( $last['completed'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Last update:', 'novaposhta' ); ?></strong> <?php echo esc_html( $last['completed'] ); ?></p>
					<p class="np-statistics"><?php self::render_statistics( $last ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'No completed update recorded yet.', 'novaposhta' ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( $error ) : ?>
				<p class="np-previous-error"><?php printf( esc_html__( 'Last error: %s', 'novaposhta' ), esc_html( $error ) ); ?></p>
			<?php endif; ?>
			<div class="np-progress" hidden>
				<span class="spinner"></span>
				<span class="np-progress-text" aria-live="polite"></span>
			</div>
			<button type="button" class="button button-secondary np-sync-button" data-type="<?php echo esc_attr( $type ); ?>">
				<?php printf( esc_html__( 'Update %s', 'novaposhta' ), esc_html( $title ) ); ?>
			</button>
		</section>
		<?php
	}

	private static function render_statistics( array $stats ) {
		printf(
			/* translators: 1: received, 2: updated, 3: new records */
			esc_html__( 'Received: %1$s, updated: %2$s, new: %3$s.', 'novaposhta' ),
			esc_html( number_format_i18n( $stats['received'] ?? 0 ) ),
			esc_html( number_format_i18n( $stats['updated'] ?? 0 ) ),
			esc_html( number_format_i18n( $stats['new'] ?? 0 ) )
		);
	}
}
