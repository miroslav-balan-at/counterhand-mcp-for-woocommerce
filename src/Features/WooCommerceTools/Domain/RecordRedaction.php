<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Domain;

defined( 'ABSPATH' ) || exit;

/** Rewrites a record before the model sees it, for a field whose full value is a credential. */
interface RecordRedaction {

	/**
	 * @param  array<string, mixed> $record
	 * @return array<string, mixed>
	 */
	public function redact( array $record ): array;
}
