<?php

namespace ThreeSixty\ApiSync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Run_Status {
	public const SUCCESS   = 'success';
	public const WARNING   = 'warning';
	public const RETRYABLE = 'retryable_entity_failure';
	public const FATAL     = 'fatal_failure';

	/** @param array<string,mixed> $clinic @param array<string,mixed> $doctor */
	public static function classify( array $clinic, array $doctor, array $warnings = array() ): string {
		if ( ! empty( $clinic['errors'] ) || ! empty( $doctor['errors'] ) ) {
			return self::FATAL;
		}
		if ( ! empty( $clinic['retryable_failures'] ) || ! empty( $doctor['retryable_failures'] ) ) {
			return self::RETRYABLE;
		}
		return empty( $warnings ) ? self::SUCCESS : self::WARNING;
	}

	public static function advances_cursor( string $status ): bool {
		return in_array( $status, array( self::SUCCESS, self::WARNING ), true );
	}

	public static function should_advance_cursor( string $status, bool $dry_run ): bool {
		return ! $dry_run && self::advances_cursor( $status );
	}
}
