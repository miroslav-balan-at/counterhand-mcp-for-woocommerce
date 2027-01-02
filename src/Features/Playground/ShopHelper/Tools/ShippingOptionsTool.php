<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Tools;

use Counterhand\Features\Playground\ShopHelper\ShippingFact;
use Counterhand\Features\Tokens\Domain\ApiScope;
use Counterhand\Shared\Tool\ToolGroup;

defined( 'ABSPATH' ) || exit;

final readonly class ShippingOptionsTool extends ShopperTool {

	public function name(): string {
		return 'get_shipping_options';
	}

	public function description(): string {
		return 'The ways the shop ships and the regions each covers. Show one with [[shipping:KEY]]. An empty cost is only known at the checkout.';
	}

	public function reads(): string {
		return __( 'Shipping methods and the regions they cover', 'counterhand-mcp-for-woocommerce' );
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [],
			'additionalProperties' => false,
		];
	}

	public function required_scope(): ApiScope {
		return ApiScope::ShippingRead;
	}

	public function group(): ToolGroup {
		return ToolGroup::Shipping;
	}

	public function execute( array $arguments ): array {
		// Neither "admin" nor "json": those also build each method's settings form.
		$zones   = \WC_Shipping_Zones::get_zones( 'values' );
		$options = [];

		foreach ( $zones as $zone ) {
			// The zone's own name is the owner's private label; its places are what a shopper knows.
			$options = [ ...$options, ...self::options( (array) ( $zone['shipping_methods'] ?? [] ), ShopProducts::plain( (string) ( $zone['formatted_zone_location'] ?? '' ) ) ) ];
		}

		$elsewhere = new \WC_Shipping_Zone( 0 );

		return [
			'options' => [ ...$options, ...self::options( $elsewhere->get_shipping_methods( true, 'values' ), __( 'All other places', 'counterhand-mcp-for-woocommerce' ) ) ],
		];
	}

	/**
	 * @param  array<mixed> $methods
	 * @return list<array<string, string>>
	 */
	private static function options( array $methods, string $region ): array {
		return array_values(
			array_map(
				static fn ( \WC_Shipping_Method $method ): array => ( new ShippingFact( (string) $method->get_instance_id(), ShopProducts::plain( $method->get_title() ), $region, self::cost( $method ) ) )->to_array(),
				array_filter( $methods, static fn ( mixed $method ): bool => $method instanceof \WC_Shipping_Method && $method->is_enabled() )
			)
		);
	}

	/** Stored before tax, sometimes as a formula or with extra costs per shipping class: then only the checkout knows. */
	private static function cost( \WC_Shipping_Method $method ): string {
		$cost   = str_replace( ',', '.', trim( (string) $method->get_option( 'cost', '' ) ) );
		$extras = array_filter( $method->instance_settings, static fn ( mixed $value, string $key ): bool => '' !== (string) $value && ( str_starts_with( $key, 'class_cost_' ) || 'no_class_cost' === $key ), ARRAY_FILTER_USE_BOTH );

		return 'flat_rate' === $method->id && is_numeric( $cost ) && [] === $extras && ( ! wc_tax_enabled() || ! $method->is_taxable() )
			? ShopProducts::plain( wc_price( (float) $cost ) )
			: '';
	}
}
