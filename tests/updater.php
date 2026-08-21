<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'API360_SYNC_VERSION', '1.5.4' );
define( 'THREESIXTY_API_SYNC_PATH', dirname( __DIR__ ) . '/' );

function add_filter() {}
function plugin_basename( $file ) { return '360-api-sync/' . basename( $file ); }
function sanitize_text_field( $value ) { return (string) $value; }
function sanitize_key( $value ) { return (string) $value; }
function esc_url_raw( $value ) { return (string) $value; }
function wp_kses_post( $value ) { return (string) $value; }
function is_wp_error() { return false; }
function wp_remote_retrieve_response_code() { return 500; }
function wp_remote_retrieve_body() { return ''; }
function wp_remote_get() { return array(); }
function trailingslashit( $value ) { return rtrim( $value, '/\\' ) . '/'; }
function untrailingslashit( $value ) { return rtrim( $value, '/\\' ); }
function updater_expect( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); } echo "PASS: $message\n"; }

require dirname( __DIR__ ) . '/includes/updater.php';

$temp = sys_get_temp_dir() . '/api-sync-updater-' . uniqid();
mkdir( $temp );

$unrelated = $temp . '/unrelated-plugin';
mkdir( $unrelated );
file_put_contents( $unrelated . '/unrelated-plugin.php', "<?php\n/* Plugin Name: Unrelated */\n" );
$original = trailingslashit( $unrelated );
$result = \ThreeSixty\ApiSync\Updater::rename_github_package( $original, $temp, null, array( 'type'=>'plugin' ) );
updater_expect( $original === $result && is_dir( $unrelated ), 'empty plugin metadata does not claim an unrelated upload' );
$result = \ThreeSixty\ApiSync\Updater::rename_github_package( $original, $temp, null, array( 'type'=>'plugin', 'plugin'=>'unrelated-plugin/unrelated-plugin.php' ) );
updater_expect( $original === $result && is_dir( $unrelated ), 'explicit unrelated plugin basename is ignored' );

$github_dir = $temp . '/360-api-sync-main';
mkdir( $github_dir );
file_put_contents( $github_dir . '/360-api-sync.php', "<?php\n/* Plugin Name: 360 API Sync */\n" );
$renamed = \ThreeSixty\ApiSync\Updater::rename_github_package( trailingslashit( $github_dir ), $temp, null, array( 'type'=>'plugin' ) );
$canonical = $temp . '/360-api-sync';
updater_expect( trailingslashit( $canonical ) === $renamed && is_dir( $canonical ), 'proven API Sync GitHub package normalizes with a trailing slash' );

$collision = $temp . '/360-api-sync-feature';
mkdir( $collision );
file_put_contents( $collision . '/360-api-sync.php', "<?php\n/* Plugin Name: 360 API Sync */\n" );
$collision_source = trailingslashit( $collision );
$result = \ThreeSixty\ApiSync\Updater::rename_github_package( $collision_source, $temp, null, array( 'type'=>'plugin', 'plugin'=>'360-api-sync/360-api-sync.php' ) );
updater_expect( $collision_source === $result && is_dir( $collision ) && is_dir( $canonical ), 'existing canonical target is never overwritten' );

unlink( $unrelated . '/unrelated-plugin.php' );
rmdir( $unrelated );
unlink( $canonical . '/360-api-sync.php' );
rmdir( $canonical );
unlink( $collision . '/360-api-sync.php' );
rmdir( $collision );
rmdir( $temp );

echo "API Sync updater tests passed.\n";
