<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** What the owner's key may be used for in a day, and how much of it one visitor may take. */
final readonly class SpendGuard {

	/** Loose, because phones on one mobile network share an address. */
	private const MESSAGES_PER_VISITOR_AND_HOUR = 60;

	public function __construct(
		private SpendLedgerInterface $ledger,
		private ShopHelperSettings $settings,
	) {}

	public function admits_message( string $visitor ): bool {
		$hour   = gmdate( 'Y-m-d-H' );
		$bucket = 'visitor:' . hash_hmac( 'sha256', $visitor, wp_salt() ) . ':' . $hour;

		// Asked first, so a spent day adds no row for every new visitor.
		return $this->messages_today() < $this->settings->daily_messages()
			&& $this->ledger->reserve( $bucket, 1, self::MESSAGES_PER_VISITOR_AND_HOUR, self::in( 'PT2H' ) )
			&& $this->ledger->reserve( self::today( 'messages' ), 1, $this->settings->daily_messages(), self::in( 'P2D' ) );
	}

	/** @return string|null The day's bucket to settle, which midnight may have passed by then. Null when there is no room. */
	public function reserve_tokens( int $tokens ): ?string {
		$bucket = self::today( 'tokens' );

		return $this->ledger->reserve( $bucket, $tokens, $this->settings->daily_tokens(), self::in( 'P2D' ) ) ? $bucket : null;
	}

	public function settle_tokens( string $bucket, int $reserved, int $used ): void {
		$this->ledger->settle( $bucket, $reserved, $used );
	}

	public function messages_today(): int {
		return $this->ledger->used( self::today( 'messages' ) );
	}

	public function tokens_today(): int {
		return $this->ledger->used( self::today( 'tokens' ) );
	}

	public function purge(): void {
		$this->ledger->forget_expired( self::in( 'PT0S' ) );
	}

	/** The store's day, so a limit starts again at the owner's midnight. */
	private static function today( string $what ): string {
		return $what . ':' . wp_date( 'Y-m-d' );
	}

	private static function in( string $interval ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) )->add( new \DateInterval( $interval ) );
	}
}
