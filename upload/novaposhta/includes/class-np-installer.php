<?php

defined( 'ABSPATH' ) || exit;

class NP_Installer {
	const CRON_HOOK = 'novaposhta_daily_sync';

	public static function activate() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate   = $wpdb->get_charset_collate();
		$cities_table      = $wpdb->prefix . 'np_cities';
		$departments_table = $wpdb->prefix . 'np_departments';

		dbDelta(
			"CREATE TABLE {$cities_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ref varchar(36) NOT NULL,
				name varchar(255) NOT NULL,
				name_ru varchar(255) NOT NULL DEFAULT '',
				area_ref varchar(36) NOT NULL DEFAULT '',
				area_name varchar(255) NOT NULL DEFAULT '',
				updated_at datetime NOT NULL,
				sync_token varchar(32) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY ref (ref),
				KEY name (name(191)),
				KEY sync_token (sync_token)
			) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$departments_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ref varchar(36) NOT NULL,
				city_ref varchar(36) NOT NULL,
				number int(10) unsigned NOT NULL DEFAULT 0,
				name varchar(255) NOT NULL,
				name_ru varchar(255) NOT NULL DEFAULT '',
				short_address varchar(255) NOT NULL DEFAULT '',
				latitude decimal(10,7) DEFAULT NULL,
				longitude decimal(10,7) DEFAULT NULL,
				category varchar(80) NOT NULL DEFAULT '',
				updated_at datetime NOT NULL,
				sync_token varchar(32) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY ref (ref),
				KEY city_ref (city_ref),
				KEY city_number (city_ref,number),
				KEY sync_token (sync_token)
			) {$charset_collate};"
		);

		update_option( 'novaposhta_db_version', NP_VERSION );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
	wp_clear_scheduled_hook( 'novaposhta_cron_sync_batch' );
		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
			$timestamp = wp_next_scheduled( self::CRON_HOOK );
		}
	}
}
