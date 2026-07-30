<?php

defined( 'ABSPATH' ) || exit;

class NP_Sync {
	const CRON_BATCH_HOOK = 'novaposhta_cron_sync_batch';
	const PAGE_SIZE       = 500;
	const JOB_TTL         = 2 * HOUR_IN_SECONDS;

	public static function init() {
		add_action( NP_Installer::CRON_HOOK, array( __CLASS__, 'cron_sync' ) );
		add_action( self::CRON_BATCH_HOOK, array( __CLASS__, 'cron_process_batch' ), 10, 2 );
	}

	public static function cron_sync() {
		$job = self::start( 'cities', 'cron' );
		if ( is_wp_error( $job ) ) {
			self::record_error( 'cities', $job->get_error_message() );
			return;
		}

		wp_schedule_single_event( time() + 1, self::CRON_BATCH_HOOK, array( 'cities', $job['job_id'] ) );
	}

	public static function cron_process_batch( $type, $job_id ) {
		$result = self::process_batch( $type, $job_id );
		if ( is_wp_error( $result ) ) {
			self::record_error( $type, $result->get_error_message() );
			return;
		}

		if ( empty( $result['done'] ) ) {
			wp_schedule_single_event( time() + 5, self::CRON_BATCH_HOOK, array( $type, $job_id ) );
			return;
		}

		if ( 'cities' === $type ) {
			$departments = self::start( 'departments', 'cron' );
			if ( is_wp_error( $departments ) ) {
				self::record_error( 'departments', $departments->get_error_message() );
				return;
			}
			wp_schedule_single_event( time() + 5, self::CRON_BATCH_HOOK, array( 'departments', $departments['job_id'] ) );
		}
	}

	public static function start( $type, $source = 'manual' ) {
		$type = self::validate_type( $type );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$settings = get_option( 'novaposhta_settings', array() );
		$api_key  = isset( $settings['api_key'] ) ? trim( $settings['api_key'] ) : '';
		if ( '' === $api_key ) {
			return new WP_Error( 'np_no_api_key', __( 'Enter a Nova Poshta API key before synchronizing.', 'novaposhta' ) );
		}

		$active_job_id = get_transient( self::lock_key( $type ) );
		if ( $active_job_id ) {
			$active_job = get_transient( self::job_key( $type, $active_job_id ) );
			if ( is_array( $active_job ) ) {
				return self::public_job( $active_job );
			}
			delete_transient( self::lock_key( $type ) );
		}

		$job = array(
			'job_id'     => wp_generate_uuid4(),
			'type'       => $type,
			'source'     => sanitize_key( $source ),
			'sync_token' => wp_generate_password( 20, false, false ),
			'page'       => 1,
			'received'   => 0,
			'updated'    => 0,
			'new'        => 0,
			'deleted'    => 0,
			'started'    => current_time( 'mysql' ),
		);

		self::save_job( $job );
		delete_option( 'novaposhta_last_sync_error_' . $type );

		return self::public_job( $job );
	}

	public static function process_batch( $type, $job_id ) {
		$type = self::validate_type( $type );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$job_id = sanitize_text_field( $job_id );
		$job    = get_transient( self::job_key( $type, $job_id ) );
		if ( ! is_array( $job ) || $job_id !== get_transient( self::lock_key( $type ) ) ) {
			return new WP_Error( 'np_sync_expired', __( 'This synchronization job expired. Start it again.', 'novaposhta' ) );
		}

		$settings = get_option( 'novaposhta_settings', array() );
		$api      = new NP_API( $settings['api_key'] ?? '' );
		$items    = 'cities' === $type
			? $api->get_cities( $job['page'], self::PAGE_SIZE )
			: $api->get_departments( $job['page'], self::PAGE_SIZE );

		if ( is_wp_error( $items ) ) {
			self::record_error( $type, $items->get_error_message() );
			self::save_job( $job );
			return $items;
		}

		$batch_stats = self::save_items( $type, $items, $job['sync_token'] );
		if ( is_wp_error( $batch_stats ) ) {
			self::record_error( $type, $batch_stats->get_error_message() );
			self::save_job( $job );
			return $batch_stats;
		}

		$job['received'] += $batch_stats['received'];
		$job['updated']  += $batch_stats['updated'];
		$job['new']      += $batch_stats['new'];
		$job['page']++;
		$done = count( $items ) < self::PAGE_SIZE;

		if ( $done ) {
			global $wpdb;
			$table          = self::table_name( $type );
			$job['deleted'] = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE sync_token != %s", $job['sync_token'] ) );
			$job['completed'] = current_time( 'mysql' );
			$job['stored']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

			update_option( 'novaposhta_last_sync_' . $type, self::public_job( $job ), false );
			self::update_combined_last_sync( $type, $job );
			delete_option( 'novaposhta_last_sync_error_' . $type );
			delete_transient( self::job_key( $type, $job_id ) );
			delete_transient( self::lock_key( $type ) );
			NP_Cache::flush();
		} else {
			self::save_job( $job );
		}

		$result         = self::public_job( $job );
		$result['done'] = $done;
		return $result;
	}

