<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Tools;

use Counterhand\Features\Playground\ShopHelper\ProductFact;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestGatewayInterface;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestMethod;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestRoute;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce's public product API, the one its own storefront uses. It serves only
 * published products, and hidden ones too unless told otherwise.
 */
final readonly class ShopProducts {

	private const STORE_API = 'wc/store/v1';

	private const FIELDS = 'id,name,parent,type,permalink,on_sale,prices,images,categories,is_in_stock,stock_availability,is_password_protected';

	public function __construct( private RestGatewayInterface $gateway ) {}

	/**
	 * @param  array<string, mixed> $filters
	 * @return list<ProductFact>
	 */
	public function matching( array $filters, int $limit ): array {
		$found = $this->gateway->dispatch(
			RestRoute::of( self::STORE_API, '/products' ),
			RestMethod::Get,
			[
				...$filters,
				'catalog_visibility' => 'search',
				// Zero would mean every product.
				'per_page'           => max( 1, $limit ),
				'_fields'            => self::FIELDS,
			]
		);

		return array_values( array_map( [ self::class, 'fact' ], array_filter( $found->items(), [ self::class, 'is_open' ] ) ) );
	}

	/** @return array<string, mixed>|null The product as the API answers, or null when a shopper may not see it. */
	public function visible( int $id ): ?array {
		$product = wc_get_product( $id );

		// The by-id route answers for a hidden product, as the page itself does for whoever knows its address.
		if ( ! $product instanceof \WC_Product || ! in_array( $product->get_catalog_visibility(), [ 'visible', 'search' ], true ) ) {
			return null;
		}

		$data = $this->gateway->dispatch(
			RestRoute::of( self::STORE_API, '/products/{id}' ),
			RestMethod::Get,
			[
				'id'      => $id,
				'_fields' => self::FIELDS . ',short_description,description,attributes',
			]
		)->item();

		return 'variation' !== ( $data['type'] ?? '' ) && self::is_open( $data ) ? $data : null;
	}

	/** @return list<array<string, string>> */
	public function variations_of( int $id, int $limit ): array {
		$found = $this->gateway->dispatch(
			RestRoute::of( self::STORE_API, '/products' ),
			RestMethod::Get,
			[
				'type'     => 'variation',
				'parent'   => [ $id ],
				'per_page' => $limit,
				'_fields'  => 'id,variation,prices,stock_availability,is_in_stock',
			]
		);

		return array_map(
			static fn ( array $variation ): array => [
				'options' => self::plain( (string) ( $variation['variation'] ?? '' ) ),
				'price'   => self::price( $variation ),
				'stock'   => self::stock( $variation ),
			],
			$found->items()
		);
	}

	/** @param array<string, mixed> $product */
	public static function fact( array $product ): ProductFact {
		$image = ( (array) ( $product['images'] ?? [] ) )[0] ?? [];

		return new ProductFact(
			(int) ( $product['id'] ?? 0 ),
			self::plain( (string) ( $product['name'] ?? '' ) ),
			(string) ( $product['permalink'] ?? '' ),
			(string) ( ( (array) $image )['thumbnail'] ?? '' ),
			self::price( $product ),
			self::stock( $product ),
			(bool) ( $product['is_in_stock'] ?? false ),
			(bool) ( $product['on_sale'] ?? false ),
			self::categories( $product ),
		);
	}

	public static function plain( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * What can be quoted alone without saying the opposite: a list keeps the line that leads
	 * into it, a paragraph keeps its heading ("No returns for") and its line breaks.
	 *
	 * @return list<string>
	 */
	public static function paragraphs( string $html ): array {
		// Two control characters stand for a heading and a line break, which the tags' removal would lose.
		$marked = (string) preg_replace(
			[ '/\s+/u', '#<br\s*/?>#i', '#<h[1-6]\b[^>]*>#i', '#<(?:li|tr)\b[^>]*>#i', '#</t[dh]>\s*<t[dh]\b[^>]*>#i', '#</(?:p|li|h[1-6]|tr|blockquote|div)>#i' ],
			[ ' ', "\x03", "\n\x02", "\n• ", ' | ', "\n" ],
			$html
		);

		$paragraphs = [];
		$heading    = '';

		foreach ( array_map( 'trim', explode( "\n", self::plain( $marked ) ) ) as $line ) {
			$line = trim( (string) preg_replace( '/\s*\x03\s*/', "\n", $line ) );

			if ( '' === trim( $line, "• \x02" ) ) {
				continue;
			}

			if ( str_starts_with( $line, "\x02" ) ) {
				$heading = trim( $line, "\x02 " ) . "\n";
				continue;
			}

			$before = end( $paragraphs );

			if ( false !== $before && ( str_starts_with( $line, '•' ) || str_ends_with( $before, ':' ) ) ) {
				$paragraphs[] = array_pop( $paragraphs ) . "\n" . $line;
				continue;
			}

			$paragraphs[] = $heading . $line;
		}

		return $paragraphs;
	}

	/** @param array<string, mixed> $product */
	private static function is_open( array $product ): bool {
		return [] !== $product && true !== ( $product['is_password_protected'] ?? false );
	}

	/** @param array<string, mixed> $product */
	private static function price( array $product ): string {
		$prices = (array) ( $product['prices'] ?? [] );
		$range  = (array) ( $prices['price_range'] ?? [] );

		if ( '' === (string) ( $prices['price'] ?? '' ) ) {
			return '';
		}

		$price = isset( $range['min_amount'], $range['max_amount'] )
			? self::money( $range['min_amount'], $prices ) . ' – ' . self::money( $range['max_amount'], $prices )
			: self::money( $prices['price'], $prices );

		$stored = wc_get_product( (int) ( $product['id'] ?? 0 ) );
		$suffix = $stored instanceof \WC_Product ? self::plain( $stored->get_price_suffix() ) : '';

		return trim( $price . ' ' . $suffix );
	}

	/**
	 * @param mixed                $amount In the currency's smallest unit.
	 * @param array<string, mixed> $prices
	 */
	private static function money( mixed $amount, array $prices ): string {
		return self::plain( wc_price( (float) $amount / ( 10 ** (int) ( $prices['currency_minor_unit'] ?? 2 ) ) ) );
	}

	/** @param array<string, mixed> $product */
	private static function stock( array $product ): string {
		$text = self::plain( (string) ( ( (array) ( $product['stock_availability'] ?? [] ) )['text'] ?? '' ) );

		// WooCommerce says nothing when stock is not counted.
		return match ( true ) {
			'' !== $text                              => $text,
			(bool) ( $product['is_in_stock'] ?? false ) => __( 'In stock', 'counterhand-mcp-for-woocommerce' ),
			default                                   => __( 'Out of stock', 'counterhand-mcp-for-woocommerce' ),
		};
	}

	/**
	 * @param  array<string, mixed> $product
	 * @return list<int>
	 */
	private static function categories( array $product ): array {
		$own = array_map( static fn ( mixed $term ): int => (int) ( ( (array) $term )['id'] ?? 0 ), (array) ( $product['categories'] ?? [] ) );
		$all = $own;

		foreach ( $own as $id ) {
			$all = [ ...$all, ...get_ancestors( $id, 'product_cat', 'taxonomy' ) ];
		}

		return array_values( array_unique( array_map( 'intval', $all ) ) );
	}
}
