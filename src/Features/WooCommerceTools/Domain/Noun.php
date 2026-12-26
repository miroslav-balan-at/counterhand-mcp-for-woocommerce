<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * A resource's noun as it reads in a tool description. The descriptor's own
 * strings double as result keys ("product_categories"), so they cannot change,
 * and a model told to "List product_categories" reads a key, not a sentence.
 */
final readonly class Noun {

	public static function readable( string $key ): string {
		return str_replace( '_', ' ', $key );
	}

	/** Every noun here that starts with a "u" sounds like "you" ("a unit"), so only a, e, i and o take "an". */
	public static function with_article( string $key ): string {
		$noun = self::readable( $key );

		return ( 1 === preg_match( '/^[aeio]/i', $noun ) ? 'an ' : 'a ' ) . $noun;
	}
}
