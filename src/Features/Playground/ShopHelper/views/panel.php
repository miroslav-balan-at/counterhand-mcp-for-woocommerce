<?php
/**
 * The chat panel, in wp-admin and in the shop.
 *
 * @var string                $url
 * @var string                $wrong_url
 * @var string                $nonce
 * @var string                $contact_url
 * @var string                $privacy_url
 * @var string                $locale
 * @var array<string, string> $words
 */

declare( strict_types=1 );

use Counterhand\Features\Playground\ShopHelper\ShopHelper;

defined( 'ABSPATH' ) || exit;
?>
<div class="counterhand-shop-helper__panel" id="counterhand-shop-helper"
	data-url="<?php echo esc_url( $url ); ?>"
	data-wrong-url="<?php echo esc_url( $wrong_url ); ?>"
	data-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-locale="<?php echo esc_attr( $locale ); ?>"
	data-words="<?php echo esc_attr( (string) wp_json_encode( $words ) ); ?>">
	<p class="counterhand-shop-helper__label">
		<?php esc_html_e( 'You are talking to an AI. It picks products and pages of this shop, and it can be wrong. It cannot see your orders. Your question is sent to an AI provider, so please enter no personal data.', 'counterhand-mcp-for-woocommerce' ); ?>
		<?php if ( '' !== $privacy_url ) : ?>
			<a href="<?php echo esc_url( $privacy_url ); ?>"><?php esc_html_e( 'Privacy', 'counterhand-mcp-for-woocommerce' ); ?></a>
		<?php endif; ?>
		<?php if ( '' !== $contact_url ) : ?>
			<a href="<?php echo esc_url( $contact_url ); ?>"><?php echo esc_html( $words['contact'] ); ?></a>
		<?php endif; ?>
	</p>
	<div class="counterhand-shop-helper__log" role="log" tabindex="0" aria-label="<?php esc_attr_e( 'Conversation', 'counterhand-mcp-for-woocommerce' ); ?>"></div>
	<form class="counterhand-shop-helper__form">
		<label class="counterhand-label" for="counterhand-shop-helper-message"><?php esc_html_e( 'Your question', 'counterhand-mcp-for-woocommerce' ); ?></label>
		<textarea id="counterhand-shop-helper-message" rows="2" class="large-text" required maxlength="<?php echo (int) ShopHelper::MAX_MESSAGE_LENGTH; ?>"></textarea>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Ask', 'counterhand-mcp-for-woocommerce' ); ?></button>
	</form>
</div>
