<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** Names its buckets, because midnight may have passed when it is settled. */
final readonly class TokenReservation {

	public function __construct(
		public string $visitor_bucket,
		public string $day_bucket,
		public int $tokens,
	) {}
}
