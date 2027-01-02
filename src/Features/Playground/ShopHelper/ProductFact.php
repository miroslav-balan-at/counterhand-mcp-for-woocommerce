<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** A product as the shop shows it. Every value comes from WooCommerce, none from a model. */
final readonly class ProductFact {

	/** @param list<int> $category_ids With their parents. */
	public function __construct(
		public int $id,
		public string $name,
		public string $link,
		public string $image,
		public string $price,
		public string $stock,
		public bool $in_stock,
		public bool $on_sale,
		public array $category_ids,
	) {}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || ! is_int( $data['id'] ?? null ) ) {
			return null;
		}

		return new self(
			$data['id'],
			(string) ( $data['name'] ?? '' ),
			(string) ( $data['link'] ?? '' ),
			(string) ( $data['image'] ?? '' ),
			(string) ( $data['price'] ?? '' ),
			(string) ( $data['stock'] ?? '' ),
			(bool) ( $data['in_stock'] ?? false ),
			(bool) ( $data['on_sale'] ?? false ),
			array_values( array_map( 'intval', (array) ( $data['category_ids'] ?? [] ) ) ),
		);
	}
}
