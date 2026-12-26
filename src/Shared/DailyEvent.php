<?php

declare( strict_types=1 );

namespace Counterhand\Shared;

defined( 'ABSPATH' ) || exit;

/**
 * A daily cron event, scheduled once it is missing.
 *
 * Not while the plugin boots: scheduling reads the cron schedules, WooCommerce
 * translates its schedule labels as they are read, and before init that is a
 * "translation loaded too early" notice on the first request after activation.
 */
final class DailyEvent {

	public static function keep_scheduled( string $hook ): void {
		$schedule = static function () use ( $hook ): void {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', $hook );
			}
		};

		if ( did_action( 'init' ) ) {
			$schedule();

			return;
		}

		add_action( 'init', $schedule );
	}
}
