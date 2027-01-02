<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Doubles;

use Counterhand\Features\Playground\ShopHelper\SpendLedgerInterface;

/** Counts as the table does; the one-statement guarantee itself is the e2e spec's to prove. */
final class InMemorySpendLedger implements SpendLedgerInterface {

	/** @var array<string, int> */
	public array $used = [];

	public bool $is_broken = false;

	public function reserve( string $bucket, int $amount, int $limit, \DateTimeImmutable $expires_at ): bool {
		if ( $this->is_broken || ( $this->used[ $bucket ] ?? 0 ) + $amount > $limit ) {
			return false;
		}

		$this->used[ $bucket ] = ( $this->used[ $bucket ] ?? 0 ) + $amount;

		return true;
	}

	public function settle( string $bucket, int $reserved, int $used ): void {
		$this->used[ $bucket ] = max( 0, ( $this->used[ $bucket ] ?? 0 ) + $used - $reserved );
	}

	public function used( string $bucket ): int {
		return $this->used[ $bucket ] ?? 0;
	}

	public function used_by_prefix( string $prefix ): array {
		return array_filter( $this->used, static fn ( string $bucket ): bool => str_starts_with( $bucket, $prefix ), ARRAY_FILTER_USE_KEY );
	}

	public function forget_expired( \DateTimeImmutable $now ): void {}
}
