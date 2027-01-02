<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

final readonly class GoLiveStep {

	public function __construct(
		public string $label,
		public bool $is_done,
		/** Whether shoppers stay out until it is done. */
		public bool $is_required,
	) {}
}
