<?php
/**
 * The shop helper on the storefront. Hidden until its script runs, because without one it can do nothing.
 *
 * @var \Counterhand\Features\Playground\ShopHelper\ShopHelperPanel $panel
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<div class="counterhand-shop-helper-widget" id="counterhand-shop-helper-widget" hidden>
	<section class="counterhand-shop-helper-widget__window" id="counterhand-shop-helper-window" aria-labelledby="counterhand-shop-helper-title" hidden>
		<div class="counterhand-shop-helper-widget__head">
			<h2 class="counterhand-shop-helper-widget__title" id="counterhand-shop-helper-title"><?php esc_html_e( 'AI shop helper', 'counterhand-mcp-for-woocommerce' ); ?></h2>
			<button type="button" class="counterhand-shop-helper-widget__close" id="counterhand-shop-helper-close"><?php esc_html_e( 'Close', 'counterhand-mcp-for-woocommerce' ); ?></button>
		</div>
		<?php $panel->render_for_shoppers(); ?>
	</section>
	<button type="button" class="counterhand-shop-helper-widget__open" id="counterhand-shop-helper-open" aria-expanded="false" aria-controls="counterhand-shop-helper-window"><?php esc_html_e( 'Ask the AI shop helper', 'counterhand-mcp-for-woocommerce' ); ?></button>
</div>
