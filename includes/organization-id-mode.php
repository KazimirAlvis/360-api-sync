<?php

namespace ThreeSixty\ApiSync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Questionnaire routing metadata; never changes identity or relationships. */
final class Organization_Id_Mode {
	public const META_KEY = '_360_organization_id_mode';

	public static function resolve( array $source ): string {
		$mode = $source['organization_id_mode'] ?? '';
		return in_array( $mode, array( 'api', 'global' ), true ) ? $mode : '';
	}

	public static function needs_update( int $post_id, array $source ): bool {
		$mode = self::resolve( $source );
		return '' !== $mode && ( $post_id <= 0 || $mode !== get_post_meta( $post_id, self::META_KEY, true ) );
	}

	public static function persist( int $post_id, array $source ): void {
		if ( self::needs_update( $post_id, $source ) ) {
			update_post_meta( $post_id, self::META_KEY, self::resolve( $source ) );
		}
	}
}
