<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * A delivery URL is often the only key to the receiving end: whoever holds a Zapier or
 * Slack hook address can post to it, and Pipedream puts that key in the subdomain. The
 * service it goes to is what a person needs to judge a webhook, so the model gets the
 * registrable domain and nothing below it.
 */
final readonly class WebhookDestinationRedaction implements RecordRedaction {

	private const FIELD = 'delivery_url';

	/** Second-level labels under a country code that are not a domain of their own, as in co.uk. */
	private const SHARED_SECOND_LEVELS = [ 'ac', 'co', 'com', 'edu', 'gov', 'gv', 'ltd', 'ne', 'net', 'or', 'org', 'plc' ];

	public function redact( array $record ): array {
		if ( ! array_key_exists( self::FIELD, $record ) ) {
			return $record;
		}

		$address = is_string( $record[ self::FIELD ] ) ? $record[ self::FIELD ] : '';
		$scheme  = wp_parse_url( $address, PHP_URL_SCHEME );
		$host    = wp_parse_url( $address, PHP_URL_HOST );
		$port    = wp_parse_url( $address, PHP_URL_PORT );

		unset( $record[ self::FIELD ] );

		$record['delivers_to'] = is_string( $scheme ) && is_string( $host )
			? $scheme . '://' . self::registrable( $host ) . ( is_int( $port ) ? ':' . $port : '' )
			: '';

		return $record;
	}

	private static function registrable( string $host ): string {
		if ( false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
			return $host;
		}

		$labels = explode( '.', strtolower( $host ) );
		$count  = count( $labels );
		$kept   = $count >= 3 && 2 === strlen( $labels[ $count - 1 ] ) && in_array( $labels[ $count - 2 ], self::SHARED_SECOND_LEVELS, true ) ? 3 : 2;

		return $count > $kept ? '*.' . implode( '.', array_slice( $labels, -$kept ) ) : implode( '.', $labels );
	}
}
