<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\McpServer\OriginPolicy;
use Counterhand\Shared\CanonicalUri;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes even for the preview in wp-admin: WooCommerce serves its public product
 * API to REST requests and the storefront, and not to admin-ajax.
 */
final readonly class ShopHelperEndpoint {

	private const PREVIEW_ROUTE = 'shop-helper/preview';
	private const ASK_ROUTE     = 'shop-helper/ask';
	private const WRONG_ROUTE   = 'shop-helper/wrong';

	public function __construct(
		private ShopHelper $helper,
		private ShopHelperSettings $settings,
	) {}

	public static function preview_url(): string {
		return rest_url( CanonicalUri::REST_NAMESPACE . '/' . self::PREVIEW_ROUTE );
	}

	public static function ask_url(): string {
		return rest_url( CanonicalUri::REST_NAMESPACE . '/' . self::ASK_ROUTE );
	}

	public static function wrong_url(): string {
		return rest_url( CanonicalUri::REST_NAMESPACE . '/' . self::WRONG_ROUTE );
	}

	public function register_routes(): void {
		$conversation = [
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_key',
		];
		$question     = [
			'message'         => [
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_textarea_field',
			],
			'conversation_id' => $conversation,
			'locale'          => [
				'type'    => 'string',
				'default' => '',
			],
		];

		$this->register_route( self::PREVIEW_ROUTE, 'handle_preview', static fn (): bool => current_user_can( 'manage_woocommerce' ), $question );
		$this->register_route( self::ASK_ROUTE, 'handle_question', [ self::class, 'comes_from_the_shop' ], $question );
		$this->register_route( self::WRONG_ROUTE, 'handle_wrong', [ self::class, 'comes_from_the_shop' ], [ 'conversation_id' => $conversation ] );
	}

	/**
	 * Keeps other websites from using the owner's model through their visitors' browsers.
	 * A script can send any Origin: what stops one is the day's limit.
	 *
	 * No nonce, because a cached page would carry an old one.
	 */
	public static function comes_from_the_shop( \WP_REST_Request $request ): bool {
		return OriginPolicy::is_the_shop( (string) $request->get_header( 'origin' ) );
	}

	public function handle_preview( \WP_REST_Request $request ): \WP_REST_Response {
		self::load_customer();

		return self::response( $this->helper->answer( (string) $request['message'], (string) $request['conversation_id'], 'staff:' . get_current_user_id() )->to_array() );
	}

	public function handle_question( \WP_REST_Request $request ): \WP_REST_Response {
		// The reply is for the page the shopper reads, which may be in another language than the site's own.
		$is_switched = in_array( $request['locale'], [ 'en_US', ...get_available_languages() ], true ) && switch_to_locale( $request['locale'] );

		try {
			self::load_customer();

			return self::response( $this->helper->answer_shopper( (string) $request['message'], (string) $request['conversation_id'], $this->visitor() )->to_array() );
		} finally {
			if ( $is_switched ) {
				restore_previous_locale();
			}
		}
	}

	public function handle_wrong( \WP_REST_Request $request ): \WP_REST_Response {
		return self::response( [ 'counted' => $this->helper->report_wrong( (string) $request['conversation_id'] ) ] );
	}

	/** Asked before WordPress has worked out the route, so the address is what there is to compare. */
	public function serves_tools_here( mixed $serves ): bool {
		$path  = untrailingslashit( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against our own address, never output.
		$route = is_string( $_GET['rest_route'] ?? null ) ? untrailingslashit( $_GET['rest_route'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- compared against a fixed route.

		foreach ( [ self::PREVIEW_ROUTE, self::ASK_ROUTE ] as $ours ) {
			// Only the end of the address: a language plugin can put its own folder before it.
			if ( '/' . CanonicalUri::REST_NAMESPACE . '/' . $ours === $route || str_ends_with( $path, '/' . rest_get_url_prefix() . '/' . CanonicalUri::REST_NAMESPACE . '/' . $ours ) ) {
				return true;
			}
		}

		return true === $serves;
	}

	private function visitor(): string {
		return $this->settings->options()->visitor_address->of( $_SERVER );
	}

	/**
	 * Outside the storefront WooCommerce knows no customer, and would work out taxes for nowhere.
	 * Never wc_load_cart(): with no nonce nobody is logged in here, and WooCommerce answers a
	 * customer's session cookie without its customer by deleting the session, coupons included.
	 */
	private static function load_customer(): void {
		if ( null !== WC()->customer ) {
			return;
		}

		$place    = wc_get_customer_default_location();
		$customer = new \WC_Customer();
		$customer->set_billing_location( (string) ( $place['country'] ?? '' ), (string) ( $place['state'] ?? '' ) );
		$customer->set_shipping_location( (string) ( $place['country'] ?? '' ), (string) ( $place['state'] ?? '' ) );

		WC()->customer = $customer;
	}

	/** @param array<string, mixed> $arguments */
	private function register_route( string $route, string $handler, callable $permission, array $arguments ): void {
		register_rest_route(
			CanonicalUri::REST_NAMESPACE,
			'/' . $route,
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, $handler ],
					'permission_callback' => $permission,
					'args'                => $arguments,
				],
			]
		);
	}

	/** @param array<string, mixed> $data */
	private static function response( array $data ): \WP_REST_Response {
		return new \WP_REST_Response( $data, 200, [ 'Cache-Control' => 'no-store' ] );
	}
}
