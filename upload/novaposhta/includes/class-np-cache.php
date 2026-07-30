<?php

defined( 'ABSPATH' ) || exit;

class NP_Cache {
	const GROUP = 'novaposhta';

	public static function get( $key ) {
		$version = (int) get_option( 'novaposhta_cache_version', 1 );
		$key     = $version . ':' . $key;
		$value   = wp_cache_get( $key, self::GROUP );

		if ( false !== $value ) {
			return $value;
		}

		$value = get_transient( 'np_' . md5( $key ) );
		if ( false !== $value ) {
			wp_cache_set( $key, $value, self::GROUP, HOUR_IN_SECONDS );
		}

		return $value;
	}

	public static function set( $key, $value, $expiration = HOUR_IN_SECONDS ) {
		$version = (int) get_option( 'novaposhta_cache_version', 1 );
		$key     = $version . ':' . $key;
		wp_cache_set( $key, $value, self::GROUP, $expiration );
		set_transient( 'np_' . md5( $key ), $value, $expiration );
	}

	public static function flush() {
		update_option( 'novaposhta_cache_version', time(), false );
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( self::GROUP );
		}
	}
}
