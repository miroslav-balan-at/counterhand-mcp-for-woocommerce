<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

final readonly class ShippingFact {

	/** @param string $cost Empty when only the checkout can say. */
	public function __construct(
		public string $key,
		public string $method,
		public string $region,
		public string $cost,
	) {}

	/** @return array<string, string> */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( mixed $data ): ?self {
		return is_array( $data ) && is_string( $data['key'] ?? null )
			? new self( $data['key'], (string) ( $data['method'] ?? '' ), (string) ( $data['region'] ?? '' ), (string) ( $data['cost'] ?? '' ) )
			: null;
	}
}
