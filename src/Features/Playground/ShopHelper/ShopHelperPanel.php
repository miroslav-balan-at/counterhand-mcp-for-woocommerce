<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** The chat itself, the same for staff and shoppers, so what an owner tries is what a shopper gets. */
final readonly class ShopHelperPanel {

	public function __construct( private ShopHelperSettings $settings ) {}

	public function render_preview(): void {
		$this->render( ShopHelperEndpoint::preview_url(), '', wp_create_nonce( 'wp_rest' ) );
	}

	/** Nothing in it belongs to one visitor, because a page cache serves it to the next. */
	public function render_for_shoppers(): void {
		$this->render( ShopHelperEndpoint::ask_url(), ShopHelperEndpoint::wrong_url(), '' );
	}

	private function render( string $url, string $wrong_url, string $nonce ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the view reads them.
		$contact_url = $this->settings->options()->contact_url;
		$privacy_url = get_privacy_policy_url();
		$locale      = determine_locale();
		$words       = [
			'contact'        => __( 'Contact the shop', 'counterhand-mcp-for-woocommerce' ),
			'costAtCheckout' => __( 'Cost shown at the checkout', 'counterhand-mcp-for-woocommerce' ),
			'priceNote'      => __( 'Shipping may be added. The product page is what counts.', 'counterhand-mcp-for-woocommerce' ),
			'quoteFrom'      => __( 'From the product page:', 'counterhand-mcp-for-woocommerce' ),
			'wrong'          => __( 'This answer is wrong', 'counterhand-mcp-for-woocommerce' ),
			'wrongSent'      => __( 'Thank you. The shop sees what the answer showed, not what you wrote.', 'counterhand-mcp-for-woocommerce' ),
			'waiting'        => __( 'Looking it up…', 'counterhand-mcp-for-woocommerce' ),
			'failed'         => __( 'The request failed.', 'counterhand-mcp-for-woocommerce' ),
		];

		require __DIR__ . '/views/panel.php';
	}
}
