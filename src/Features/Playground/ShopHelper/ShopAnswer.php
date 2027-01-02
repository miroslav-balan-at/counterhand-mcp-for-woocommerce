<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** What a shopper sees: plain text, and facts the shop itself supplied. */
final readonly class ShopAnswer {

	/**
	 * @param list<ProductCard>   $products
	 * @param list<PolicyPassage> $passages
	 * @param list<ShippingFact>  $shipping
	 */
	public function __construct(
		public AnswerKind $kind,
		public string $text,
		public array $products = [],
		public array $passages = [],
		public array $shipping = [],
		public string $conversation_id = '',
	) {}

	public function in_conversation( string $id ): self {
		return new self( $this->kind, $this->text, $this->products, $this->passages, $this->shipping, $id );
	}

	/** What the model is reminded of next time, so "the second one" still means something. */
	public function summary(): string {
		return trim( $this->text . ' ' . implode( ', ', array_map( static fn ( ProductCard $card ): string => $card->product->name . ' (id ' . $card->product->id . ')', $this->products ) ) );
	}

	/** @return list<string> What a shopper calls wrong, if they do. */
	public function shown(): array {
		if ( [] === $this->products && [] === $this->passages && [] === $this->shipping ) {
			return [ 'nothing' ];
		}

		return array_values(
			array_unique(
				[
					...array_map( static fn ( ProductCard $card ): string => 'product:' . $card->product->id, $this->products ),
					...array_map( static fn ( PolicyPassage $passage ): string => 'policy:' . strtok( $passage->key, '-' ), $this->passages ),
					...( [] !== $this->shipping ? [ 'shipping' ] : [] ),
				]
			)
		);
	}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return [
			'kind'            => $this->kind->value,
			'text'            => $this->text,
			'products'        => array_map( static fn ( ProductCard $card ): array => $card->to_array(), $this->products ),
			'passages'        => array_map( static fn ( PolicyPassage $passage ): array => $passage->to_array(), $this->passages ),
			'shipping'        => array_map( static fn ( ShippingFact $option ): array => $option->to_array(), $this->shipping ),
			'conversation_id' => $this->conversation_id,
			'can_be_wrong'    => AnswerKind::Answered === $this->kind,
		];
	}
}
