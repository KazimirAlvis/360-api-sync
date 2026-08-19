<?php

namespace ThreeSixty\ApiSync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sync_Lock {
	private const OPTION_KEY = '360_api_sync_lock';
	private const TTL        = 15 * MINUTE_IN_SECONDS;

	/** @return array{acquired:bool,owner:string,state:array<string,mixed>} */
	public static function acquire( string $context, string $run_id = '' ): array {
		$owner = wp_generate_uuid4();
		$now   = time();
		$value = array( 'owner' => $owner, 'run_id' => sanitize_text_field( $run_id ), 'context' => sanitize_key( $context ), 'acquired_at' => $now, 'expires_at' => $now + self::TTL, 'renewal_sequence' => 0 );

		if ( add_option( self::OPTION_KEY, $value, '', false ) ) {
			return array( 'acquired' => true, 'owner' => $owner, 'state' => self::public_state( $value ) );
		}

		$current = get_option( self::OPTION_KEY, array() );
		if ( is_array( $current ) && (int) ( $current['expires_at'] ?? 0 ) < $now ) {
			global $wpdb;
			$deleted = $wpdb->query(
				$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::OPTION_KEY, maybe_serialize( $current ) )
			);
			wp_cache_delete( self::OPTION_KEY, 'options' );
			if ( 1 === $deleted && add_option( self::OPTION_KEY, $value, '', false ) ) {
				$value['recovered_stale_lock'] = true;
				return array( 'acquired' => true, 'owner' => $owner, 'state' => self::public_state( $value ) );
			}
		}

		return array( 'acquired' => false, 'owner' => '', 'state' => is_array( $current ) ? self::public_state( $current ) : array() );
	}

	public static function release( string $owner ): bool {
		if ( '' === $owner ) {
			return false;
		}
		$current = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $current ) || ! hash_equals( (string) ( $current['owner'] ?? '' ), $owner ) ) {
			return false;
		}
		global $wpdb;
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::OPTION_KEY, maybe_serialize( $current ) ) );
		wp_cache_delete( self::OPTION_KEY, 'options' );
		return 1 === $deleted;
	}

	public static function renew( string $owner ): bool {
		if ( '' === $owner ) {
			return false;
		}
		$current = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $current ) || ! hash_equals( (string) ( $current['owner'] ?? '' ), $owner ) ) {
			return false;
		}
		$renewed = $current;
		$renewed['expires_at'] = time() + self::TTL;
		$renewed['renewed_at'] = time();
		$renewed['renewal_sequence'] = (int) ( $current['renewal_sequence'] ?? 0 ) + 1;

		global $wpdb;
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				maybe_serialize( $renewed ),
				self::OPTION_KEY,
				maybe_serialize( $current )
			)
		);
		wp_cache_delete( self::OPTION_KEY, 'options' );
		return 1 === $updated;
	}

	/** @return array<string,mixed> */
	public static function state(): array {
		$value = get_option( self::OPTION_KEY, array() );
		return is_array( $value ) ? self::public_state( $value ) : array();
	}

	/** @param array<string,mixed> $state @return array<string,mixed> */
	private static function public_state( array $state ): array {
		unset( $state['owner'] );
		return $state;
	}
}
