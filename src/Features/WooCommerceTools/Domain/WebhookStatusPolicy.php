<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * A webhook only sends while it is active, so an app may stop one but never start one:
 * an instruction hidden in a customer's note could otherwise turn a paused export of
 * every order back on.
 */
final readonly class WebhookStatusPolicy implements ArgumentPolicy {

	public function verdict( array $arguments ): Verdict {
		$status = strtolower( trim( (string) ( $arguments['status'] ?? '' ) ) );

		if ( 'active' !== $status ) {
			return Verdict::allow();
		}

		return Verdict::deny( 'An active webhook sends the store\'s data to another service, so resuming one is left to a person in WooCommerce > Settings > Advanced > Webhooks. Pausing or disabling one works here.' );
	}
}
