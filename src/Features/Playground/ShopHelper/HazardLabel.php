<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** What a product in a marked category must say, and whether enough is known to show its price. */
final readonly class HazardLabel {

	private function __construct(
		public string $text,
		public bool $is_marked,
		public bool $is_complete,
	) {}

	/** @param list<int> $category_ids With their parents. */
	public static function of( array $category_ids, ShopHelperOptions $options ): self {
		$hazardous = self::among( $category_ids, $options->hazardous_categories );
		$biocide   = self::among( $category_ids, $options->biocide_categories );
		$marked    = array_values( array_unique( [ ...$hazardous, ...$biocide ] ) );

		if ( [] === $marked ) {
			return new self( '', false, true );
		}

		$notes = array_values( array_intersect_key( $options->hazard_notes, array_flip( $marked ) ) );

		// Both are the official wording (Regulation (EU) 528/2012, Article 72, and Regulation (EU) 2026/2655): never reword them.
		$sentence = [] !== $biocide
			? __( 'Use biocides safely. Always read the label and product information before use.', 'counterhand-mcp-for-woocommerce' )
			: __( 'Always read the label and product information before use.', 'counterhand-mcp-for-woocommerce' );

		// Every marked category, or a note on the parent would hide that the one below has none.
		return new self( implode( ' ', array_unique( [ ...$notes, $sentence ] ) ), true, count( $notes ) === count( $marked ) );
	}

	/**
	 * @param  list<int> $category_ids
	 * @param  list<int> $marked
	 * @return list<int> The marked ones, as the owner marked them.
	 */
	private static function among( array $category_ids, array $marked ): array {
		$products = array_map( [ self::class, 'original' ], $category_ids );

		return array_values( array_filter( $marked, static fn ( int $id ): bool => in_array( self::original( $id ), $products, true ) ) );
	}

	/** A translated category has an id of its own, and a product in it is no less hazardous. WPML and Polylang both answer this. */
	public static function original( int $id ): int {
		return (int) apply_filters( 'wpml_object_id', $id, 'product_cat', true, apply_filters( 'wpml_default_language', null ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hooks.
	}
}
