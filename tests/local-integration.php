<?php

define( 'WP_USE_THEMES', false );
require '/Users/kazalvis/Documents/WP Sites/360-dev/wp-load.php';

use ThreeSixty\ApiSync\Clinic_Sync;
use ThreeSixty\ApiSync\Doctor_Sync;
use ThreeSixty\ApiSync\Image_Importer;
use ThreeSixty\ApiSync\Run_Status;
use ThreeSixty\ApiSync\Snapshot_Guard;
use ThreeSixty\ApiSync\Sync_Lock;

function stage1_expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	echo "PASS: {$message}\n";
}

function stage1_make_attachment( int $post_id, string $directory, string $filename ): int {
	$uploads = wp_upload_dir();
	$target_directory = trailingslashit( $uploads['basedir'] ) . trim( $directory, '/' );
	wp_mkdir_p( $target_directory );
	$file = trailingslashit( $target_directory ) . $filename;
	file_put_contents( $file, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=' ) );
	return (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $filename, 'post_status' => 'inherit' ), $file, $post_id );
}

$created_posts = array();
$created_attachments = array();
$original_cursor = get_option( '360_api_last_sync', null );
$original_last_run = get_option( '360_api_sync_last_run_result', null );

try {
	$suffix = strtolower( wp_generate_password( 8, false, false ) );
	$organization_id = 'stage1-clinic-' . $suffix;
	$clinic_id = wp_insert_post( array( 'post_type' => 'clinic', 'post_status' => 'draft', 'post_title' => 'Stage 1 Test Clinic ' . $suffix ) );
	$created_posts[] = $clinic_id;
	update_post_meta( $clinic_id, '_360_organization_id', $organization_id );
	update_post_meta( $clinic_id, 'organization_id', $organization_id );
	update_post_meta( $clinic_id, 'clinic_organization_id', $organization_id );
	$seed = array(
		'clinic_addresses' => array( array( 'street' => 'Old Street', 'city' => 'Old City', 'state' => 'CA', 'zip' => '90001', 'lat' => '1', 'lng' => '2' ) ),
		'clinic_states' => array( 'CA' ), 'clinic_reviews' => array( array( 'reviewer' => 'Old', 'review' => 'Old review' ) ),
		'_360_phone' => '111', 'clinic_phone' => '111', '_cpt360_clinic_phone' => '111',
		'_360_website_url' => 'https://old.example', 'clinic_website' => 'https://old.example', '_clinic_website_url' => 'https://old.example',
		'_360_assessment_id' => 'old-assessment', 'clinic_assessment_id' => 'old-assessment', '_cpt360_assessment_id' => 'old-assessment',
	);
	foreach ( $seed as $key => $value ) update_post_meta( $clinic_id, $key, $value );

	$clinic_sync = new Clinic_Sync();
	$absent = $clinic_sync->sync( array( array( 'organization_id' => $organization_id, 'clinic_name' => 'Stage 1 Test Clinic ' . $suffix ) ) );
	stage1_expect( '111' === get_post_meta( $clinic_id, '_360_phone', true ), 'clinic absent phone preserves value' );
	stage1_expect( 'https://old.example' === get_post_meta( $clinic_id, '_360_website_url', true ), 'clinic absent website preserves value' );
	stage1_expect( array( 'CA' ) === get_post_meta( $clinic_id, 'clinic_states', true ), 'clinic absent state preserves value' );
	stage1_expect( ! empty( get_post_meta( $clinic_id, 'clinic_addresses', true ) ), 'clinic absent address preserves value' );
	stage1_expect( ! empty( get_post_meta( $clinic_id, 'clinic_reviews', true ) ), 'clinic absent reviews preserve value' );

	$empty_payload = array( 'organization_id' => $organization_id, 'clinic_name' => 'Stage 1 Test Clinic ' . $suffix, 'addresses' => array(), 'states' => array(), 'reviews' => array(), 'phone' => '', 'website_url' => '', 'assessment_id' => '', 'clinic_info' => array(), 'logo_url' => '' );
	$clinic_sync->sync( array( $empty_payload ) );
	foreach ( array( '_360_phone', 'clinic_phone', '_cpt360_clinic_phone', '_360_website_url', 'clinic_website', '_clinic_website_url', '_360_assessment_id', 'clinic_assessment_id', '_cpt360_assessment_id', 'clinic_addresses', 'clinic_states', 'clinic_reviews', 'clinic_info', '_clinic_logo_id' ) as $key ) {
		stage1_expect( '' === get_post_meta( $clinic_id, $key, true ), 'clinic explicit empty clears ' . $key );
	}

	$logo_url = 'https://picsum.photos/' . $organization_id . '.png';
	$logo_attachment = stage1_make_attachment( $clinic_id, '360-clinics/' . $organization_id, 'clinic-' . $organization_id . '-logo.png' );
	$created_attachments[] = $logo_attachment;
	stage1_expect( $logo_attachment > 0 && file_exists( get_attached_file( $logo_attachment ) ), 'clinic fixture attachment exists' );
	update_post_meta( $clinic_id, '_360_clinic_logo_url', $logo_url );
	update_post_meta( $clinic_id, '_360_clinic_logo_id', $logo_attachment );
	$logo_probe = Image_Importer::import_clinic_logo( $logo_url, $organization_id, $clinic_id );
	stage1_expect( ! is_wp_error( $logo_probe ) && $logo_attachment === (int) $logo_probe, 'clinic existing logo is reusable without network' );
	$populated = array( 'organization_id' => $organization_id, 'clinic_name' => 'Stage 1 Test Clinic ' . $suffix, 'addresses' => array( array( 'street' => 'New Street', 'city' => 'New City', 'state' => 'TX', 'zip' => '75001', 'lat' => '32.9', 'lng' => '-96.8' ) ), 'states' => array( 'TX' ), 'reviews' => array( array( 'author' => 'New', 'comment' => 'New review' ) ), 'phone' => '222', 'website_url' => 'https://new.example', 'assessment_id' => 'new-assessment', 'clinic_info' => array( array( 'label' => 'Hours', 'value' => 'Always' ) ), 'logo_url' => $logo_url );
	$clinic_result = $clinic_sync->sync( array( $populated ) );
	stage1_expect( '222' === get_post_meta( $clinic_id, '_360_phone', true ), 'clinic populated phone replaces value' );
	stage1_expect( array( 'TX' ) === get_post_meta( $clinic_id, 'clinic_states', true ), 'clinic populated state replaces value' );
	stage1_expect( 'New Street' === get_post_meta( $clinic_id, 'clinic_addresses', true )[0]['street'], 'clinic populated address replaces value' );
	stage1_expect( $logo_attachment === (int) get_post_meta( $clinic_id, '_clinic_logo_id', true ), 'clinic populated logo synchronizes aliases' );

	$doctor_external_id = 'stage1-doctor-' . $suffix;
	$doctor_slug = 'stage1-doctor-' . $suffix;
	$doctor_id = wp_insert_post( array( 'post_type' => 'doctor', 'post_status' => 'publish', 'post_title' => 'Stage 1 Test Doctor' ) );
	$created_posts[] = $doctor_id;
	update_post_meta( $doctor_id, '_360_doctor_id', $doctor_external_id );
	update_post_meta( $doctor_id, 'doctor_id', $doctor_external_id );
	update_post_meta( $doctor_id, '_360_doctor_slug', $doctor_slug );
	update_post_meta( $doctor_id, 'doctor_slug', $doctor_slug );
	update_post_meta( $doctor_id, 'clinic_id', array( $clinic_id ) );
	update_post_meta( $doctor_id, '_doctor_photo_id', 999999 );
	$doctor_sync = new Doctor_Sync();
	$doctor_base = array( 'doctor_id' => $doctor_external_id, 'doctor_slug' => $doctor_slug, 'doctor_name' => 'Stage 1 Test Doctor', 'organization_id' => $organization_id );
	$doctor_sync->sync( array( array( 'organization_id' => $organization_id, 'doctors' => array( $doctor_base ) ) ) );
	stage1_expect( 999999 === (int) get_post_meta( $doctor_id, '_doctor_photo_id', true ), 'doctor absent photo preserves value' );
	$doctor_empty = $doctor_base; $doctor_empty['photo_url'] = '';
	$doctor_sync->sync( array( array( 'organization_id' => $organization_id, 'doctors' => array( $doctor_empty ) ) ) );
	stage1_expect( '' === get_post_meta( $doctor_id, '_doctor_photo_id', true ), 'doctor explicit empty photo clears value' );

	$photo_url = 'https://picsum.photos/' . $doctor_slug . '.png';
	$photo_attachment = stage1_make_attachment( $doctor_id, '360-doctors/' . $organization_id, 'doctor-' . $doctor_slug . '-' . $doctor_id . '.png' );
	$created_attachments[] = $photo_attachment;
	stage1_expect( $photo_attachment > 0 && file_exists( get_attached_file( $photo_attachment ) ), 'doctor fixture attachment exists' );
	update_post_meta( $doctor_id, '_360_doctor_photo_url', $photo_url );
	update_post_meta( $doctor_id, '_360_doctor_photo_id', $photo_attachment );
	$doctor_photo = $doctor_base; $doctor_photo['photo_url'] = $photo_url;
	$doctor_sync->sync( array( array( 'organization_id' => $organization_id, 'doctors' => array( $doctor_photo ) ) ) );
	stage1_expect( $photo_attachment === (int) get_post_meta( $doctor_id, '_doctor_photo_id', true ), 'doctor changed photo synchronizes aliases' );


	// The new mode must backfill even when the payload timestamp is unchanged.
	$old_time = '2020-01-01T00:00:00Z';
	$cursor = '2030-01-01T00:00:00Z';
	foreach ( array( 'global', 'api' ) as $mode ) {
		$clinic_mode = array( 'organization_id' => $organization_id, 'organization_id_mode' => $mode, 'clinic_name' => 'Stage 1 Test Clinic ' . $suffix, 'updated_at' => $old_time );
		$doctor_mode = array_merge( $doctor_base, array( 'organization_id_mode' => $mode, 'updated_at' => $old_time ) );
		$clinic_sync->sync( array( $clinic_mode ), $cursor );
		$mode_result = $doctor_sync->sync( array( array_merge( $clinic_mode, array( 'doctors' => array( $doctor_mode ) ) ) ), $cursor );
		stage1_expect( $mode === get_post_meta( $clinic_id, '_360_organization_id_mode', true ), 'clinic mode saved: ' . $mode );
		stage1_expect( $mode === get_post_meta( $doctor_id, '_360_organization_id_mode', true ), 'doctor mode saved: ' . $mode );
		stage1_expect( $organization_id === get_post_meta( $clinic_id, '_360_organization_id', true ), 'clinic identity preserved' );
		stage1_expect( $organization_id === get_post_meta( $doctor_id, '_360_organization_id', true ), 'doctor identity preserved' );
		stage1_expect( empty( $mode_result['retryable_failures'] ), 'mode change preserves relationship' );
	}

	$doctor_inactive = $doctor_base; $doctor_inactive['status'] = 'inactive'; $doctor_inactive['updated_at'] = '2020-01-01T00:00:00Z';
	$doctor_sync->sync( array( array( 'organization_id' => $organization_id, 'doctors' => array( $doctor_inactive ) ) ), '2030-01-01T00:00:00Z' );
	stage1_expect( 'draft' === get_post_status( $doctor_id ), 'explicit inactive doctor drafts despite old timestamp' );

	wp_update_post( array( 'ID' => $doctor_id, 'post_status' => 'publish' ) );
	update_post_meta( $doctor_id, 'clinic_id', array( $clinic_id ) );
	$unresolved = $doctor_base; $unresolved['organization_id'] = 'missing-' . $suffix;
	$relationship_result = $doctor_sync->sync( array( array( 'organization_id' => 'missing-' . $suffix, 'doctors' => array( $unresolved ) ) ) );
	stage1_expect( ! empty( $relationship_result['retryable_failures'] ), 'unresolved relationship is retryable' );
	stage1_expect( array( $clinic_id ) === get_post_meta( $doctor_id, 'clinic_id', true ), 'unresolved relationship preserves existing relationship' );
	stage1_expect( ! Run_Status::advances_cursor( Run_Status::classify( array(), $relationship_result ) ), 'unresolved relationship blocks cursor' );

	stage1_expect( ! Snapshot_Guard::is_complete( array() ), 'missing snapshot marker blocks reconciliation' );
	stage1_expect( ! Snapshot_Guard::is_complete( array( 'snapshot_complete' => false ) ), 'false snapshot marker blocks reconciliation' );
	stage1_expect( ! Snapshot_Guard::is_complete( array( 'snapshot_complete' => 1 ) ), 'numeric snapshot marker blocks reconciliation' );
	stage1_expect( ! Snapshot_Guard::is_complete( array( 'snapshot_complete' => 'true' ) ), 'string snapshot marker blocks reconciliation' );
	stage1_expect( Snapshot_Guard::is_complete( array( 'snapshot_complete' => true ) ), 'boolean snapshot marker permits reconciliation' );

	update_option( '360_api_last_sync', 'cursor-before-conflict', false );
	$held = Sync_Lock::acquire( 'integration-test' );
	$conflict = ThreeSixty\ApiSync\Cron::run_sync( 'manual' );
	stage1_expect( 'conflict' === $conflict['status'], 'active lock produces conflict' );
	stage1_expect( ! empty( $conflict['run_id'] ) && empty( $conflict['lock']['owner'] ), 'conflict exposes run ID but not owner token' );
	stage1_expect( 'cursor-before-conflict' === get_option( '360_api_last_sync' ), 'lock conflict does not advance cursor' );
	Sync_Lock::release( $held['owner'] );

	stage1_expect( Run_Status::advances_cursor( Run_Status::SUCCESS ), 'success status advances cursor' );
	stage1_expect( Run_Status::advances_cursor( Run_Status::WARNING ), 'warning status advances cursor' );
	stage1_expect( ! Run_Status::advances_cursor( Run_Status::RETRYABLE ), 'retryable status blocks cursor' );
	stage1_expect( ! Run_Status::advances_cursor( Run_Status::FATAL ), 'fatal status blocks cursor' );
	stage1_expect( ! Run_Status::should_advance_cursor( Run_Status::SUCCESS, true ), 'dry run blocks cursor' );
	$incomplete_status = Run_Status::classify( array(), array( 'warnings' => array( 'Doctor reconciliation skipped: payload does not prove snapshot completeness.' ) ), array( 'Doctor reconciliation skipped: payload does not prove snapshot completeness.' ) );
	stage1_expect( Run_Status::WARNING === $incomplete_status && Run_Status::advances_cursor( $incomplete_status ), 'incomplete snapshot warning remains non-blocking' );

	$validate = new ReflectionMethod( Image_Importer::class, 'validate_download' );
	$validate->setAccessible( true );
	$valid_file = wp_tempnam( 'valid.png' ); file_put_contents( $valid_file, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=' ) );
	$invalid_file = wp_tempnam( 'invalid.jpg' ); file_put_contents( $invalid_file, 'not an image' );
	$large_file = wp_tempnam( 'large.jpg' ); $handle = fopen( $large_file, 'w' ); fseek( $handle, 10 * MB_IN_BYTES + 1 ); fwrite( $handle, 'x' ); fclose( $handle );
	stage1_expect( is_array( $validate->invoke( null, $valid_file, 'valid.png' ) ), 'valid PNG content accepted' );
	$gd_image = imagecreatetruecolor( 2, 2 );
	$jpeg_file = wp_tempnam( 'valid.jpg' ); imagejpeg( $gd_image, $jpeg_file );
	$gif_file = wp_tempnam( 'valid.gif' ); imagegif( $gd_image, $gif_file );
	$webp_file = wp_tempnam( 'valid.webp' ); imagewebp( $gd_image, $webp_file );
	imagedestroy( $gd_image );
	stage1_expect( is_array( $validate->invoke( null, $jpeg_file, 'valid.jpg' ) ), 'valid JPEG content accepted' );
	stage1_expect( is_array( $validate->invoke( null, $gif_file, 'valid.gif' ) ), 'valid GIF content accepted' );
	stage1_expect( is_array( $validate->invoke( null, $webp_file, 'valid.webp' ) ), 'valid WebP content accepted' );
	stage1_expect( is_wp_error( $validate->invoke( null, $invalid_file, 'invalid.jpg' ) ), 'invalid image content rejected' );
	$large_result = $validate->invoke( null, $large_file, 'large.jpg' );
	stage1_expect( is_wp_error( $large_result ) && '360_api_sync_image_too_large' === $large_result->get_error_code(), 'oversized image rejected' );
	@unlink( $valid_file ); @unlink( $jpeg_file ); @unlink( $gif_file ); @unlink( $webp_file ); @unlink( $invalid_file ); @unlink( $large_file );
} finally {
	foreach ( array_reverse( $created_attachments ) as $attachment_id ) wp_delete_attachment( $attachment_id, true );
	foreach ( array_reverse( $created_posts ) as $post_id ) wp_delete_post( $post_id, true );
	delete_option( '360_api_sync_lock' );
	if ( null === $original_cursor ) delete_option( '360_api_last_sync' ); else update_option( '360_api_last_sync', $original_cursor, false );
	if ( null === $original_last_run ) delete_option( '360_api_sync_last_run_result' ); else update_option( '360_api_sync_last_run_result', $original_last_run, false );
}

echo "Local database integration tests passed and test records were removed.\n";
