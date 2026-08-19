<?php

namespace ThreeSixty\ApiSync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Snapshot_Guard {
	/** @param array<string,mixed> $payload */
	public static function is_complete( array $payload ): bool {
		return array_key_exists( 'snapshot_complete', $payload ) && true === $payload['snapshot_complete'];
	}
}
