<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Brain\Monkey\Functions;
use Counterhand\Features\Playground\ShopHelper\Tools\SearchProductsTool;
use Counterhand\Features\Playground\ShopHelper\Tools\ShopProducts;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestResult;
use Counterhand\Tests\Doubles\FakeRestGateway;
use Counterhand\Tests\Unit\TestCase;

final class ShopperToolsTest extends TestCase {

	public function test_a_search_always_leaves_out_what_the_shop_hides(): void {
		$gateway = new FakeRestGateway();

		( new SearchProductsTool( new ShopProducts( $gateway ) ) )->execute( [ 'search' => 'mop' ] );

		self::assertSame( 'search', $gateway->call()['params']['catalog_visibility'] );
		self::assertSame( 8, $gateway->call()['params']['per_page'] );
		self::assertSame( '/wc/store/v1/products', $gateway->call()['route']->path_template() );
	}

	public function test_a_limit_of_nothing_never_means_every_product(): void {
		$gateway = new FakeRestGateway();

		( new ShopProducts( $gateway ) )->matching( [], 0 );

		self::assertSame( 1, $gateway->call()['params']['per_page'] );
	}

	public function test_a_product_behind_a_password_is_left_out(): void {
		Functions\when( 'wc_get_product' )->justReturn( false );
		$gateway = new FakeRestGateway();
		$gateway->will_return(
			new RestResult(
				[
					[
						'id'                    => 1,
						'is_password_protected' => true,
					],
				]
			)
		);

		self::assertSame( 0, ( new SearchProductsTool( new ShopProducts( $gateway ) ) )->execute( [] )['count'] );
	}
}
