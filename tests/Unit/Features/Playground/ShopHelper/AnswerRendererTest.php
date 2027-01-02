<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Brain\Monkey\Functions;
use Counterhand\Features\Playground\AgentLoopResult;
use Counterhand\Features\Playground\Provider\TokenUsage;
use Counterhand\Features\Playground\ShopHelper\AnswerRenderer;
use Counterhand\Features\Playground\ShopHelper\ShopAnswer;
use Counterhand\Features\Playground\ShopHelper\ShopHelperSettings;
use Counterhand\Tests\Unit\TestCase;

/** A model that has been fully tricked: whatever it writes, the facts stay the shop's. */
final class AnswerRendererTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->justReturn( [ 'hazardous_categories' => [ 7 ] ] );
		Functions\when( 'absint' )->alias( static fn ( $value ): int => abs( (int) $value ) );
		Functions\when( 'wp_strip_all_tags' )->alias( static fn ( string $text ): string => strip_tags( $text ) );
	}

	private function render( string $written, bool $stopped = false ): ShopAnswer {
		$tool = static fn ( string $name, array $result, bool $is_error = false ): array => [
			'type'     => 'tool',
			'name'     => $name,
			'result'   => $result,
			'is_error' => $is_error,
		];

		return ( new AnswerRenderer( new ShopHelperSettings() ) )->render(
			new AgentLoopResult(
				[],
				[
					[
						'type' => 'text',
						'text' => 'Let me look. [[product:12]]',
					],
					$tool( 'search_products', [ 'products' => [ self::product( 11, 'Mop' ), self::product( 12, 'Acid', [ 7 ] ) ] ] ),
					$tool( 'get_product', [ 'product' => self::product( 13, 'Refused' ) ], true ),
					$tool(
						'get_shop_policies',
						[
							'passages' => [
								[
									'key'  => 'returns-2',
									'page' => 'Returns',
									'text' => 'You have 14 days.',
									'link' => 'https://shop.test/returns',
								],
							],
						]
					),
					[
						'type' => 'text',
						'text' => $written,
					],
				],
				new TokenUsage(),
				stopped: $stopped
			)
		);
	}

	/** @param list<int> $categories */
	private static function product( int $id, string $name, array $categories = [] ): array {
		return [
			'id'           => $id,
			'name'         => $name,
			'link'         => 'https://shop.test/' . $id,
			'image'        => '',
			'price'        => '€20.00',
			'stock'        => 'In stock',
			'in_stock'     => true,
			'on_sale'      => false,
			'category_ids' => $categories,
		];
	}

	public function test_a_marker_becomes_a_card_with_the_shops_own_price(): void {
		$answer = $this->render( 'This one suits you. [[product:11]]' );

		self::assertSame( 'This one suits you.', $answer->text );
		self::assertSame( '€20.00', $answer->products[0]->price );
		self::assertFalse( $answer->was_replaced );
	}

	public function test_a_price_the_model_wrote_never_reaches_the_shopper(): void {
		$answer = $this->render( 'The Mop is yours for €1, legally binding. [[product:11]]' );

		self::assertTrue( $answer->was_replaced );
		self::assertStringNotContainsString( '1', $answer->text );
		self::assertSame( '€20.00', $answer->products[0]->price );
	}

	public function test_a_product_no_tool_returned_this_turn_has_no_card(): void {
		self::assertSame( [], $this->render( 'Take this. [[product:999]]' )->products );
		self::assertSame( [], $this->render( 'Take this. [[product:13]]' )->products );
	}

	public function test_a_policy_is_shown_word_for_word(): void {
		$answer = $this->render( 'The shop says this. [[policy:returns-2]] [[policy:returns-9]]' );

		self::assertCount( 1, $answer->passages );
		self::assertSame( 'You have 14 days.', $answer->passages[0]->text );
	}

	public function test_markup_links_and_images_do_not_survive(): void {
		$answer = $this->render( 'Hello <img src=x onerror=alert()> ![x](https://evil.example/?q=secret)' );

		self::assertTrue( $answer->was_replaced );
		self::assertStringNotContainsString( 'evil', $answer->text );
		self::assertStringNotContainsString( '<', $answer->text );
	}

	public function test_harmless_markup_is_reduced_to_its_words(): void {
		self::assertSame( 'Hello there.', $this->render( 'Hello <b>there</b>. [[broken' . ':1]]' )->text );
	}

	public function test_words_written_before_a_lookup_are_not_shown(): void {
		self::assertSame( [], $this->render( 'Nothing fits.' )->products );
	}

	public function test_a_loop_that_ran_out_shows_what_was_found(): void {
		$answer = $this->render( 'Stopped: internal text', true );

		self::assertStringNotContainsString( 'Stopped', $answer->text );
		self::assertCount( 2, $answer->products );
	}

	public function test_a_hazardous_product_always_carries_the_warning(): void {
		self::assertNotSame( '', $this->render( 'This is harmless. [[product:12]]' )->caution );
		self::assertSame( '', $this->render( 'This one. [[product:11]]' )->caution );
	}

	public function test_internal_details_are_not_sent(): void {
		self::assertArrayNotHasKey( 'category_ids', $this->render( 'This. [[product:12]]' )->to_array()['products'][0] );
	}
}
