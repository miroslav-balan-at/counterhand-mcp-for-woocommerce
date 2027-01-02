<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

interface SpendLedgerInterface {

	/** Adds to a bucket only if it stays within the limit. False also when the store could not count. */
	public function reserve( string $bucket, int $amount, int $limit, \DateTimeImmutable $expires_at ): bool;

	/** Replaces what was reserved with what was used. */
	public function settle( string $bucket, int $reserved, int $used ): void;

	public function used( string $bucket ): int;

	/** @return array<string, int> */
	public function used_by_prefix( string $prefix ): array;

	public function forget_expired( \DateTimeImmutable $now ): void;
}
