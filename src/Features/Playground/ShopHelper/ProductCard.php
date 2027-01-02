<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** A product as a shopper sees it, with what the law wants beside it. */
final readonly class ProductCard {

	public function __construct(
		public ProductFact $product,
		public HazardLabel $hazard,
		public string $quote = '',
	) {}

	/** @return array<string, string> */
	public function to_array(): array {
		$card = [
			'name'    => $this->product->name,
			'link'    => $this->product->link,
			'image'   => '',
			'price'   => '',
			'stock'   => '',
			'quote'   => '',
			'caution' => $this->hazard->text,
		];

		// An offer must name the hazard. Nobody has said what it is, so this is only a way to the product page.
		if ( ! $this->hazard->is_complete ) {
			return $card;
		}

		return [
			...$card,
			'image' => $this->product->image,
			'price' => $this->product->price,
			'stock' => $this->product->stock,
			'quote' => $this->quote,
		];
	}
}
