<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\ShopHelper\Persistence\SpendSchema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin-owned table; the name comes from SpendSchema, every value is prepared.
final readonly class WpdbSpendLedger implements SpendLedgerInterface {

	public function reserve( string $bucket, int $amount, int $limit, \DateTimeImmutable $expires_at ): bool {
		global $wpdb;

		SpendSchema::maybe_upgrade();

		$table = SpendSchema::table_name();

		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (bucket, used, expires_at) VALUES (%s, 0, %s)", $bucket, $expires_at->format( 'Y-m-d H:i:s' ) ) );

		// The check and the addition are one statement: read first, and parallel requests would all find room.
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET used = used + %d WHERE bucket = %s AND used + %d <= %d", $amount, $bucket, $amount, $limit ) );
	}

	public function settle( string $bucket, int $reserved, int $used ): void {
		global $wpdb;

		$table = SpendSchema::table_name();

		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET used = IF(used + %d > %d, used + %d - %d, 0) WHERE bucket = %s", $used, $reserved, $used, $reserved, $bucket ) );
	}

	public function used( string $bucket ): int {
		global $wpdb;

		SpendSchema::maybe_upgrade();

		$table = SpendSchema::table_name();

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT used FROM {$table} WHERE bucket = %s", $bucket ) );
	}

	public function used_by_prefix( string $prefix ): array {
		global $wpdb;

		SpendSchema::maybe_upgrade();

		$table = SpendSchema::table_name();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT bucket, used FROM {$table} WHERE bucket LIKE %s", $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A );

		return array_map( 'intval', array_column( $rows, 'used', 'bucket' ) );
	}

	public function forget_expired( \DateTimeImmutable $now ): void {
		global $wpdb;

		$table = SpendSchema::table_name();

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at < %s", $now->format( 'Y-m-d H:i:s' ) ) );
	}
}
