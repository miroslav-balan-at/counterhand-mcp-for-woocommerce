<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Tools;

use Counterhand\Features\Playground\ShopHelper\PolicyPassage;
use Counterhand\Features\Tokens\Domain\ApiScope;
use Counterhand\Shared\Exception\ToolCallException;
use Counterhand\Shared\Tool\ToolGroup;

defined( 'ABSPATH' ) || exit;

final readonly class ShopPoliciesTool extends ShopperTool {

	private const MAX_LENGTH = 8000;

	public function name(): string {
		return 'get_shop_policies';
	}

	public function description(): string {
		return 'The shop\'s own words on returns, terms or privacy, in numbered passages. Answer by showing the passage with [[policy:KEY]]. Never restate a period, a cost or a condition in your own words.';
	}

	public function reads(): string {
		return __( 'The published pages for returns, terms and privacy', 'counterhand-mcp-for-woocommerce' );
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'page' => [
					'type'        => 'string',
					'enum'        => [ 'returns', 'terms', 'privacy' ],
					'description' => 'Which page.',
				],
			],
			'required'             => [ 'page' ],
			'additionalProperties' => false,
		];
	}

	public function required_scope(): ApiScope {
		return ApiScope::ContentRead;
	}

	public function group(): ToolGroup {
		return ToolGroup::Content;
	}

	public function execute( array $arguments ): array {
		$key  = (string) $arguments['page'];
		$page = self::published( $key );

		if ( null === $page ) {
			throw new ToolCallException( 'The shop has not published this page. Send the shopper to the shop\'s contact link.' );
		}

		$passages = [];
		$length   = 0;

		foreach ( self::paragraphs( $page->post_content ) as $number => $text ) {
			$length += mb_strlen( $text );
			if ( $length > self::MAX_LENGTH ) {
				break;
			}

			$passages[] = ( new PolicyPassage( $key . '-' . ( $number + 1 ), ShopProducts::plain( $page->post_title ), $text, (string) get_permalink( $page ) ) )->to_array();
		}

		return [
			'passages'  => $passages,
			'shortened' => $length > self::MAX_LENGTH,
		];
	}

	/** The page only if anyone could open it in the shop. */
	public static function published( string $key ): ?\WP_Post {
		$id = match ( $key ) {
			'returns' => (int) wc_get_page_id( 'refund_returns' ),
			'terms'   => (int) wc_get_page_id( 'terms' ),
			'privacy' => (int) get_option( 'wp_page_for_privacy_policy' ),
			default   => 0,
		};

		$page = $id > 0 ? get_post( $id ) : null;

		return $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? $page : null;
	}

	/** @return list<string> */
	private static function paragraphs( string $content ): array {
		// Rendered, because a block can be hidden on the page. Shortcodes are dropped: what one prints is another plugin's.
		$html   = strip_shortcodes( do_blocks( $content ) );
		$marked = (string) preg_replace( [ '#<(?:li|tr)\b[^>]*>#i', '#</t[dh]>\s*<t[dh]\b[^>]*>#i', '#</(?:p|li|h[1-6]|tr|blockquote|div)>|<br\s*/?>#i' ], [ "\n• ", ' | ', "\n" ], $html );

		$paragraphs = [];

		foreach ( array_map( 'trim', explode( "\n", ShopProducts::plain( $marked ) ) ) as $line ) {
			if ( '' === trim( $line, '• ' ) ) {
				continue;
			}

			// A list item alone can say the opposite of its list: "Opened cosmetics" without "You cannot return:".
			if ( str_starts_with( $line, '•' ) && [] !== $paragraphs ) {
				$paragraphs[] = array_pop( $paragraphs ) . "\n" . $line;
				continue;
			}

			$paragraphs[] = $line;
		}

		return $paragraphs;
	}
}
