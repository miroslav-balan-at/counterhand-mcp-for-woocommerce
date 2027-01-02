<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** One of the few answers that may be written at the same time. */
final readonly class AnswerPlace {

	public function __construct(
		public string $visitor_bucket,
		public string $shop_bucket,
	) {}
}
