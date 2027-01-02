<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Tools;

use Counterhand\Features\Playground\ShopHelper\ProductQuote;
use Counterhand\Features\Tokens\Domain\ApiScope;
use Counterhand\Shared\Exception\ToolCallException;
use Counterhand\Shared\Tool\ToolGroup;

defined( 'ABSPATH' ) || exit;

final readonly class GetProductTool extends ShopperTool {

	private const MAX_VARIATIONS  = 20;
	private const MAX_DESCRIPTION = 2000;

	public function __construct( private ShopProducts $products ) {}

	public function name(): string {
		return 'get_product';
	}

	public function description(): string {
		return 'One product in detail: description, properties, and for a product with options each option\'s price and stock. Use the id from search_products. Show it with [[product:ID]], and next to it one paragraph from quotes that answers the question with [[quote:KEY]].';
	}

	public function reads(): string {
		return __( 'A product\'s description, properties and options', 'counterhand-mcp-for-woocommerce' );
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'id' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'The product.',
				],
			],
			'required'             => [ 'id' ],
			'additionalProperties' => false,
		];
	}

	public function required_scope(): ApiScope {
		return ApiScope::ProductsRead;
	}

	public function group(): ToolGroup {
		return ToolGroup::Products;
	}

	public function execute( array $arguments ): array {
		$product = $this->products->visible( (int) $arguments['id'] );

		if ( null === $product ) {
			throw new ToolCallException( 'The shop has no such product.' );
		}

		$text = ShopProducts::plain( $product['short_description'] . "\n" . $product['description'] );
		$fact = ShopProducts::fact( $product );

		return [
			'product'     => $fact->to_array(),
			'description' => mb_substr( $text, 0, self::MAX_DESCRIPTION ),
			'quotes'      => array_map( static fn ( ProductQuote $quote ): array => $quote->to_array(), ProductQuote::all_in( $product['short_description'] . "\n" . $product['description'], $fact ) ),
			'properties'  => array_map(
				static fn ( array $attribute ): array => [
					'name'   => (string) ( $attribute['name'] ?? '' ),
					'values' => array_column( (array) ( $attribute['terms'] ?? [] ), 'name' ),
				],
				array_values( array_filter( (array) ( $product['attributes'] ?? [] ), 'is_array' ) )
			),
			'options'     => 'variable' === ( $product['type'] ?? '' ) ? $this->products->variations_of( (int) $arguments['id'], self::MAX_VARIATIONS ) : [],
		];
	}
}
