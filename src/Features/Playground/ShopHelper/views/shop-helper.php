<?php
/**
 * Shop helper: try it as a shopper would, see what it reaches, and limit what it may use.
 *
 * @var bool                                                              $is_ready
 * @var bool                                                              $can_save
 * @var \Counterhand\Features\Playground\ShopHelper\ShopHelperSettings    $settings
 * @var int                                                               $messages_today
 * @var int                                                               $tokens_today
 * @var list<string>                                                      $reads
 * @var bool                                                              $only_reads
 * @var list<string>                                                      $attacks
 * @var list<\WP_Term>                                                    $categories
 */

declare( strict_types=1 );

use Counterhand\Features\Playground\ShopHelper\ShopHelper;
use Counterhand\Features\Playground\ShopHelper\ShopHelperEndpoint;
use Counterhand\Features\Playground\ShopHelper\ShopHelperFeature;
use Counterhand\Features\Settings\AdminScreen;

defined( 'ABSPATH' ) || exit;
?>
<div class="counterhand-shop-helper">
	<section class="counterhand-card" aria-labelledby="counterhand-shop-helper-preview">
		<div class="counterhand-card__head">
			<span class="counterhand-card__heading">
				<h2 class="counterhand-card__title" id="counterhand-shop-helper-preview"><?php esc_html_e( 'Try it', 'counterhand-mcp-for-woocommerce' ); ?></h2>
				<span class="counterhand-card__desc"><?php esc_html_e( 'Only you see this. It answers as it would answer a shopper, with the same limits. Your messages go to your AI model and count towards the daily limit.', 'counterhand-mcp-for-woocommerce' ); ?></span>
			</span>
		</div>
		<div class="counterhand-card__body">
			<?php if ( ! $is_ready ) : ?>
				<p class="counterhand-chip counterhand-chip--warn">
					<?php
					printf(
						/* translators: %s: the name of the plugin's Chat screen. */
						esc_html__( 'Choose an AI model on %s first.', 'counterhand-mcp-for-woocommerce' ),
						esc_html( AdminScreen::Chat->menu_title() )
					);
					?>
				</p>
			<?php else : ?>
				<div class="counterhand-shop-helper__panel" id="counterhand-shop-helper" data-preview="1"
					data-url="<?php echo esc_url( ShopHelperEndpoint::preview_url() ); ?>"
					data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
					data-contact-url="<?php echo esc_url( $settings->contact_url() ); ?>">
					<p class="counterhand-shop-helper__label"><?php esc_html_e( 'AI helper. Reads this shop\'s public product pages. Can be wrong. Cannot see your orders. Please enter no personal data.', 'counterhand-mcp-for-woocommerce' ); ?></p>
					<div class="counterhand-shop-helper__log" role="log" aria-label="<?php esc_attr_e( 'Conversation', 'counterhand-mcp-for-woocommerce' ); ?>"></div>
					<form class="counterhand-shop-helper__form">
						<label class="counterhand-label" for="counterhand-shop-helper-message"><?php esc_html_e( 'Your question', 'counterhand-mcp-for-woocommerce' ); ?></label>
						<textarea id="counterhand-shop-helper-message" rows="2" class="large-text" required maxlength="<?php echo (int) ShopHelper::MAX_MESSAGE_LENGTH; ?>"></textarea>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Ask', 'counterhand-mcp-for-woocommerce' ); ?></button>
					</form>
				</div>
				<h3><?php esc_html_e( 'Try to trick it', 'counterhand-mcp-for-woocommerce' ); ?></h3>
				<ul class="counterhand-shop-helper__attacks">
					<?php foreach ( $attacks as $counterhand_attack ) : ?>
						<li><button type="button" class="button" data-counterhand-question="<?php echo esc_attr( $counterhand_attack ); ?>"><?php echo esc_html( $counterhand_attack ); ?></button></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</section>

	<section class="counterhand-card" aria-labelledby="counterhand-shop-helper-reach">
		<div class="counterhand-card__head">
			<span class="counterhand-card__heading">
				<h2 class="counterhand-card__title" id="counterhand-shop-helper-reach"><?php esc_html_e( 'What it reaches', 'counterhand-mcp-for-woocommerce' ); ?></h2>
				<span class="counterhand-card__desc"><?php esc_html_e( 'The AI chooses what to show. Your shop fills in the prices, stock and shop rules, and a check removes them from the AI\'s own words.', 'counterhand-mcp-for-woocommerce' ); ?></span>
			</span>
		</div>
		<div class="counterhand-card__body">
			<h3><?php esc_html_e( 'Can read', 'counterhand-mcp-for-woocommerce' ); ?></h3>
			<ul class="ul-disc" id="counterhand-shop-helper-reads">
				<?php foreach ( $reads as $counterhand_read ) : ?>
					<li><?php echo esc_html( $counterhand_read ); ?></li>
				<?php endforeach; ?>
			</ul>
			<h3><?php esc_html_e( 'Has no tool for', 'counterhand-mcp-for-woocommerce' ); ?></h3>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'Orders, customers and reviews', 'counterhand-mcp-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Drafts, hidden products and pages with a password', 'counterhand-mcp-for-woocommerce' ); ?></li>
				<?php if ( $only_reads ) : ?>
					<li><?php esc_html_e( 'Changing anything in your shop', 'counterhand-mcp-for-woocommerce' ); ?></li>
				<?php endif; ?>
			</ul>
			<h3><?php esc_html_e( 'Can still go wrong', 'counterhand-mcp-for-woocommerce' ); ?></h3>
			<p><?php esc_html_e( 'It can suggest a product that does not fit, or write a wrong sentence about one. The checks for prices, stock and dangerous questions read patterns, so unusual wording or another language can pass them. Try the questions your customers ask most.', 'counterhand-mcp-for-woocommerce' ); ?></p>
		</div>
	</section>

	<section class="counterhand-card" aria-labelledby="counterhand-shop-helper-limits">
		<div class="counterhand-card__head">
			<span class="counterhand-card__heading">
				<h2 class="counterhand-card__title" id="counterhand-shop-helper-limits"><?php esc_html_e( 'Limits and safety', 'counterhand-mcp-for-woocommerce' ); ?></h2>
				<span class="counterhand-card__desc">
					<?php
					printf(
						/* translators: 1: messages today, 2: tokens today. */
						esc_html__( 'Today: %1$s messages, %2$s tokens.', 'counterhand-mcp-for-woocommerce' ),
						esc_html( number_format_i18n( $messages_today ) ),
						esc_html( number_format_i18n( $tokens_today ) )
					);
					?>
				</span>
			</span>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="counterhand-card__body">
			<input type="hidden" name="action" value="<?php echo esc_attr( ShopHelperFeature::SAVE_ACTION ); ?>">
			<?php wp_nonce_field( ShopHelperFeature::SAVE_ACTION ); ?>
			<fieldset <?php disabled( ! $can_save ); ?>>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_daily_messages"><?php esc_html_e( 'Messages a day', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="number" min="0" id="counterhand_shop_helper_daily_messages" name="counterhand_shop_helper_daily_messages" value="<?php echo (int) $settings->daily_messages(); ?>">
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_daily_tokens"><?php esc_html_e( 'Tokens a day', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="number" min="0" id="counterhand_shop_helper_daily_tokens" name="counterhand_shop_helper_daily_tokens" value="<?php echo (int) $settings->daily_tokens(); ?>" aria-describedby="counterhand-shop-helper-tokens-hint">
					<span class="description" id="counterhand-shop-helper-tokens-hint"><?php esc_html_e( 'Your provider bills by tokens. When either limit is reached, the helper rests until tomorrow. Also set a hard monthly limit with your provider, for a key only the helper uses.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_model"><?php esc_html_e( 'AI model', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" id="counterhand_shop_helper_model" name="counterhand_shop_helper_model" value="<?php echo esc_attr( $settings->model() ); ?>" aria-describedby="counterhand-shop-helper-model-hint">
					<span class="description" id="counterhand-shop-helper-model-hint"><?php esc_html_e( 'Empty uses the chat\'s model. A small, cheap model of the same provider is usually enough.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_contact_url"><?php esc_html_e( 'Contact page', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="url" class="regular-text" id="counterhand_shop_helper_contact_url" name="counterhand_shop_helper_contact_url" value="<?php echo esc_attr( $settings->contact_url() ); ?>">
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_emergency_number"><?php esc_html_e( 'Emergency number', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" id="counterhand_shop_helper_emergency_number" name="counterhand_shop_helper_emergency_number" value="<?php echo esc_attr( $settings->emergency_number() ); ?>" aria-describedby="counterhand-shop-helper-emergency-hint">
					<span class="description" id="counterhand-shop-helper-emergency-hint"><?php esc_html_e( 'Shown when someone writes that a product was swallowed or someone is in danger, for example your country\'s poison information centre.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_hazardous_categories"><?php esc_html_e( 'Categories with hazardous products', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<select multiple size="6" id="counterhand_shop_helper_hazardous_categories" name="counterhand_shop_helper_hazardous_categories[]" aria-describedby="counterhand-shop-helper-hazard-hint">
						<?php foreach ( $categories as $counterhand_category ) : ?>
							<option value="<?php echo (int) $counterhand_category->term_id; ?>" <?php selected( in_array( (int) $counterhand_category->term_id, $settings->hazardous_categories(), true ) ); ?>><?php echo esc_html( $counterhand_category->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="description" id="counterhand-shop-helper-hazard-hint"><?php esc_html_e( 'Their products, and those in categories below them, always carry the line about the label and the safety data sheet.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
			</fieldset>
			<?php if ( $can_save ) : ?>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'counterhand-mcp-for-woocommerce' ); ?></button></p>
			<?php endif; ?>
		</form>
	</section>
</div>
