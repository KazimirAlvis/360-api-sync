<?php

namespace ThreeSixty\ApiSync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Remote_Auth {
	private const WINDOW = 300;
	private static $mode = '';

	public static function init(): void {
		add_action( '360_api_sync_delete_replay_key', array( __CLASS__, 'delete_replay_key' ) );
	}

	/** @return true|\WP_Error */
	public static function authorize( \WP_REST_Request $request ) {
		$settings = Api_Client::get_settings();
		$inbound  = trim( (string) ( $settings['inbound_sync_secret'] ?? '' ) );
		if ( '' !== $inbound && self::has_signature_headers( $request ) ) {
			return self::authorize_signature( $request, $inbound );
		}

		$provided = trim( (string) $request->get_header( 'x-api-key' ) );
		$secret   = '' !== $inbound ? $inbound : trim( (string) ( $settings['api_key'] ?? '' ) );
		if ( '' === $secret ) {
			return new \WP_Error( '360_api_sync_remote_auth_unavailable', __( 'Remote sync authentication is not configured.', '360-api-sync' ), array( 'status' => 503 ) );
		}
		if ( '' === $provided || ! hash_equals( $secret, $provided ) ) {
			return new \WP_Error( '360_api_sync_remote_auth_failed', __( 'Invalid remote sync credential.', '360-api-sync' ), array( 'status' => 401 ) );
		}

		$rate_key = '360_api_sync_remote_rate_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		if ( false !== get_transient( $rate_key ) ) {
			return new \WP_Error( '360_api_sync_remote_rate_limited', __( 'Remote sync requests are temporarily rate limited.', '360-api-sync' ), array( 'status' => 429 ) );
		}
		set_transient( $rate_key, 1, MINUTE_IN_SECONDS );
		self::$mode = '' !== $inbound ? 'legacy_inbound_secret' : 'deprecated_api_key_fallback';
		return true;
	}

	public static function mode(): string { return self::$mode; }

	private static function has_signature_headers( \WP_REST_Request $request ): bool {
		return '' !== (string) $request->get_header( 'x-360-timestamp' ) || '' !== (string) $request->get_header( 'x-360-signature' );
	}

	/** @return true|\WP_Error */
	private static function authorize_signature( \WP_REST_Request $request, string $secret ) {
		$timestamp  = (int) $request->get_header( 'x-360-timestamp' );
		$request_id = sanitize_text_field( (string) $request->get_header( 'x-360-request-id' ) );
		$signature  = strtolower( trim( (string) $request->get_header( 'x-360-signature' ) ) );
		if ( $timestamp <= 0 || abs( time() - $timestamp ) > self::WINDOW ) {
			return new \WP_Error( '360_api_sync_remote_timestamp_invalid', __( 'Remote sync timestamp is outside the allowed window.', '360-api-sync' ), array( 'status' => 401 ) );
		}
		if ( '' === $request_id || strlen( $request_id ) > 128 || ! preg_match( '/^[A-Za-z0-9._:-]+$/', $request_id ) ) {
			return new \WP_Error( '360_api_sync_remote_request_id_invalid', __( 'A valid request ID is required.', '360-api-sync' ), array( 'status' => 400 ) );
		}
		$body_hash = hash( 'sha256', (string) $request->get_body() );
		$expected  = hash_hmac( 'sha256', $timestamp . "\n" . $request_id . "\n" . $body_hash, $secret );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $signature ) || ! hash_equals( $expected, $signature ) ) {
			return new \WP_Error( '360_api_sync_remote_signature_invalid', __( 'Remote sync signature is invalid.', '360-api-sync' ), array( 'status' => 401 ) );
		}
		$replay_key = '360_api_replay_' . md5( $request_id );
		if ( ! add_option( $replay_key, time(), '', false ) ) {
			return new \WP_Error( '360_api_sync_remote_replay', __( 'Remote sync request has already been used.', '360-api-sync' ), array( 'status' => 409 ) );
		}
		wp_schedule_single_event( time() + self::WINDOW + MINUTE_IN_SECONDS, '360_api_sync_delete_replay_key', array( $replay_key ) );
		self::$mode = 'hmac';
		return true;
	}

	public static function delete_replay_key( string $key ): void {
		if ( 0 === strpos( $key, '360_api_replay_' ) ) { delete_option( $key ); }
	}
}
