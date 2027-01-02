<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** The button and panel on the shop's pages. Prints nothing until an owner opens it to shoppers. */
final readonly class ShopHelperStorefront {

	public function __construct(
		private ShopHelperSettings $settings,
		private ShopHelperPanel $panel,
	) {}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'wp_footer', [ $this, 'render' ] );
	}

	public function enqueue(): void {
		if ( ! $this->is_shown() ) {
			return;
		}

		foreach ( [
			'counterhand-tokens'      => 'shared/tokens.css',
			'counterhand-shop-helper' => 'shop-helper/shop-helper.css',
		] as $handle => $file ) {
			wp_enqueue_style( $handle, plugins_url( 'assets/' . $file, COUNTERHAND_PLUGIN_FILE ), [], (string) filemtime( COUNTERHAND_PLUGIN_DIR . '/assets/' . $file ) );
		}

		wp_enqueue_script(
			'counterhand-shop-helper',
			plugins_url( 'assets/shop-helper/shop-helper.js', COUNTERHAND_PLUGIN_FILE ),
			[],
			(string) filemtime( COUNTERHAND_PLUGIN_DIR . '/assets/shop-helper/shop-helper.js' ),
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
	}

	public function render(): void {
		if ( ! $this->is_shown() ) {
			return;
		}

		$panel = $this->panel;

		require __DIR__ . '/views/storefront.php';
	}

	/** Not where someone is paying. */
	private function is_shown(): bool {
		return $this->settings->options()->is_open_to_shoppers() && ! is_checkout();
	}
}
