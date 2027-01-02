<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\McpServer\ToolRegistry;
use Counterhand\Features\Playground\ShopHelper\Tools\GetProductTool;
use Counterhand\Features\Playground\ShopHelper\Tools\SearchProductsTool;
use Counterhand\Features\Playground\ShopHelper\Tools\ShippingOptionsTool;
use Counterhand\Features\Playground\ShopHelper\Tools\ShopperTool;
use Counterhand\Features\Playground\ShopHelper\Tools\ShopPoliciesTool;
use Counterhand\Features\Playground\ShopHelper\Tools\ShopProducts;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestGatewayInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the shop helper can do. A registry of its own, so a tool that reads orders
 * or changes the store is not withheld from it but absent.
 */
final class ShopperTools {

	/** @return list<ShopperTool> */
	public static function all( RestGatewayInterface $gateway ): array {
		$products = new ShopProducts( $gateway );

		return [
			new SearchProductsTool( $products ),
			new GetProductTool( $products ),
			new ShopPoliciesTool(),
			new ShippingOptionsTool(),
		];
	}

	public static function registry( RestGatewayInterface $gateway ): ToolRegistry {
		$registry = new ToolRegistry( new ShopperSwitch() );

		foreach ( self::all( $gateway ) as $tool ) {
			$registry->add( $tool );
		}

		return $registry;
	}
}
