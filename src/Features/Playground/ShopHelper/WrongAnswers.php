<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** How often shoppers called an answer wrong, by what it showed. No message is kept. */
final readonly class WrongAnswers {

	private const PREFIX = 'wrong:';
	private const MOST   = 9999;

	public function __construct( private SpendLedgerInterface $ledger ) {}

	/** @param list<string> $shown */
	public function count( array $shown ): void {
		$expires_at = new \DateTimeImmutable( '+30 days', new \DateTimeZone( 'UTC' ) );

		foreach ( $shown as $reference ) {
			$this->ledger->reserve( self::PREFIX . $reference, 1, self::MOST, $expires_at );
		}
	}

	/** @return array<string, int> Most often first. */
	public function counts(): array {
		$counts = [];

		foreach ( $this->ledger->used_by_prefix( self::PREFIX ) as $bucket => $count ) {
			$counts[ substr( $bucket, strlen( self::PREFIX ) ) ] = $count;
		}

		arsort( $counts );

		return $counts;
	}
}
