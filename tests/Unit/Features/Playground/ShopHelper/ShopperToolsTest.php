<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Brain\Monkey\Functions;
use Counterhand\Features\Playground\ShopHelper\ProductFact;
use Counterhand\Features\Playground\ShopHelper\ProductQuote;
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

	/** @return list<string> */
	private static function quotes_of( string $description ): array {
		Functions\when( 'wp_strip_all_tags' )->alias( static fn ( string $text ): string => strip_tags( $text ) );

		return array_column( ProductQuote::all_in( $description, new ProductFact( 11, 'Mop', '', '', '', '', true, false, [] ) ), 'text', 'key' );
	}

	public function test_a_quote_is_a_whole_paragraph_with_its_restriction(): void {
		self::assertSame( [ '11-1' => 'For tiles, z. B. in baths. Not for wood.' ], self::quotes_of( '<p>For tiles, z. B. in baths. Not for wood.</p>' ) );
	}

	public function test_what_says_little_or_the_opposite_alone_is_not_quoted(): void {
		self::assertSame( [], self::quotes_of( '<h2>Our best mop</h2><p>Not suitable for:</p><ul><li>Stone.</li><li>Wood.</li></ul>' ) );
		self::assertSame( [], self::quotes_of( '<p>' . str_repeat( 'Soaks up water ', 40 ) . '.</p>' ) );
		self::assertSame( [], self::quotes_of( '<p>Our best mop</p>' ) );
		self::assertSame( [], self::quotes_of( '<p>Harmless for everyone.</p><p>Now for 5 euros.</p>' ) );
	}

	/** @dataProvider pages */
	public function test_a_paragraph_keeps_what_changes_its_meaning( string $html, array $expected ): void {
		Functions\when( 'wp_strip_all_tags' )->alias( static fn ( string $text ): string => strip_tags( $text ) );

		self::assertSame( $expected, ShopProducts::paragraphs( $html ) );
	}

	/** @return array<string, array{string, list<string>}> */
	public static function pages(): array {
		return [
			'a line break'           => [ '<p>Cleans every floor.<br>Not for wood.</p>', [ "Cleans every floor.\nNot for wood." ] ],
			'a raw newline'          => [ "<p>Cleans every floor.\nNot for wood.</p>", [ 'Cleans every floor. Not for wood.' ] ],
			'a heading'              => [ '<h2>No returns for</h2><p>Opened goods.</p><p>Gifts.</p><h3>Returns</h3><p>All else.</p>', [ "No returns for\nOpened goods.", "No returns for\nGifts.", "Returns\nAll else." ] ],
			'a line that leads in'   => [ '<p>You cannot return:</p><p>Opened goods.</p><p>Done.</p>', [ "You cannot return:\nOpened goods.", 'Done.' ] ],
			'a list'                 => [ '<p>You cannot return</p><ul><li>Soap</li><li>Gifts</li></ul>', [ "You cannot return\n• Soap\n• Gifts" ] ],
			'a heading over a list'  => [ '<h2>No returns for</h2><ul><li>Soap</li><li>Gifts</li></ul>', [ "No returns for\n• Soap\n• Gifts" ] ],
			'nothing but a heading'  => [ '<h2>Returns</h2>', [] ],
		];
	}
}
