<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\ShopHelper\Tools\ShopProducts;

defined( 'ABSPATH' ) || exit;

/** A paragraph of a product's description, word for word. */
final readonly class ProductQuote {

	private const MAX_QUOTES = 8;
	private const MAX_LENGTH = 400;

	public function __construct(
		public string $key,
		public int $product_id,
		public string $text,
	) {}

	/**
	 * Whole paragraphs, because "Cleans every floor." may be followed by "Not for wood."
	 *
	 * @return list<self>
	 */
	public static function all_in( string $description, ProductFact $product ): array {
		$quotes = [];

		foreach ( ShopProducts::paragraphs( $description ) as $number => $text ) {
			// A heading or the start of a list says nothing on its own.
			$is_complete = 1 === preg_match( '/[.!?]$/u', $text ) && ! str_contains( $text, '•' ) && mb_strlen( $text ) <= self::MAX_LENGTH;

			if ( $is_complete && ClaimCheck::allows_quote( $text, $product->name ) ) {
				$quotes[] = new self( $product->id . '-' . ( $number + 1 ), $product->id, $text );
			}
		}

		return array_slice( $quotes, 0, self::MAX_QUOTES );
	}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( mixed $data ): ?self {
		return is_array( $data ) && is_string( $data['key'] ?? null )
			? new self( $data['key'], (int) ( $data['product_id'] ?? 0 ), (string) ( $data['text'] ?? '' ) )
			: null;
	}
}
