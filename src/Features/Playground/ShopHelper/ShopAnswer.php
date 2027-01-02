<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** What a shopper sees: plain text, and facts the shop itself supplied. */
final readonly class ShopAnswer {

	/**
	 * @param list<ProductFact>   $products
	 * @param list<PolicyPassage> $passages
	 * @param list<ShippingFact>  $shipping
	 */
	public function __construct(
		public AnswerKind $kind,
		public string $text,
		public array $products = [],
		public array $passages = [],
		public array $shipping = [],
		public string $caution = '',
		public string $conversation_id = '',
		/** Whether the model's own words were replaced because they held a claim. */
		public bool $was_replaced = false,
	) {}

	public function in_conversation( string $id ): self {
		return new self( $this->kind, $this->text, $this->products, $this->passages, $this->shipping, $this->caution, $id, $this->was_replaced );
	}

	/** What the model is reminded of next time, so "the second one" still means something. */
	public function summary(): string {
		return trim( $this->text . ' ' . implode( ', ', array_map( static fn ( ProductFact $product ): string => $product->name . ' (id ' . $product->id . ')', $this->products ) ) );
	}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return [
			'kind'            => $this->kind->value,
			'text'            => $this->text,
			'products'        => array_map(
				static fn ( ProductFact $product ): array => [
					'name'     => $product->name,
					'link'     => $product->link,
					'image'    => $product->image,
					'price'    => $product->price,
					'stock'    => $product->stock,
					'in_stock' => $product->in_stock,
				],
				$this->products
			),
			'passages'        => array_map( static fn ( PolicyPassage $passage ): array => $passage->to_array(), $this->passages ),
			'shipping'        => array_map( static fn ( ShippingFact $option ): array => $option->to_array(), $this->shipping ),
			'caution'         => $this->caution,
			'conversation_id' => $this->conversation_id,
			'was_replaced'    => $this->was_replaced,
		];
	}
}
