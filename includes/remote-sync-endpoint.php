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
		return Remote_Auth::authorize( $request );
	}

	public static function handle_sync_pull( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Cron::run_sync( 'remote' );

		$status = 'conflict' === ( $result['status'] ?? '' ) ? 409 : ( ! empty( $result['success'] ) ? 200 : 500 );
		$body   = array(
			'success' => ! empty( $result['success'] ),
			'context' => 'remote',
			'result'  => $result,
			'auth_mode' => Remote_Auth::mode(),
		);
		if ( 'deprecated_api_key_fallback' === Remote_Auth::mode() ) {
			$body['auth_warning'] = 'Deprecated authentication fallback used. Configure a separate inbound sync secret and migrate the caller to HMAC signatures.';
		}

		return new \WP_REST_Response( $body, $status );
	}
}
