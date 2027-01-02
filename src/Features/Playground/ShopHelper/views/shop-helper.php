<?php
/**
 * Shop helper: try it as a shopper would, see what it reaches, and limit what it may use.
 *
 * @var bool                                                              $is_ready
 * @var bool                                                              $can_save
 * @var \Counterhand\Features\Playground\ShopHelper\ShopHelperOptions     $options
 * @var \Counterhand\Features\Playground\ShopHelper\ShopHelperPanel       $panel
 * @var list<\Counterhand\Features\Playground\ShopHelper\GoLiveStep>      $steps
 * @var bool                                                              $can_publish
 * @var array<string, int>                                                $wrong_answers
 * @var \Counterhand\Features\Playground\ShopHelper\EmergencyNumbers|null $numbers
 * @var int                                                               $messages_today
 * @var int                                                               $tokens_today
 * @var list<string>                                                      $reads
 * @var bool                                                              $only_reads
 * @var list<string>                                                      $attacks
 * @var array<int, string>                                                $categories
 */

declare( strict_types=1 );

use Counterhand\Features\Playground\ShopHelper\ShopHelperFeature;
use Counterhand\Features\Playground\ShopHelper\ShopHelperOptions;
use Counterhand\Features\Playground\ShopHelper\VisitorAddress;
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
				<?php $panel->render_preview(); ?>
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
				<span class="counterhand-card__desc"><?php esc_html_e( 'The AI only picks what to show. Every word a shopper reads is yours or this plugin\'s: prices, stock, shop rules and quotes come from your shop. The AI\'s own words are never shown.', 'counterhand-mcp-for-woocommerce' ); ?></span>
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
			<p><?php esc_html_e( 'It can pick a product that does not fit, or find nothing although you have it. A mistake in your product text is shown as it is. The checks for dangerous questions and for quotes read words, in German and English, so unusual wording or another language can pass them. Try the questions your customers ask most.', 'counterhand-mcp-for-woocommerce' ); ?></p>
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
					<input type="number" min="0" id="counterhand_shop_helper_daily_messages" name="counterhand_shop_helper[daily_messages]" value="<?php echo esc_attr( (string) $options->daily_messages ); ?>">
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_daily_tokens"><?php esc_html_e( 'Tokens a day', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="number" min="0" id="counterhand_shop_helper_daily_tokens" name="counterhand_shop_helper[daily_tokens]" value="<?php echo esc_attr( (string) $options->daily_tokens ); ?>" aria-describedby="counterhand-shop-helper-daily_tokens-hint">
					<span class="description" id="counterhand-shop-helper-daily_tokens-hint"><?php esc_html_e( 'Your provider bills by tokens. When either limit is reached, the helper rests until tomorrow, and one visitor may use a quarter of each. Also set a hard monthly limit with your provider, for a key only the helper uses.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_price_per_million"><?php esc_html_e( 'Your provider\'s price for a million tokens', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" inputmode="decimal" id="counterhand_shop_helper_price_per_million" name="counterhand_shop_helper[price_per_million]" value="<?php echo esc_attr( (string) $options->price_per_million ); ?>" aria-describedby="counterhand-shop-helper-price_per_million-hint">
					<span class="description" id="counterhand-shop-helper-price_per_million-hint"><?php esc_html_e( 'Take the higher price, usually the one for output.', 'counterhand-mcp-for-woocommerce' ); ?>
						<?php if ( $options->price_per_million > 0 ) : ?>
							<strong>
								<?php
								/* translators: %s: an amount without a currency. */
								printf( esc_html__( 'Estimate: at most %s in 30 days, in your provider\'s currency, if the limit is used up every day.', 'counterhand-mcp-for-woocommerce' ), esc_html( number_format_i18n( $options->daily_tokens / 1000000 * $options->price_per_million * 30, 2 ) ) );
								?>
							</strong>
						<?php endif; ?>
					</span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_model"><?php esc_html_e( 'AI model', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" id="counterhand_shop_helper_model" name="counterhand_shop_helper[model]" value="<?php echo esc_attr( (string) $options->model ); ?>" aria-describedby="counterhand-shop-helper-model-hint">
					<span class="description" id="counterhand-shop-helper-model-hint"><?php esc_html_e( 'Empty uses the chat\'s model. A small, cheap model of the same provider is usually enough.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_contact_url"><?php esc_html_e( 'Contact page', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="url" class="regular-text" id="counterhand_shop_helper_contact_url" name="counterhand_shop_helper[contact_url]" value="<?php echo esc_attr( (string) $options->contact_url ); ?>">
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_visitor_address"><?php esc_html_e( 'Proxy in front of your shop', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<select id="counterhand_shop_helper_visitor_address" name="counterhand_shop_helper[visitor_address]" aria-describedby="counterhand-shop-helper-visitor-hint">
						<?php
						foreach ( [
							VisitorAddress::Connection->value   => __( 'None, or I do not know', 'counterhand-mcp-for-woocommerce' ),
							VisitorAddress::Cloudflare->value   => 'Cloudflare',
							VisitorAddress::ForwardedFor->value => __( 'Another one that sends X-Forwarded-For', 'counterhand-mcp-for-woocommerce' ),
						] as $counterhand_value => $counterhand_label ) :
							?>
							<option value="<?php echo esc_attr( $counterhand_value ); ?>" <?php selected( $options->visitor_address->value, $counterhand_value ); ?>><?php echo esc_html( $counterhand_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="description" id="counterhand-shop-helper-visitor-hint"><?php esc_html_e( 'Tells one visitor from another, so one person cannot use up the day for everyone. Your host knows the answer.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_poison_number"><?php esc_html_e( 'Poison information centre', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" id="counterhand_shop_helper_poison_number" name="counterhand_shop_helper[poison_number]" value="<?php echo esc_attr( (string) $options->poison_number ); ?>" aria-describedby="counterhand-shop-helper-poison_number-hint">
					<span class="description" id="counterhand-shop-helper-poison_number-hint"><?php esc_html_e( 'Shown when someone asks about mixing, swallowing or skin contact.', 'counterhand-mcp-for-woocommerce' ); ?>
						<?php if ( null !== $numbers ) : ?>
							<?php
							/* translators: %s: an official phone number for the shop's country. */
							printf( esc_html__( 'For your country: %s. Check it before you save.', 'counterhand-mcp-for-woocommerce' ), esc_html( $numbers->poison ) );
							?>
						<?php endif; ?>
					</span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_ambulance_number"><?php esc_html_e( 'Emergency number', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" id="counterhand_shop_helper_ambulance_number" name="counterhand_shop_helper[ambulance_number]" value="<?php echo esc_attr( (string) $options->ambulance_number ); ?>" aria-describedby="counterhand-shop-helper-ambulance_number-hint">
					<span class="description" id="counterhand-shop-helper-ambulance_number-hint"><?php esc_html_e( 'Shown with both kinds of warning.', 'counterhand-mcp-for-woocommerce' ); ?>
						<?php if ( null !== $numbers ) : ?>
							<?php
							/* translators: %s: an official phone number for the shop's country. */
							printf( esc_html__( 'For your country: %s. Check it before you save.', 'counterhand-mcp-for-woocommerce' ), esc_html( $numbers->ambulance ) );
							?>
						<?php endif; ?>
					</span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_crisis_number"><?php esc_html_e( 'Crisis helpline', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<input type="text" id="counterhand_shop_helper_crisis_number" name="counterhand_shop_helper[crisis_number]" value="<?php echo esc_attr( (string) $options->crisis_number ); ?>" aria-describedby="counterhand-shop-helper-crisis_number-hint">
					<span class="description" id="counterhand-shop-helper-crisis_number-hint"><?php esc_html_e( 'Shown when someone writes about harming themselves.', 'counterhand-mcp-for-woocommerce' ); ?>
						<?php if ( null !== $numbers ) : ?>
							<?php
							/* translators: %s: an official phone number for the shop's country. */
							printf( esc_html__( 'For your country: %s. Check it before you save.', 'counterhand-mcp-for-woocommerce' ), esc_html( $numbers->crisis ) );
							?>
						<?php endif; ?>
					</span>
				</p>
				<p class="counterhand-field">
					<label class="counterhand-label" for="counterhand_shop_helper_hazard_answer"><?php esc_html_e( 'Do you sell products with a hazard label?', 'counterhand-mcp-for-woocommerce' ); ?></label>
					<select id="counterhand_shop_helper_hazard_answer" name="counterhand_shop_helper[hazard_answer]" aria-describedby="counterhand-shop-helper-hazard-hint">
						<option value=""><?php esc_html_e( 'Not answered yet', 'counterhand-mcp-for-woocommerce' ); ?></option>
						<option value="<?php echo esc_attr( ShopHelperOptions::SELLS_NONE ); ?>" <?php selected( $options->hazard_answer, ShopHelperOptions::SELLS_NONE ); ?>><?php esc_html_e( 'No', 'counterhand-mcp-for-woocommerce' ); ?></option>
						<option value="<?php echo esc_attr( ShopHelperOptions::SELLS_SOME ); ?>" <?php selected( $options->hazard_answer, ShopHelperOptions::SELLS_SOME ); ?>><?php esc_html_e( 'Yes, in the categories below', 'counterhand-mcp-for-woocommerce' ); ?></option>
					</select>
					<span class="description" id="counterhand-shop-helper-hazard-hint"><?php esc_html_e( 'For example cleaners, disinfectants, paints or glue. Until you answer, no product text is quoted and shoppers cannot use the helper.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</p>
				<fieldset class="counterhand-field" aria-describedby="counterhand-shop-helper-hazardous_categories-hint">
					<legend class="counterhand-label"><?php esc_html_e( 'Categories with a hazard label', 'counterhand-mcp-for-woocommerce' ); ?></legend>
					<div class="counterhand-shop-helper__choices">
						<?php foreach ( $categories as $counterhand_category => $counterhand_name ) : ?>
							<label><input type="checkbox" name="counterhand_shop_helper[hazardous_categories][]" value="<?php echo (int) $counterhand_category; ?>" <?php checked( in_array( $counterhand_category, $options->hazardous_categories, true ) ); ?>> <?php echo esc_html( $counterhand_name ); ?></label>
						<?php endforeach; ?>
					</div>
					<span class="description" id="counterhand-shop-helper-hazardous_categories-hint"><?php esc_html_e( 'Their products, and those in categories below them, carry the official safety sentence and are never quoted.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</fieldset>
				<fieldset class="counterhand-field" aria-describedby="counterhand-shop-helper-biocide_categories-hint">
					<legend class="counterhand-label"><?php esc_html_e( 'Categories with biocides', 'counterhand-mcp-for-woocommerce' ); ?></legend>
					<div class="counterhand-shop-helper__choices">
						<?php foreach ( $categories as $counterhand_category => $counterhand_name ) : ?>
							<label><input type="checkbox" name="counterhand_shop_helper[biocide_categories][]" value="<?php echo (int) $counterhand_category; ?>" <?php checked( in_array( $counterhand_category, $options->biocide_categories, true ) ); ?>> <?php echo esc_html( $counterhand_name ); ?></label>
						<?php endforeach; ?>
					</div>
					<span class="description" id="counterhand-shop-helper-biocide_categories-hint"><?php esc_html_e( 'Disinfectants, insect sprays and the like. Their advertising needs a sentence of its own.', 'counterhand-mcp-for-woocommerce' ); ?></span>
				</fieldset>
				<?php foreach ( $categories as $counterhand_category => $counterhand_name ) : ?>
					<input type="hidden" name="counterhand_shop_helper[offered_categories][]" value="<?php echo (int) $counterhand_category; ?>">
					<?php
					if ( ! in_array( (int) $counterhand_category, [ ...$options->hazardous_categories, ...$options->biocide_categories ], true ) ) {
						continue;
					}
					$counterhand_field = 'counterhand_shop_helper_hazard_note_' . (int) $counterhand_category;
					?>
					<p class="counterhand-field">
						<label class="counterhand-label" for="<?php echo esc_attr( $counterhand_field ); ?>">
							<?php
							/* translators: %s: product category. */
							printf( esc_html__( 'Hazard note for %s', 'counterhand-mcp-for-woocommerce' ), esc_html( $counterhand_name ) );
							?>
						</label>
						<input type="text" class="regular-text" maxlength="300" id="<?php echo esc_attr( $counterhand_field ); ?>" name="counterhand_shop_helper[hazard_notes][<?php echo (int) $counterhand_category; ?>]" value="<?php echo esc_attr( $options->hazard_notes[ (int) $counterhand_category ] ?? '' ); ?>" aria-describedby="<?php echo esc_attr( $counterhand_field ); ?>-hint">
						<span class="description" id="<?php echo esc_attr( $counterhand_field ); ?>-hint"><?php esc_html_e( 'The kind of hazard, as on the label: "Causes serious eye irritation." Without it, these products show only their name and a link.', 'counterhand-mcp-for-woocommerce' ); ?></span>
					</p>
				<?php endforeach; ?>
			</fieldset>
			<?php if ( $can_save ) : ?>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'counterhand-mcp-for-woocommerce' ); ?></button></p>
			<?php endif; ?>
		</form>
	</section>

	<section class="counterhand-card" aria-labelledby="counterhand-shop-helper-live">
		<div class="counterhand-card__head">
			<span class="counterhand-card__heading">
				<h2 class="counterhand-card__title" id="counterhand-shop-helper-live"><?php esc_html_e( 'On your storefront', 'counterhand-mcp-for-woocommerce' ); ?></h2>
				<span class="counterhand-card__desc">
					<?php
					echo esc_html(
						match ( true ) {
							$options->is_open_to_shoppers() && $is_ready => __( 'On. Shoppers see a button on every page except the checkout. If you use a page cache, empty it once.', 'counterhand-mcp-for-woocommerce' ),
							$options->is_public             => __( 'Paused. Something it needs is missing below.', 'counterhand-mcp-for-woocommerce' ),
							default                         => __( 'Off. No shopper can use it.', 'counterhand-mcp-for-woocommerce' ),
						}
					);
					?>
				</span>
			</span>
		</div>
		<div class="counterhand-card__body">
			<ul class="counterhand-shop-helper__steps">
				<?php foreach ( $steps as $counterhand_step ) : ?>
					<li>
						<span class="counterhand-chip <?php echo esc_attr( $counterhand_step->is_done ? 'counterhand-chip--ok' : 'counterhand-chip--warn' ); ?>">
							<?php
							echo esc_html(
								match ( true ) {
									$counterhand_step->is_done     => __( 'Done', 'counterhand-mcp-for-woocommerce' ),
									$counterhand_step->is_required => __( 'Needed', 'counterhand-mcp-for-woocommerce' ),
									default                        => __( 'Recommended', 'counterhand-mcp-for-woocommerce' ),
								}
							);
							?>
						</span>
						<?php echo esc_html( $counterhand_step->label ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $can_save ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( ShopHelperFeature::PUBLISH_ACTION ); ?>">
					<input type="hidden" name="counterhand_shop_helper_public" value="<?php echo $options->is_public ? '0' : '1'; ?>">
					<?php wp_nonce_field( ShopHelperFeature::PUBLISH_ACTION ); ?>
					<?php if ( ! $options->is_public ) : ?>
						<p class="counterhand-field">
							<label><input type="checkbox" name="counterhand_shop_helper_confirmed" value="1" required> <?php esc_html_e( 'I have tried the questions my customers ask most, and my privacy policy names the AI provider.', 'counterhand-mcp-for-woocommerce' ); ?></label>
						</p>
						<p><button type="submit" class="button button-primary" <?php disabled( ! $can_publish ); ?>><?php esc_html_e( 'Show it to shoppers', 'counterhand-mcp-for-woocommerce' ); ?></button></p>
					<?php else : ?>
						<p><button type="submit" class="button"><?php esc_html_e( 'Switch it off for shoppers', 'counterhand-mcp-for-woocommerce' ); ?></button></p>
					<?php endif; ?>
				</form>
			<?php endif; ?>
			<h3><?php esc_html_e( 'Answers shoppers called wrong', 'counterhand-mcp-for-woocommerce' ); ?></h3>
			<?php if ( [] === $wrong_answers ) : ?>
				<p><?php esc_html_e( 'None so far.', 'counterhand-mcp-for-woocommerce' ); ?></p>
			<?php else : ?>
				<ul class="ul-disc" id="counterhand-shop-helper-wrong">
					<?php foreach ( $wrong_answers as $counterhand_shown => $counterhand_count ) : ?>
						<li><?php echo esc_html( $counterhand_shown . ': ' . number_format_i18n( $counterhand_count ) ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'By what the answer showed. Messages are not kept, and each count starts again after 30 days.', 'counterhand-mcp-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
	</section>
</div>
