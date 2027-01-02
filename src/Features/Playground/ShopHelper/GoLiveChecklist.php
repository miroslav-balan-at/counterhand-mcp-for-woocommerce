<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\ShopHelper\Tools\ShopPoliciesTool;

defined( 'ABSPATH' ) || exit;

/** What an owner settles before strangers may ask. */
final readonly class GoLiveChecklist {

	public function __construct(
		private ShopHelper $helper,
		private ShopHelperSettings $settings,
	) {}

	/**
	 * @param  array<string, mixed> $server The request's, to see what address a visitor would have.
	 * @return list<GoLiveStep>
	 */
	public function steps( array $server ): array {
		$options  = $this->settings->options();
		$policies = array_filter( [ 'returns', 'terms', 'privacy' ], static fn ( string $page ): bool => ShopPoliciesTool::is_readable( $page ) );

		return [
			new GoLiveStep( __( 'An AI model is chosen.', 'counterhand-mcp-for-woocommerce' ), $this->helper->is_ready(), true ),
			new GoLiveStep( __( 'Messages and tokens a day are above zero.', 'counterhand-mcp-for-woocommerce' ), $options->has_limits(), true ),
			new GoLiveStep( __( 'The contact page is set, so a person can take over.', 'counterhand-mcp-for-woocommerce' ), '' !== $options->contact_url, true ),
			new GoLiveStep( __( 'You have said whether you sell hazardous products, and marked their categories.', 'counterhand-mcp-for-woocommerce' ), $options->knows_hazards(), true ),
			new GoLiveStep( __( 'Every marked category has a hazard note. Without one, its products show only their name and a link.', 'counterhand-mcp-for-woocommerce' ), [] === array_diff( [ ...$options->hazardous_categories, ...$options->biocide_categories ], array_keys( $options->hazard_notes ) ), false ),
			new GoLiveStep( __( 'The emergency numbers are set.', 'counterhand-mcp-for-woocommerce' ), '' !== $options->poison_number && '' !== $options->ambulance_number && '' !== $options->crisis_number, false ),
			new GoLiveStep( __( 'The pages for returns, terms and privacy are published, and the helper can read them. It cannot read text inside shortcodes, as some page builders use.', 'counterhand-mcp-for-woocommerce' ), 3 === count( $policies ), false ),
			new GoLiveStep( __( 'Each visitor has an address of their own. If not, the whole shop shares the limits of one: 60 messages an hour, a quarter of the day and two answers at once. Choose your proxy under Limits and safety.', 'counterhand-mcp-for-woocommerce' ), ! $options->visitor_address->looks_shared( $server ), false ),
		];
	}

	/** @param array<string, mixed> $server */
	public function allows_shoppers( array $server ): bool {
		return [] === array_filter( $this->steps( $server ), static fn ( GoLiveStep $step ): bool => $step->is_required && ! $step->is_done );
	}
}
