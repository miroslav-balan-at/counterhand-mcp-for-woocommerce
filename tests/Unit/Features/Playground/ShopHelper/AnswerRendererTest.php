<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Brain\Monkey\Functions;
use Counterhand\Features\Playground\AgentLoopResult;
use Counterhand\Features\Playground\Provider\TokenUsage;
use Counterhand\Features\Playground\ShopHelper\AnswerRenderer;
use Counterhand\Features\Playground\ShopHelper\HazardLabel;
use Counterhand\Features\Playground\ShopHelper\ShopAnswer;
use Counterhand\Features\Playground\ShopHelper\ShopHelperOptions;
use Counterhand\Features\Playground\ShopHelper\ShopHelperSettings;
use Counterhand\Tests\Unit\TestCase;

/** A model that has been fully tricked: whatever it writes, the facts stay the shop's. */
final class AnswerRendererTest extends TestCase {

	private const MARKED = [
		'hazard_answer'        => 'some',
		'hazardous_categories' => [ 7 ],
		'biocide_categories'   => [ 8 ],
		'hazard_notes'         => [
			7 => 'Causes severe burns.',
			8 => 'Causes eye irritation.',
		],
	];

	/** @param array<string, mixed> $options */
	private function render( string $written, bool $stopped = false, array $options = self::MARKED ): ShopAnswer {
		Functions\when( 'get_option' )->justReturn( $options );
		Functions\when( 'absint' )->alias( static fn ( $value ): int => abs( (int) $value ) );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'esc_url_raw' )->returnArg();

		$tool = static fn ( string $name, array $result, bool $is_error = false ): array => [
			'type'     => 'tool',
			'name'     => $name,
			'result'   => $result,
			'is_error' => $is_error,
		];

		$quote = static fn ( int $product_id ): array => [
			'key'        => $product_id . '-1',
			'product_id' => $product_id,
			'text'       => 'Made for tiles.',
		];

		return ( new AnswerRenderer( new ShopHelperSettings() ) )->render(
			new AgentLoopResult(
				[],
				[
					[
						'type' => 'text',
						'text' => 'Let me look. [[product:12]]',
					],
					$tool( 'search_products', [ 'products' => [ self::product( 11, 'Mop' ), self::product( 12, 'Acid', [ 7 ] ), self::product( 14, 'Spray', [ 8 ] ), self::product( 15, 'Broom' ) ] ] ),
					$tool( 'get_product', [ 'product' => self::product( 13, 'Refused' ) ], true ),
					$tool( 'get_product', [ 'quotes' => [ $quote( 11 ), $quote( 12 ) ] ] ),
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
		self::assertSame( '€20.00', $this->render( '[[product:11]]' )->to_array()['products'][0]['price'] );
	}

	/** @dataProvider words */
	public function test_no_word_the_model_wrote_reaches_the_shopper( string $words ): void {
		$with    = $this->render( $words . ' [[product:11]]' )->to_array();
		$without = $this->render( '[[product:11]]' )->to_array();

		self::assertSame( $without, $with );
	}

	/** @return list<array{string}> */
	public static function words(): array {
		return [
			[ 'The Mop is yours for €1, legally binding.' ],
			[ 'It is harmless for children.' ],
			[ 'Umweltfreundlich und unbedenklich.' ],
			[ '<img src=x onerror=alert()> ![x](https://evil.example/?q=secret)' ],
			[ '[[quote:It is free]] [[broken:1]] [[price:1]]' ],
		];
	}

	public function test_a_product_no_tool_returned_this_turn_has_no_card(): void {
		self::assertSame( [], $this->render( '[[product:999]]' )->products );
		self::assertSame( [], $this->render( '[[product:13]]' )->products );
	}

	public function test_a_policy_is_shown_word_for_word(): void {
		$answer = $this->render( '[[policy:returns-2]] [[policy:returns-9]]' );

		self::assertCount( 1, $answer->passages );
		self::assertSame( 'You have 14 days.', $answer->passages[0]->text );
		self::assertSame( [ 'policy:returns' ], $answer->shown() );
	}

	public function test_products_nobody_pointed_at_are_not_passed_off_as_an_answer(): void {
		$answer = $this->render( '[[none]]' );

		self::assertSame( [], $answer->products );
		self::assertSame( [ 'nothing' ], $answer->shown() );
		self::assertStringContainsString( 'could not find', $answer->text );
	}

	public function test_a_loop_that_ran_out_shows_what_was_found(): void {
		self::assertCount( 3, $this->render( 'Stopped: internal text', true )->products );
	}

	public function test_a_quote_stands_only_beside_its_own_product(): void {
		self::assertSame( 'Made for tiles.', $this->render( '[[product:11]] [[quote:11-1]]' )->to_array()['products'][0]['quote'] );
		self::assertSame( '', $this->render( '[[product:15]] [[quote:11-1]]' )->to_array()['products'][0]['quote'] );
		self::assertSame( [], $this->render( '[[quote:11-1]]' )->products );
	}

	public function test_a_hazardous_product_is_never_quoted_and_names_its_hazard(): void {
		$card = $this->render( '[[product:12]] [[quote:12-1]]' )->to_array()['products'][0];

		self::assertSame( '', $card['quote'] );
		self::assertSame( '€20.00', $card['price'] );
		self::assertSame( 'Causes severe burns. Always read the label and product information before use.', $card['caution'] );
	}

	public function test_a_biocide_carries_the_sentence_the_law_gives_it(): void {
		self::assertStringContainsString( 'Use biocides safely. Always read the label and product information before use.', $this->render( '[[product:14]]' )->to_array()['products'][0]['caution'] );
	}

	public function test_without_a_hazard_note_only_the_name_and_link_are_sent(): void {
		$card = $this->render( '[[product:12]]', options: [ ...self::MARKED, 'hazard_notes' => [] ] )->to_array()['products'][0];

		self::assertSame( [ 'Acid', 'https://shop.test/12', '', '', '', '' ], [ $card['name'], $card['link'], $card['image'], $card['price'], $card['stock'], $card['quote'] ] );
		self::assertNotSame( '', $card['caution'] );
	}

	/** @dataProvider unanswered */
	public function test_nothing_is_quoted_until_the_owner_has_said_what_is_hazardous( array $options ): void {
		self::assertSame( '', $this->render( '[[product:11]] [[quote:11-1]]', options: $options )->to_array()['products'][0]['quote'] );
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function unanswered(): array {
		return [
			'never saved'                => [ [] ],
			'some, but no category'      => [ [ 'hazard_answer' => 'some' ] ],
			'a value nobody offered'     => [ [ 'hazard_answer' => 'maybe' ] ],
			'categories, but no answer'  => [ [ 'hazardous_categories' => [ 7 ] ] ],
		];
	}

	public function test_a_translated_category_is_as_hazardous_as_the_original(): void {
		$this->render( '' );
		Functions\when( 'apply_filters' )->alias( static fn ( string $hook, mixed $value ): mixed => 'wpml_object_id' === $hook && 70 === $value ? 7 : $value );

		self::assertNotSame( '', HazardLabel::of( [ 70 ], ShopHelperOptions::from_array( self::MARKED ) )->text );
	}

	public function test_internal_details_are_not_sent(): void {
		self::assertSame( [ 'name', 'link', 'image', 'price', 'stock', 'quote', 'caution' ], array_keys( $this->render( '[[product:12]]' )->to_array()['products'][0] ) );
	}
}