	private static function save_items( $type, array $items, $sync_token ) {
		global $wpdb;

		$valid_items = array_values(
			array_filter(
				$items,
				static function ( $item ) use ( $type ) {
					return is_array( $item ) && ! empty( $item['Ref'] ) && ! empty( $item['Description'] ) && ( 'cities' === $type || ! empty( $item['CityRef'] ) );
				}
			)
		);
		$refs        = array_map( static function ( $item ) { return sanitize_text_field( $item['Ref'] ); }, $valid_items );
		$existing    = array();

		if ( $refs ) {
			$placeholders = implode( ',', array_fill( 0, count( $refs ), '%s' ) );
			$query        = $wpdb->prepare( 'SELECT ref FROM ' . self::table_name( $type ) . " WHERE ref IN ({$placeholders})", $refs );
			$existing     = array_fill_keys( $wpdb->get_col( $query ), true );
		}

		$stats = array(
			'received' => count( $valid_items ),
			'updated'  => 0,
			'new'      => 0,
		);

		$wpdb->query( 'START TRANSACTION' );

		foreach ( $valid_items as $item ) {
			$ref   = sanitize_text_field( $item['Ref'] );
			$saved = 'cities' === $type ? self::save_city( $item, $sync_token ) : self::save_department( $item, $sync_token );
			if ( false === $saved ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'np_database_error', $wpdb->last_error ?: __( 'Could not save Nova Poshta data.', 'novaposhta' ) );
			}
			isset( $existing[ $ref ] ) ? $stats['updated']++ : $stats['new']++;
		}

		$wpdb->query( 'COMMIT' );

		return $stats;
	}

	private static function save_city( array $item, $sync_token ) {
		global $wpdb;
		return $wpdb->replace(
			$wpdb->prefix . 'np_cities',
			array(
				'ref'        => sanitize_text_field( $item['Ref'] ),
				'name'       => sanitize_text_field( $item['Description'] ),
				'name_ru'    => sanitize_text_field( $item['DescriptionRu'] ?? '' ),
				'area_ref'   => sanitize_text_field( $item['Area'] ?? '' ),
				'area_name'  => sanitize_text_field( $item['AreaDescription'] ?? '' ),
				'updated_at' => current_time( 'mysql' ),
				'sync_token' => $sync_token,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	private static function save_department( array $item, $sync_token ) {
		global $wpdb;
		return $wpdb->replace(
			$wpdb->prefix . 'np_departments',
			array(
				'ref'           => sanitize_text_field( $item['Ref'] ),
				'city_ref'      => sanitize_text_field( $item['CityRef'] ),
				'number'        => absint( $item['Number'] ?? 0 ),
				'name'          => sanitize_text_field( $item['Description'] ),
				'name_ru'       => sanitize_text_field( $item['DescriptionRu'] ?? '' ),
				'short_address' => sanitize_text_field( $item['ShortAddress'] ?? '' ),
				'latitude'      => isset( $item['Latitude'] ) && is_numeric( $item['Latitude'] ) ? $item['Latitude'] : null,
				'longitude'     => isset( $item['Longitude'] ) && is_numeric( $item['Longitude'] ) ? $item['Longitude'] : null,
				'category'      => sanitize_text_field( $item['CategoryOfWarehouse'] ?? '' ),
				'updated_at'    => current_time( 'mysql' ),
				'sync_token'    => $sync_token,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s' )
		);
	}

	private static function update_combined_last_sync( $type, array $job ) {
		$last              = get_option( 'novaposhta_last_sync', array() );
		$last[ $type ]     = $job['received'];
		$last['completed'] = $job['completed'];
		$last['statistics'][ $type ] = self::public_job( $job );
		update_option( 'novaposhta_last_sync', $last, false );
	}

	private static function record_error( $type, $message ) {
		update_option( 'novaposhta_last_sync_error_' . sanitize_key( $type ), sanitize_text_field( $message ), false );
		update_option( 'novaposhta_last_sync_error', sanitize_text_field( $message ), false );
	}

	private static function save_job( array $job ) {
		set_transient( self::lock_key( $job['type'] ), $job['job_id'], self::JOB_TTL );
		set_transient( self::job_key( $job['type'], $job['job_id'] ), $job, self::JOB_TTL );
	}

	private static function public_job( array $job ) {
		unset( $job['sync_token'], $job['source'] );
		return $job;
	}

	private static function validate_type( $type ) {
		$type = sanitize_key( $type );
		return in_array( $type, array( 'cities', 'departments' ), true )
			? $type
			: new WP_Error( 'np_invalid_sync_type', __( 'Invalid synchronization type.', 'novaposhta' ) );
	}

	private static function table_name( $type ) {
		global $wpdb;
		return 'cities' === $type ? $wpdb->prefix . 'np_cities' : $wpdb->prefix . 'np_departments';
	}

	private static function lock_key( $type ) {
		return 'novaposhta_sync_lock_' . $type;
	}

	private static function job_key( $type, $job_id ) {
		return 'novaposhta_sync_job_' . $type . '_' . $job_id;
	}
}
