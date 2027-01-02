<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Shared\CanonicalUri;

defined( 'ABSPATH' ) || exit;

/**
 * A REST route even for the preview in wp-admin: WooCommerce serves its public product
 * API to REST requests and the storefront, and not to admin-ajax.
 */
final readonly class ShopHelperEndpoint {

	private const PREVIEW_ROUTE = 'shop-helper/preview';

	public function __construct( private ShopHelper $helper ) {}

	public static function preview_url(): string {
		return rest_url( CanonicalUri::REST_NAMESPACE . '/' . self::PREVIEW_ROUTE );
	}

	public function register_routes(): void {
		register_rest_route(
			CanonicalUri::REST_NAMESPACE,
			'/' . self::PREVIEW_ROUTE,
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handle_preview' ],
					'permission_callback' => static fn (): bool => current_user_can( 'manage_woocommerce' ),
					'args'                => [
						'message'         => [
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_textarea_field',
						],
						'conversation_id' => [
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_key',
						],
					],
				],
			]
		);
	}

	public function handle_preview( \WP_REST_Request $request ): \WP_REST_Response {
		// Outside the storefront WooCommerce knows no customer, and would work out taxes for nowhere.
		if ( null === WC()->customer ) {
			wc_load_cart();
		}

		$answer = $this->helper->answer( (string) $request['message'], (string) $request['conversation_id'], 'staff:' . get_current_user_id() );

		return new \WP_REST_Response( $answer->to_array(), 200, [ 'Cache-Control' => 'no-store' ] );
	}

	/** Asked before WordPress has worked out the route, so the address is what there is to compare. */
	public function serves_tools_here( mixed $serves ): bool {
		$path  = untrailingslashit( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against our own address, never output.
		$route = is_string( $_GET['rest_route'] ?? null ) ? untrailingslashit( $_GET['rest_route'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- compared against a fixed route.

		return true === $serves
			|| '/' . CanonicalUri::REST_NAMESPACE . '/' . self::PREVIEW_ROUTE === $route
			|| untrailingslashit( (string) wp_parse_url( home_url( '/' . rest_get_url_prefix() . '/' . CanonicalUri::REST_NAMESPACE . '/' . self::PREVIEW_ROUTE ), PHP_URL_PATH ) ) === $path;
	}
}
