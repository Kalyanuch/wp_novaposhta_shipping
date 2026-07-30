<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

wp_clear_scheduled_hook( 'novaposhta_cron_sync_batch' );

$timestamp = wp_next_scheduled( 'novaposhta_daily_sync' );
while ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'novaposhta_daily_sync' );
	$timestamp = wp_next_scheduled( 'novaposhta_daily_sync' );
}

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}np_departments" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}np_cities" );

delete_option( 'novaposhta_settings' );
delete_option( 'novaposhta_db_version' );
delete_option( 'novaposhta_cache_version' );
delete_option( 'novaposhta_last_sync' );
delete_option( 'novaposhta_last_sync_error' );
delete_option( 'novaposhta_last_sync_cities' );
delete_option( 'novaposhta_last_sync_departments' );
delete_option( 'novaposhta_last_sync_error_cities' );
delete_option( 'novaposhta_last_sync_error_departments' );
delete_transient( 'novaposhta_sync_lock' );
