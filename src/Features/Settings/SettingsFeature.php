<?php

declare( strict_types=1 );

namespace Counterhand\Features\Settings;

use Counterhand\Shared\FeatureInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Admin shell: the plugin's menu and screens, the Settings API registration,
 * and the Connect screen's readiness and connection checks.
 */
final readonly class SettingsFeature implements FeatureInterface {

	private const CAPABILITY = 'manage_woocommerce';

	private ScreenAssets $assets;

	/** @param array<string, ScreenBodyInterface> $bodies Keyed by AdminScreen value. */
	public function __construct(
		private array $bodies,
		private ConnectReadiness $readiness,
		private ConnectionMatcher $matcher,
		private SettingSanitizer $sanitizer,
		private PluginSettings $settings,
	) {
		$this->assets = new ScreenAssets();
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		// WordPress 7.2 answers an unregistered page as not found, before the access check older versions ran.
		add_action( 'wp_admin_page_not_found', [ $this, 'redirect_other_plugins' ] );
		add_action( 'admin_page_access_denied', [ $this, 'redirect_other_plugins' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this->assets, 'enqueue' ] );
		add_action( 'wp_ajax_counterhand_preflight', [ $this, 'handle_preflight' ] );
		add_action( 'wp_ajax_counterhand_connection_status', [ $this, 'handle_connection_status' ] );
		add_filter( 'plugin_row_meta', [ $this, 'add_row_meta' ], 10, 2 );
	}

	/**
	 * The only place the plugin asks for support: the Plugins screen row, next to
	 * "View details", where every other free plugin puts it. Never a notice.
	 *
	 * @param list<string> $links
	 * @return list<string>
	 */
	public function add_row_meta( array $links, string $file ): array {
		if ( plugin_basename( COUNTERHAND_PLUGIN_FILE ) !== $file ) {
			return $links;
		}

		$links[] = sprintf( '<a href="%s">%s</a>', esc_url( 'https://github.com/miroslav-balan-at/counterhand-mcp-for-woocommerce' ), esc_html__( 'Source on GitHub', 'counterhand-mcp-for-woocommerce' ) );
		$links[] = sprintf( '<a href="%s">%s</a>', esc_url( 'https://github.com/sponsors/miroslav-balan-at' ), esc_html__( 'Sponsor', 'counterhand-mcp-for-woocommerce' ) );

		return $links;
	}

	/**
	 * A top-level menu for the plugin's own screens, opening on Overview, plus one
	 * WooCommerce entry pointing at the chat: that is the screen a shop manager
	 * opens daily, so it stays where they already work.
	 */
	public function add_menu(): void {
		$overview = AdminScreen::Overview;
		$chat     = AdminScreen::Chat;

		// The brand's prompt glyph, filled black as core expects — wp-admin
		// recolours SVG menu icons to the user's admin scheme itself.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- add_menu_page's documented SVG icon format, not obfuscation.
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="black" d="M6.2 6.1 8.4 4l7.5 8-7.5 8-2.2-2.1 5.6-5.9z"/><rect fill="black" x="15.6" y="16.8" width="4.6" height="3.6" rx=".6"/></svg>'
		);

		add_menu_page(
			$overview->page_title(),
			__( 'Counterhand MCP', 'counterhand-mcp-for-woocommerce' ),
			self::CAPABILITY,
			$overview->value,
			fn () => $this->render( $overview ),
			$icon,
			56
		);

		foreach ( AdminScreen::cases() as $screen ) {
			add_submenu_page(
				$overview->value,
				$screen->page_title(),
				$screen->menu_title(),
				self::CAPABILITY,
				$screen->value,
				// The top-level entry already renders Overview; a second callback would print it twice.
				$overview === $screen ? '' : fn () => $this->render( $screen )
			);
		}

		// The same page under WooCommerce, so it needs the same callback: WordPress may
		// resolve the page through this parent and has nothing to print otherwise.
		add_submenu_page(
			'woocommerce',
			$chat->page_title(),
			__( 'AI Chat', 'counterhand-mcp-for-woocommerce' ),
			self::CAPABILITY,
			$chat->value,
			fn () => $this->render( $chat )
		);
	}

	/**
	 * Shared page chrome: one slim row (the prompt tile, the title, what the screen is
	 * for, whether AI access is on), the navigation across the plugin's screens, then the
	 * screen's own body. Kept to one row so the work starts high on the page.
	 */
	private function render( AdminScreen $screen ): void {
		printf(
			'<div class="wrap counterhand-wrap%s">
			<header class="counterhand-page-head">
				<div class="counterhand-page-head__row">
					<span class="counterhand-page-head__mark" aria-hidden="true">
						<svg viewBox="0 0 24 24"><path d="M6.5 7.5l5.5 4.5-5.5 4.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><rect x="14.5" y="14.5" width="4" height="3" rx=".5" fill="currentColor"/></svg>
					</span>
					<div class="counterhand-page-head__text">
						<h1>%s</h1>
						<p class="counterhand-subtitle">%s</p>
					</div>
					<span class="counterhand-pill%s">%s</span>
				</div>
				<nav class="counterhand-navigation" aria-label="%s">%s</nav>
			</header>',
			$screen->is_full_bleed() ? ' counterhand-wrap--chat' : '',
			esc_html( $screen->page_title() ),
			esc_html( $screen->subtitle() ),
			$this->settings->is_enabled() ? ' counterhand-pill--on' : '',
			$this->settings->is_enabled() ? esc_html__( 'AI access on', 'counterhand-mcp-for-woocommerce' ) : esc_html__( 'AI access off', 'counterhand-mcp-for-woocommerce' ),
			esc_attr__( 'Counterhand', 'counterhand-mcp-for-woocommerce' ),
			$this->navigation( $screen ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in navigation().
		);

		// wp-admin moves every notice to this marker, or else in beside the title.
		echo '<hr class="wp-header-end">';

		// WordPress prints what options.php reports after a save only on pages under Settings.
		// Core files its "Settings saved." under general; another plugin's queued errors stay out.
		settings_errors( 'general' );
		settings_errors( PluginSettings::OPTION );

		$this->bodies[ $screen->value ]->render_body();

		echo '</div>';
	}

	/** Other plugins became a section of Access; bookmarks and old links land on it. */
	public function redirect_other_plugins(): void {
		$page = sanitize_key( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only, nothing is changed.

		if ( AdminScreen::OTHER_PLUGINS_SLUG !== $page ) {
			return;
		}

		wp_safe_redirect( AdminScreen::other_plugins_url() );
		exit;
	}

	private function navigation( AdminScreen $current ): string {
		return implode(
			'',
			array_map(
				static fn ( AdminScreen $screen ): string => sprintf(
					'<a href="%s"%s>%s</a>',
					esc_url( $screen->url() ),
					$current === $screen ? ' aria-current="page"' : '',
					esc_html( $screen->menu_title() )
				),
				AdminScreen::cases()
			)
		);
	}

	public function register_settings(): void {
		register_setting(
			SettingsAccess::OPTION_GROUP,
			PluginSettings::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => PluginSettings::defaults(),
			]
		);
	}

	/** Registered as the Settings API sanitize_callback. */
	public function sanitize_settings( mixed $raw ): array {
		return $this->sanitizer->sanitize( $raw );
	}

	/**
	 * Readiness check for the Connect tab, run automatically on load.
	 *
	 * Replaces the old manual verifier: an admin should not have to press a
	 * button to discover that their store cannot be reached.
	 */
	public function handle_preflight(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'counterhand-mcp-for-woocommerce' ) ], 403 );
		}

		check_ajax_referer( 'counterhand_connect' );

		wp_send_json_success( $this->readiness->check()->to_array() );
	}

	/**
	 * Whether a connection landed since the admin left for the app's site, so
	 * the client card can confirm itself in place.
	 */
	public function handle_connection_status(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'counterhand-mcp-for-woocommerce' ) ], 403 );
		}

		check_ajax_referer( 'counterhand_connect' );

		$since = absint( $_POST['since'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$token = $this->matcher->newest_since( $since );

		wp_send_json_success(
			[
				'connected' => null !== $token,
				'client'    => $token->client_id ?? '',
			]
		);
	}
}
