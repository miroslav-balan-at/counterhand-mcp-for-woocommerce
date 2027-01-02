<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** One paragraph of a shop page, word for word. */
final readonly class PolicyPassage {

	public function __construct(
		public string $key,
		public string $page,
		public string $text,
		public string $link,
	) {}

	/** @return array<string, string> */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( mixed $data ): ?self {
		return is_array( $data ) && is_string( $data['key'] ?? null )
			? new self( $data['key'], (string) ( $data['page'] ?? '' ), (string) ( $data['text'] ?? '' ), (string) ( $data['link'] ?? '' ) )
			: null;
	}
}
