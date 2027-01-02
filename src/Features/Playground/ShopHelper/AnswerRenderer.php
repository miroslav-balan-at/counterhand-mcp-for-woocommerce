<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\AgentLoopResult;

defined( 'ABSPATH' ) || exit;

/**
 * Turns what the model wrote into what a shopper may see. The model only points at a
 * fact; the fact comes from this turn's tool results, so a tricked model can choose
 * badly but cannot invent a price, a policy or a link.
 */
final readonly class AnswerRenderer {

	private const MARKER = '/\[\[\s*(product|policy|shipping)\s*:\s*([a-z0-9-]+)\s*\]\]/i';

	private const MAX_CARDS    = 6;
	private const MAX_LENGTH   = 1500;
	private const MAX_FALLBACK = 3;

	public function __construct( private ShopHelperSettings $settings ) {}

	public function render( AgentLoopResult $result ): ShopAnswer {
		[ $products, $passages, $shipping ] = self::facts( $result->transcript );

		$written = $result->stopped ? '' : self::last_text( $result->transcript );

		preg_match_all( self::MARKER, $written, $markers, PREG_SET_ORDER );

		$shown_products = [];
		$shown_passages = [];
		$shown_shipping = [];

		foreach ( $markers as [ , $kind, $key ] ) {
			$key = strtolower( $key );

			match ( strtolower( $kind ) ) {
				'product'  => isset( $products[ $key ] ) ? $shown_products[ $key ] = $products[ $key ] : null,
				'policy'   => isset( $passages[ $key ] ) ? $shown_passages[ $key ] = $passages[ $key ] : null,
				'shipping' => isset( $shipping[ $key ] ) ? $shown_shipping[ $key ] = $shipping[ $key ] : null,
				default    => null,
			};
		}

		$text     = self::plain( $written );
		$replaced = '' !== $text && ClaimCheck::finds_one( $text, array_map( static fn ( ProductFact $product ): string => $product->name, array_values( $shown_products ) ) );
		$is_empty = [] === $shown_products && [] === $shown_passages && [] === $shown_shipping;

		// What was found still helps when the model's words about it cannot be shown.
		if ( $is_empty && ( $replaced || '' === $text ) ) {
			$shown_products = array_slice( $products, 0, self::MAX_FALLBACK, true );
			$is_empty       = [] === $shown_products;
		}

		if ( $replaced || '' === $text ) {
			$text = $is_empty
				? __( 'I could not find this in the shop\'s pages. Please use the contact link.', 'counterhand-mcp-for-woocommerce' )
				: __( 'This is what the shop itself says:', 'counterhand-mcp-for-woocommerce' );
		}

		$cards = array_slice( array_values( $shown_products ), 0, self::MAX_CARDS );

		return new ShopAnswer(
			AnswerKind::Answered,
			$text,
			$cards,
			array_slice( array_values( $shown_passages ), 0, self::MAX_CARDS ),
			array_slice( array_values( $shown_shipping ), 0, self::MAX_CARDS ),
			$this->caution( $cards ),
			was_replaced: $replaced,
		);
	}

	/**
	 * @param  list<array<string, mixed>> $transcript
	 * @return array{array<int|string, ProductFact>, array<string, PolicyPassage>, array<string, ShippingFact>}
	 */
	private static function facts( array $transcript ): array {
		$products = [];
		$passages = [];
		$shipping = [];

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

			foreach ( 'get_shipping_options' === $entry['name'] ? (array) ( $result['options'] ?? [] ) : [] as $data ) {
				$fact = ShippingFact::from_array( $data );
				if ( null !== $fact ) {
					$shipping[ $fact->key ] = $fact;
				}
			}
		}

		return [ $products, $passages, $shipping ];
	}

	/** @param list<array<string, mixed>> $transcript */
	private static function last_text( array $transcript ): string {
		$last = end( $transcript );

		return is_array( $last ) && 'text' === ( $last['type'] ?? '' ) ? (string) $last['text'] : '';
	}

	private static function plain( string $written ): string {
		$text = wp_strip_all_tags( (string) preg_replace( self::MARKER, '', $written ) );
		// A marker the model misspelled, and the emphasis marks of Markdown.
		$text = (string) preg_replace( [ '/\[\[.*?\]\]/su', '/[*_`#]+/u', '/[ \t]+/u', '/\s*\n\s*/u' ], [ '', '', ' ', "\n" ], $text );

		return trim( mb_substr( $text, 0, self::MAX_LENGTH ) );
	}

	/** @param list<ProductFact> $products */
	private function caution( array $products ): string {
		$hazardous = $this->settings->hazardous_categories();

		foreach ( $products as $product ) {
			if ( [] !== array_intersect( $product->category_ids, $hazardous ) ) {
				return __( 'Read the label and the safety data sheet before use.', 'counterhand-mcp-for-woocommerce' );
			}
		}

		return '';
	}
}
