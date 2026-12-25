<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Domain;

defined( 'ABSPATH' ) || exit;

/** A second tool applying an update to several records per call (BatchTool). */
final readonly class BatchDescriptor {

	/**
	 * @param list<string> $post_parameters Route parameters naming posts, read in one query before the first item instead of once per item.
	 */
	public function __construct(
		public ToolName $name,
		public array $post_parameters = [],
	) {}
}
