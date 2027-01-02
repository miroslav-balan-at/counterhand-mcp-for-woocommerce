<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Persistence;

defined( 'ABSPATH' ) || exit;

final class SpendSchema {

	private const VERSION        = '1';
	private const VERSION_OPTION = 'counterhand_shop_helper_spend_schema_version';

	public static function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'counterhand_shop_helper_spend';
	}

	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table_name} (
			bucket VARCHAR(100) NOT NULL,
			used BIGINT UNSIGNED NOT NULL DEFAULT 0,
			expires_at DATETIME NOT NULL,
			PRIMARY KEY  (bucket),
			KEY expires_at (expires_at)
		) {$charset_collate};"
		);

		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== self::VERSION ) {
			self::install();
		}
	}
}
