<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Tools;

use Counterhand\Features\Playground\ShopHelper\ProductFact;
use Counterhand\Features\Tokens\Domain\ApiScope;
use Counterhand\Shared\Tool\ToolGroup;

defined( 'ABSPATH' ) || exit;

final readonly class SearchProductsTool extends ShopperTool {

	private const MAX_RESULTS = 8;

	public function __construct( private ShopProducts $products ) {}

	public function name(): string {
		return 'search_products';
	}

	public function description(): string {
		return 'Find products in the shop by words from their name or description. Use one or two words in the shop\'s language, and try another word when nothing is found. Returns up to 8 products with id, price and stock. Show one with [[product:ID]].';
	}

	public function reads(): string {
		return __( 'Products shoppers can find, with price, stock and picture', 'counterhand-mcp-for-woocommerce' );
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'search'         => [
					'type'        => 'string',
					'maxLength'   => 100,
					'description' => 'One or two words to look for.',
				],
				'in_stock_only'  => [
					'type'        => 'boolean',
					'description' => 'Leave out what is sold out.',
				],
				'on_sale_only'   => [
					'type'        => 'boolean',
					'description' => 'Only reduced products.',
				],
				'cheapest_first' => [
					'type'        => 'boolean',
					'description' => 'Order by price, lowest first.',
				],
			],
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
		$filters = [];

		if ( '' !== trim( (string) ( $arguments['search'] ?? '' ) ) ) {
			$filters['search'] = trim( (string) $arguments['search'] );
		}
		if ( true === ( $arguments['in_stock_only'] ?? false ) ) {
			$filters['stock_status'] = [ 'instock' ];
		}
		if ( true === ( $arguments['on_sale_only'] ?? false ) ) {
			$filters['on_sale'] = true;
		}
		if ( true === ( $arguments['cheapest_first'] ?? false ) ) {
			$filters['orderby'] = 'price';
			$filters['order']   = 'asc';
		}

		$found = $this->products->matching( $filters, self::MAX_RESULTS );

		return [
			'products' => array_map( static fn ( ProductFact $product ): array => $product->to_array(), $found ),
			'count'    => count( $found ),
		];
	}
}
