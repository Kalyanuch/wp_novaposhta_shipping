<?php

defined( 'ABSPATH' ) || exit;

class NP_API {
	const ENDPOINT = 'https://api.novaposhta.ua/v2.0/json/';

	private $api_key;

	public function __construct( $api_key ) {
		$this->api_key = trim( (string) $api_key );
	}

	public function get_cities( $page = 1, $limit = 500 ) {
		return $this->request(
			'getCities',
			array(
				'Page'  => (string) absint( $page ),
				'Limit' => (string) absint( $limit ),
			)
		);
	}

	public function get_departments( $page = 1, $limit = 500 ) {
		return $this->request(
			'getWarehouses',
			array(
				'Page'          => (string) absint( $page ),
				'Limit'         => (string) absint( $limit ),
				'AllWarehouses' => '1',
			)
		);
	}

	private function request( $method, array $properties ) {
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'apiKey'           => $this->api_key,
						'modelName'        => 'Address',
						'calledMethod'      => $method,
						'methodProperties' => $properties,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'np_api_request_failed', sprintf( __( 'Nova Poshta API request failed: %s', 'novaposhta' ), $response->get_error_message() ) );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $body ) ) {
			return new WP_Error( 'np_http_error', sprintf( __( 'Nova Poshta API returned HTTP %d.', 'novaposhta' ), $status ) );
		}
		if ( empty( $body['success'] ) ) {
			$errors = ! empty( $body['errors'] ) && is_array( $body['errors'] ) ? implode( '; ', $body['errors'] ) : __( 'Unknown API error.', 'novaposhta' );
			return new WP_Error( 'np_api_error', $errors );
		}

		return isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
	}
}
