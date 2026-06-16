<?php

namespace ThreeSixty\ApiSync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Remote_Sync_Endpoint {
	private const ROUTE_NAMESPACE = 'pr360/v1';
	private const ROUTE_PATH      = '/sync-pull';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE_PATH,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_sync_pull' ),
				'permission_callback' => array( __CLASS__, 'authorize_request' ),
			)
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function authorize_request( \WP_REST_Request $request ) {
		$provided_key = trim( (string) $request->get_header( 'x-api-key' ) );
		$settings     = Api_Client::get_settings();
		$configured   = trim( (string) ( $settings['api_key'] ?? '' ) );

		if ( '' === $configured ) {
			return new \WP_Error(
				'360_api_sync_remote_auth_unavailable',
				__( 'Remote sync authentication is not configured.', '360-api-sync' ),
				array( 'status' => 503 )
			);
		}

		if ( '' === $provided_key || ! hash_equals( $configured, $provided_key ) ) {
			return new \WP_Error(
				'360_api_sync_remote_auth_failed',
				__( 'Invalid API key.', '360-api-sync' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}

	public static function handle_sync_pull( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Cron::run_sync( 'remote' );

		$status = ! empty( $result['success'] ) ? 200 : 500;
		$body   = array(
			'success' => ! empty( $result['success'] ),
			'context' => 'remote',
			'result'  => $result,
		);

		return new \WP_REST_Response( $body, $status );
	}
}
