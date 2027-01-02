<?php
/**
 * Minimal WooCommerce symbol declarations for PHPStan.
 * Only the functions this plugin calls — not a full stub set.
 */

declare( strict_types=1 );

/** @return array<string, string> */
function wc_get_order_statuses(): array {}

function wc_orders_count( string $status ): int {}

function get_woocommerce_currency(): string {}

/** @return object{countries: object} */
function WC(): object {}

function wc_get_logger(): object {}

function wc_attribute_taxonomy_name_by_id( int $attribute_id ): string {
	return '';
}

function wc_rest_check_post_permissions( string $post_type, string $context = 'read', int $object_id = 0 ): bool {
	return false;
}

function wc_get_coupon_code_by_id( int $id ): string {
	return '';
}

function wc_url_coupons(): object {
	return new stdClass();
}

/** @return WC_Product|false|null */
function wc_get_product( int $id ) {}

/** @return WC_Order|false */
function wc_get_order( int $id ) {}

function wc_format_decimal( string $number ): string {
	return $number;
}

class WC_Product {
	public function get_catalog_visibility(): string {
		return '';
	}

	public function get_price_suffix(): string {
		return '';
	}

	public function get_name(): string {
		return '';
	}

	public function get_type(): string {
		return '';
	}

	/** @return string|float */
	public function get_price( string $context = 'view' ) {
		return '';
	}

	public function update_meta_data( string $key, mixed $value ): void {}

	public function save(): int {
		return 0;
	}
}

class WC_Order_Item {
	public function get_name(): string {
		return '';
	}

	public function get_quantity(): int {
		return 0;
	}
}

class WC_Order_Item_Product extends WC_Order_Item {
	public function get_product_id(): int {
		return 0;
	}

	/** @return string|float */
	public function get_total() {
		return '';
	}

	public function get_meta( string $key ): mixed {
		return '';
	}
}

class WC_Order_Refund {
	/** @return list<WC_Order_Item> */
	public function get_items(): array {
		return [];
	}

	/** @return string|float */
	public function get_total() {
		return '';
	}
}

class WC_Order {
	public function get_status(): string {
		return '';
	}

	public function needs_payment(): bool {
		return false;
	}

	/** @return list<WC_Order_Refund> */
	public function get_refunds(): array {
		return [];
	}

	/** @return list<WC_Order_Item> */
	public function get_items(): array {
		return [];
	}

	/** @return string|float */
	public function get_total() {
		return '';
	}

	public function get_currency(): string {
		return '';
	}
}

/** @return list<string> */
function wc_get_is_paid_statuses(): array {
	return [];
}

class WC_Shipping_Zones {
	/** @return array<int, array<string, mixed>> */
	public static function get_zones( string $context = 'admin' ): array {
		return [];
	}
}

class WC_Shipping_Zone {
	public function __construct( int $zone_id ) {}

	/** @return array<int, WC_Shipping_Method> */
	public function get_shipping_methods( bool $enabled_only = false, string $context = 'admin' ): array {
		return [];
	}
}

class WC_Shipping_Method {
	public string $id = '';

	/** @var array<string, mixed> */
	public array $instance_settings = [];

	public function is_enabled(): bool {
		return true;
	}

	public function is_taxable(): bool {
		return true;
	}

	public function get_instance_id(): int {
		return 0;
	}

	public function get_title(): string {
		return '';
	}

	/** @return mixed */
	public function get_option( string $key, mixed $empty_value = null ) {
		return $empty_value;
	}
}

function wc_price( float $price ): string {
	return '';
}

function wc_load_cart(): void {}

/** @return array{country?: string, state?: string} */
function wc_get_customer_default_location(): array {
	return [];
}

/** @return array{country: string, state: string} */
function wc_get_base_location(): array {
	return [
		'country' => '',
		'state'   => '',
	];
}

function is_checkout(): bool {
	return false;
}

class WC_Customer {
	public function set_billing_location( string $country, string $state = '', string $postcode = '', string $city = '' ): void {}

	public function set_shipping_location( string $country, string $state = '', string $postcode = '', string $city = '' ): void {}
}

function wc_tax_enabled(): bool {
	return false;
}

function wc_get_page_id( string $page ): int {
	return 0;
}

/** @param array<mixed> $args */
function as_enqueue_async_action( string $hook, array $args = [], string $group = '', bool $unique = false, int $priority = 10 ): int {}

/** @param array<mixed> $args */
function as_unschedule_all_actions( string $hook, array $args = [], string $group = '' ): void {}
