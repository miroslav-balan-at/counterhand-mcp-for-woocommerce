<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** What the owner's key may be used for in a day, and how much of it one visitor may take. */
final readonly class SpendGuard {

	/** Loose, because phones on one mobile network share an address. */
	private const MESSAGES_PER_VISITOR_AND_HOUR = 60;

	/** One visitor may use a quarter of the day, but never too little for a single answer. */
	private const SHARES_IN_A_DAY = 4;
	private const SMALLEST_SHARE  = 50000;
	private const FEWEST_MESSAGES = 10;

	/** Each holds one of the server's few PHP processes, which the shop needs too. */
	private const ANSWERS_AT_ONCE             = 3;
	private const ANSWERS_AT_ONCE_PER_VISITOR = 2;
	private const RUNNING_WINDOW              = 2 * MINUTE_IN_SECONDS;

	public function __construct(
		private SpendLedgerInterface $ledger,
		private ShopHelperSettings $settings,
	) {}

	public function admits_message( string $visitor ): bool {
		$person = self::visitor( $visitor );
		$limit  = $this->settings->options()->daily_messages;
		$share  = max( self::FEWEST_MESSAGES, intdiv( $limit, self::SHARES_IN_A_DAY ) );

		return $this->ledger->reserve( $person . ':' . gmdate( 'Y-m-d-H' ), 1, self::MESSAGES_PER_VISITOR_AND_HOUR, self::in( 'PT2H' ) )
			&& $this->ledger->reserve( self::today( $person . ':messages' ), 1, $share, self::in( 'P2D' ) )
			&& $this->ledger->reserve( self::today( 'messages' ), 1, $limit, self::in( 'P2D' ) );
	}

	/** Null when the visitor or the day has no room left. */
	public function reserve_tokens( int $tokens, string $visitor ): ?TokenReservation {
		$limit       = $this->settings->options()->daily_tokens;
		$reservation = new TokenReservation( self::today( self::visitor( $visitor ) . ':tokens' ), self::today( 'tokens' ), $tokens );

		if ( ! $this->ledger->reserve( $reservation->visitor_bucket, $tokens, max( self::SMALLEST_SHARE, intdiv( $limit, self::SHARES_IN_A_DAY ) ), self::in( 'P2D' ) ) ) {
			return null;
		}

		if ( $this->ledger->reserve( $reservation->day_bucket, $tokens, $limit, self::in( 'P2D' ) ) ) {
			return $reservation;
		}

		$this->ledger->settle( $reservation->visitor_bucket, $tokens, 0 );

		return null;
	}

	public function settle_tokens( TokenReservation $reservation, int $used ): void {
		$this->ledger->settle( $reservation->visitor_bucket, $reservation->tokens, $used );
		$this->ledger->settle( $reservation->day_bucket, $reservation->tokens, $used );
	}

	/** Asked before anything is stored, so a spent day adds no row for every new visitor. */
	public function is_day_spent(): bool {
		return $this->messages_today() >= $this->settings->options()->daily_messages;
	}

	/** Null when this visitor, or everyone together, is having too many answers written. */
	public function start_answer( string $visitor ): ?AnswerPlace {
		// Counted per time window, because a request that died never gives its place back.
		$window = intdiv( time(), self::RUNNING_WINDOW );
		$person = 'running:' . self::visitor( $visitor );
		$place  = new AnswerPlace( $person . ':' . $window, 'running:shop:' . $window );

		if ( ! $this->take_place( $person, $window, self::ANSWERS_AT_ONCE_PER_VISITOR ) ) {
			return null;
		}

		if ( $this->take_place( 'running:shop', $window, self::ANSWERS_AT_ONCE ) ) {
			return $place;
		}

		$this->ledger->settle( $place->visitor_bucket, 1, 0 );

		return null;
	}

	public function finish_answer( AnswerPlace $place ): void {
		$this->ledger->settle( $place->visitor_bucket, 1, 0 );
		$this->ledger->settle( $place->shop_bucket, 1, 0 );
	}

	/** Those begun just before the window changed are still being written. */
	private function take_place( string $who, int $window, int $limit ): bool {
		return $this->ledger->reserve( $who . ':' . $window, 1, $limit - $this->ledger->used( $who . ':' . ( $window - 1 ) ), self::in( 'PT10M' ) );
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

	private static function visitor( string $visitor ): string {
		return 'visitor:' . hash_hmac( 'md5', $visitor, wp_salt() );
	}

	private static function in( string $interval ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) )->add( new \DateInterval( $interval ) );
	}
}
