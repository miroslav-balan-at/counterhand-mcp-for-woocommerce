<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\AgentLoopResult;

defined( 'ABSPATH' ) || exit;

/**
 * Turns what the model pointed at into what a shopper sees. None of the model's own words
 * are shown: a shop answers for what its chatbot says. The facts come from this turn's
 * tool results, so a tricked model can choose badly and invent nothing.
 */
final readonly class AnswerRenderer {

	private const MARKER = '/\[\[\s*(product|policy|shipping|quote)\s*:\s*([a-z0-9-]+)\s*\]\]/i';

	private const MAX_CARDS    = 6;
	private const MAX_FALLBACK = 3;

	public function __construct( private ShopHelperSettings $settings ) {}

	public function render( AgentLoopResult $result ): ShopAnswer {
		[ $products, $passages, $shipping, $quotes ] = self::facts( $result->transcript );

		preg_match_all( self::MARKER, $result->stopped ? '' : self::last_text( $result->transcript ), $markers, PREG_SET_ORDER );

		$pointed_at = static fn ( string $kind ): array => array_map(
			static fn ( array $marker ): string => strtolower( $marker[2] ),
			array_filter( $markers, static fn ( array $marker ): bool => strtolower( $marker[1] ) === $kind )
		);

		$shown_products = self::chosen( $products, $pointed_at( 'product' ) );
		$shown_passages = self::chosen( $passages, $pointed_at( 'policy' ) );
		$shown_shipping = self::chosen( $shipping, $pointed_at( 'shipping' ) );
		$shown_quotes   = [];

		foreach ( self::chosen( $quotes, $pointed_at( 'quote' ) ) as $quote ) {
			$shown_quotes[ $quote->product_id ] = $quote->text;
		}

		// Only when the model was cut off. One that answered without a product found none that fits.
		if ( $result->stopped ) {
			$shown_products = array_slice( $products, 0, self::MAX_FALLBACK, true );
		}

		return new ShopAnswer(
			AnswerKind::Answered,
			match ( true ) {
				[] !== $shown_products => __( 'Found in the shop for your question. Check the product page to see whether it suits your use.', 'counterhand-mcp-for-woocommerce' ),
				[] !== $shown_passages || [] !== $shown_shipping => __( 'This is what the shop itself says:', 'counterhand-mcp-for-woocommerce' ),
				self::looked_something_up( $result->transcript ) => __( 'I could not find this in the shop\'s pages. Please try other words or use the contact link.', 'counterhand-mcp-for-woocommerce' ),
				default => __( 'I can look up this shop\'s products, shipping and shop rules. What are you looking for?', 'counterhand-mcp-for-woocommerce' ),
			},
			array_map( fn ( ProductFact $product ): ProductCard => $this->card( $product, $shown_quotes[ $product->id ] ?? '' ), array_slice( array_values( $shown_products ), 0, self::MAX_CARDS ) ),
			array_slice( array_values( $shown_passages ), 0, self::MAX_CARDS ),
			array_slice( array_values( $shown_shipping ), 0, self::MAX_CARDS ),
		);
	}

	/**
	 * @template Fact of object
	 * @param  array<int|string, Fact> $facts
	 * @param  array<string>           $keys  In the order the model named them.
	 * @return array<int|string, Fact>
	 */
	private static function chosen( array $facts, array $keys ): array {
		$chosen = [];

		foreach ( $keys as $key ) {
			if ( isset( $facts[ $key ] ) ) {
				$chosen[ $key ] = $facts[ $key ];
			}
		}

		return $chosen;
	}

	private function card( ProductFact $product, string $quote ): ProductCard {
		$options = $this->settings->options();
		$hazard  = HazardLabel::of( $product->category_ids, $options );

		// A hazardous product's description may praise it in words its advertising may not use.
		return new ProductCard( $product, $hazard, $options->knows_hazards() && ! $hazard->is_marked ? $quote : '' );
	}

	/**
	 * @param  list<array<string, mixed>> $transcript
	 * @return array{array<int|string, ProductFact>, array<string, PolicyPassage>, array<string, ShippingFact>, array<string, ProductQuote>}
	 */
	private static function facts( array $transcript ): array {
		$products = [];
		$passages = [];
		$shipping = [];
		$quotes   = [];

		foreach ( $transcript as $entry ) {
			if ( 'tool' !== ( $entry['type'] ?? '' ) || true === ( $entry['is_error'] ?? true ) || ! is_array( $entry['result'] ?? null ) ) {
				continue;
			}

			$result = $entry['result'];

			foreach ( [ ...(array) ( $result['products'] ?? [] ), $result['product'] ?? null ] as $data ) {
				$fact = ProductFact::from_array( $data );
				if ( null !== $fact ) {
					$products[ $fact->id ] = $fact;
				}
			}

			foreach ( (array) ( $result['passages'] ?? [] ) as $data ) {
				$fact = PolicyPassage::from_array( $data );
				if ( null !== $fact ) {
					$passages[ $fact->key ] = $fact;
				}
			}

			foreach ( (array) ( $result['quotes'] ?? [] ) as $data ) {
				$fact = ProductQuote::from_array( $data );
				if ( null !== $fact ) {
					$quotes[ $fact->key ] = $fact;
				}
			}

			foreach ( 'get_shipping_options' === $entry['name'] ? (array) ( $result['options'] ?? [] ) : [] as $data ) {
				$fact = ShippingFact::from_array( $data );
				if ( null !== $fact ) {
					$shipping[ $fact->key ] = $fact;
				}
			}
		}

		return [ $products, $passages, $shipping, $quotes ];
	}

	/** @param list<array<string, mixed>> $transcript */
	private static function last_text( array $transcript ): string {
		$last = end( $transcript );

		return is_array( $last ) && 'text' === ( $last['type'] ?? '' ) ? (string) $last['text'] : '';
	}

	/** @param list<array<string, mixed>> $transcript */
	private static function looked_something_up( array $transcript ): bool {
		return in_array( 'tool', array_column( $transcript, 'type' ), true );
	}
}
