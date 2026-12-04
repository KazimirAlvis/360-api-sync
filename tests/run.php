<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'MB_IN_BYTES', 1048576 );

$test_options = array();
$test_transients = array();
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $v ) ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_file_name( $v ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $v ); }
function sanitize_title( $v ) { return sanitize_key( str_replace( ' ', '-', (string) $v ) ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, is_array( $args ) ? $args : array() ); }
function wp_generate_uuid4() { static $i = 0; return 'owner-' . ++$i; }
function add_option( $key, $value ) { global $test_options; if ( array_key_exists( $key, $test_options ) ) return false; $test_options[ $key ] = $value; return true; }
function get_option( $key, $default = false ) { global $test_options; return $test_options[ $key ] ?? $default; }
function delete_option( $key ) { global $test_options; unset( $test_options[ $key ] ); return true; }
function maybe_serialize( $value ) { return serialize( $value ); }
function wp_cache_delete() { return true; }
function __( $text ) { return $text; }
function get_transient( $key ) { global $test_transients; return $test_transients[ $key ] ?? false; }
function set_transient( $key, $value ) { global $test_transients; $test_transients[ $key ] = $value; return true; }
function wp_schedule_single_event() { return true; }
function esc_url_raw( $url ) { return filter_var( $url, FILTER_SANITIZE_URL ); }
function wp_http_validate_url( $url ) { $host = parse_url( $url, PHP_URL_HOST ); return (bool) filter_var( $url, FILTER_VALIDATE_URL ) && ! in_array( $host, array( 'localhost', '127.0.0.1' ), true ); }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
$test_post_meta = array();
function get_post_meta( $id, $key, $single = true ) { global $test_post_meta; return $test_post_meta[ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { global $test_post_meta; $test_post_meta[ $id ][ $key ] = $value; return true; }

class WP_Error {
	private $code;
	public function __construct( $code ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_REST_Request {
	private $headers; private $body;
	public function __construct( array $headers, $body = '' ) { $this->headers = array_change_key_case( $headers ); $this->body = $body; }
	public function get_header( $key ) { return $this->headers[ strtolower( $key ) ] ?? ''; }
	public function get_body() { return $this->body; }
}
class Test_WPDB {
	public $options = 'wp_options';
	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
	public function query( $prepared ) {
		global $test_options;
		if ( 0 === strpos( ltrim( $prepared[0] ), 'UPDATE' ) ) {
			list( $new_serialized, $key, $old_serialized ) = $prepared[1];
			if ( isset( $test_options[ $key ] ) && serialize( $test_options[ $key ] ) === $old_serialized ) {
				$test_options[ $key ] = unserialize( $new_serialized );
				return 1;
			}
			return 0;
		}
		$key = $prepared[1][0];
		$serialized = $prepared[1][1];
		if ( isset( $test_options[ $key ] ) && serialize( $test_options[ $key ] ) === $serialized ) { unset( $test_options[ $key ] ); return 1; }
		return 0;
	}
}
$wpdb = new Test_WPDB();

require dirname( __DIR__ ) . '/includes/sync-lock.php';
require dirname( __DIR__ ) . '/includes/run-status.php';
require dirname( __DIR__ ) . '/includes/snapshot-guard.php';
require dirname( __DIR__ ) . '/includes/image-importer.php';
require dirname( __DIR__ ) . '/includes/api-client.php';
require dirname( __DIR__ ) . '/includes/remote-auth.php';

function expect_true( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
require dirname( __DIR__ ) . '/includes/organization-id-mode.php';
$mode_class = \ThreeSixty\ApiSync\Organization_Id_Mode::class;
update_post_meta( 42, '_360_organization_id', 'original-id' );
expect_true( $mode_class::needs_update( 42, array( 'organization_id_mode' => 'global' ) ), 'global mode backfills existing record' );
$mode_class::persist( 42, array( 'organization_id_mode' => 'global' ) );
expect_true( 'global' === get_post_meta( 42, $mode_class::META_KEY ), 'global mode saved' );
expect_true( 'original-id' === get_post_meta( 42, '_360_organization_id' ), 'routing does not replace identity' );
expect_true( ! $mode_class::needs_update( 42, array( 'organization_id_mode' => 'global' ) ), 'unchanged mode skips' );
$mode_class::persist( 42, array() );
$mode_class::persist( 42, array( 'organization_id_mode' => null ) );
$mode_class::persist( 42, array( 'organization_id_mode' => 'invalid' ) );
expect_true( 'global' === get_post_meta( 42, $mode_class::META_KEY ), 'missing or invalid mode preserves existing metadata' );
$mode_class::persist( 42, array( 'organization_id_mode' => 'api' ) );
expect_true( 'api' === get_post_meta( 42, $mode_class::META_KEY ), 'switch back to API mode' );
expect_true( $mode_class::needs_update( 0, array( 'organization_id_mode' => 'api' ) ), 'new explicit-mode record is not skipped' );


$first = \ThreeSixty\ApiSync\Sync_Lock::acquire( 'cron', 'run-123' );
$second = \ThreeSixty\ApiSync\Sync_Lock::acquire( 'remote' );
expect_true( $first['acquired'] && ! $second['acquired'], 'overlapping lock rejected' );
expect_true( 'run-123' === $first['state']['run_id'] && ! isset( $first['state']['owner'] ), 'run ID is public but owner token is private' );
expect_true( \ThreeSixty\ApiSync\Sync_Lock::renew( $first['owner'] ), 'owner renews lock' );
expect_true( \ThreeSixty\ApiSync\Sync_Lock::renew( $first['owner'] ), 'owner renews lock twice without clock advancement' );
expect_true( ! \ThreeSixty\ApiSync\Sync_Lock::renew( 'not-the-owner' ), 'non-owner renewal rejected' );
$after_renewal_overlap = \ThreeSixty\ApiSync\Sync_Lock::acquire( 'remote' );
expect_true( ! $after_renewal_overlap['acquired'], 'overlap rejected after renewal' );
expect_true( \ThreeSixty\ApiSync\Sync_Lock::release( $first['owner'] ), 'owner releases lock' );

$test_options['360_api_sync_lock'] = array( 'owner' => 'stale', 'expires_at' => time() - 10 );
$recovered = \ThreeSixty\ApiSync\Sync_Lock::acquire( 'manual' );
expect_true( $recovered['acquired'], 'stale lock recovered' );
\ThreeSixty\ApiSync\Sync_Lock::release( $recovered['owner'] );

expect_true( \ThreeSixty\ApiSync\Run_Status::WARNING === \ThreeSixty\ApiSync\Run_Status::classify( array(), array(), array( 'notice' ) ), 'warning classification' );
expect_true( \ThreeSixty\ApiSync\Run_Status::WARNING === \ThreeSixty\ApiSync\Run_Status::classify( array( 'media_failures' => array( 'rejected' ) ), array(), array( 'optional media rejected' ) ), 'optional media warning is non-blocking' );
expect_true( \ThreeSixty\ApiSync\Run_Status::advances_cursor( \ThreeSixty\ApiSync\Run_Status::SUCCESS ), 'success advances cursor' );
expect_true( ! \ThreeSixty\ApiSync\Run_Status::advances_cursor( \ThreeSixty\ApiSync\Run_Status::RETRYABLE ), 'retryable blocks cursor' );
expect_true( ! \ThreeSixty\ApiSync\Run_Status::should_advance_cursor( \ThreeSixty\ApiSync\Run_Status::SUCCESS, true ), 'dry run blocks cursor' );
expect_true( ! \ThreeSixty\ApiSync\Snapshot_Guard::is_complete( array() ), 'missing snapshot marker is incomplete' );
expect_true( ! \ThreeSixty\ApiSync\Snapshot_Guard::is_complete( array( 'snapshot_complete' => 1 ) ), 'non-boolean marker is incomplete' );
expect_true( \ThreeSixty\ApiSync\Snapshot_Guard::is_complete( array( 'snapshot_complete' => true ) ), 'explicit boolean marker is complete' );

$svg = \ThreeSixty\ApiSync\Image_Importer::import_clinic_logo( 'https://example.com/logo.svg', 'org', 1 );
expect_true( is_wp_error( $svg ) && '360_api_sync_svg_rejected' === $svg->get_error_code(), 'SVG rejected' );
$private_url = \ThreeSixty\ApiSync\Image_Importer::import_clinic_logo( 'http://127.0.0.1/image.png', 'org', 1 );
expect_true( is_wp_error( $private_url ) && '360_api_sync_unsafe_image_url' === $private_url->get_error_code(), 'private URL rejected' );

$secret = 'separate-inbound-secret';
$test_options['360_api_sync_settings'] = array( 'inbound_sync_secret' => $secret );
$timestamp = time();
$request_id = 'request-1';
$body = '{}';
$signature = hash_hmac( 'sha256', $timestamp . "\n" . $request_id . "\n" . hash( 'sha256', $body ), $secret );
$signed = new WP_REST_Request( array( 'x-360-timestamp' => $timestamp, 'x-360-request-id' => $request_id, 'x-360-signature' => $signature ), $body );
expect_true( true === \ThreeSixty\ApiSync\Remote_Auth::authorize( $signed ), 'inbound HMAC accepted' );
$replay = \ThreeSixty\ApiSync\Remote_Auth::authorize( $signed );
expect_true( is_wp_error( $replay ) && '360_api_sync_remote_replay' === $replay->get_error_code(), 'replay rejected' );
$old = new WP_REST_Request( array( 'x-360-timestamp' => $timestamp - 1000, 'x-360-request-id' => 'request-2', 'x-360-signature' => $signature ), $body );
$old_result = \ThreeSixty\ApiSync\Remote_Auth::authorize( $old );
expect_true( is_wp_error( $old_result ) && '360_api_sync_remote_timestamp_invalid' === $old_result->get_error_code(), 'stale timestamp rejected' );
$legacy_inbound = new WP_REST_Request( array( 'x-api-key' => $secret ) );
expect_true( true === \ThreeSixty\ApiSync\Remote_Auth::authorize( $legacy_inbound ), 'legacy header accepts inbound secret' );
$outbound_blocked = new WP_REST_Request( array( 'x-api-key' => 'outbound-secret' ) );
$test_options['360_api_sync_settings']['api_key'] = 'outbound-secret';
expect_true( is_wp_error( \ThreeSixty\ApiSync\Remote_Auth::authorize( $outbound_blocked ) ), 'outbound API key rejected when inbound secret exists' );
$test_transients = array();
$test_options['360_api_sync_settings']['inbound_sync_secret'] = '';
expect_true( true === \ThreeSixty\ApiSync\Remote_Auth::authorize( $outbound_blocked ), 'deprecated outbound API key fallback works without inbound secret' );
expect_true( 'deprecated_api_key_fallback' === \ThreeSixty\ApiSync\Remote_Auth::mode(), 'deprecated fallback is visibly classified' );

echo "Stage 1 focused tests passed.\n";
