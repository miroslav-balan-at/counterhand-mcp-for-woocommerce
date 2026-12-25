<?php

declare( strict_types=1 );

namespace Counterhand\Features\McpServer;

defined( 'ABSPATH' ) || exit;

/**
 * The items of a batch call as the pipeline will run them. The gate, the approval form
 * and the run must read the same list: a list sent as JSON text once read as empty to the
 * gate, which let the chat run a model-confirmed price change nobody approved.
 */
final readonly class BatchItems {

	public const CONFIRM_ARGUMENT = 'confirm';

	public const PREVIEW_ARGUMENT = 'preview';

	/** Any value but an explicit no is a request for a dry run, which must never become a write. */
	public static function asks_for_preview( mixed $arguments ): bool {
		return is_array( $arguments )
			&& array_key_exists( self::PREVIEW_ARGUMENT, $arguments )
			&& ! in_array( $arguments[ self::PREVIEW_ARGUMENT ], [ false, 0, '0', 'false', '', null ], true );
	}

	/**
	 * Refused rather than dropped: the whole call would otherwise run for real.
	 *
	 * @param array<string, mixed> $arguments
	 */
	public static function an_item_asks_for_preview( array $arguments ): bool {
		$items = $arguments[ BatchToolInterface::ITEMS ] ?? null;
		$items = is_string( $items ) ? json_decode( $items, true ) : $items;

		return is_array( $items ) && [] !== array_filter( $items, [ self::class, 'asks_for_preview' ] );
	}

	/**
	 * Null when the argument is not a list of objects. Confirmation and preview are decided
	 * for the whole call, so an item's own are dropped.
	 *
	 * @param  array<string, mixed> $arguments
	 * @return list<array<string, mixed>>|null
	 */
	public static function of( array $arguments ): ?array {
		$items = $arguments[ BatchToolInterface::ITEMS ] ?? null;

		if ( is_string( $items ) ) {
			$items = json_decode( $items, true );
		}

		if ( ! is_array( $items ) || ! array_is_list( $items ) ) {
			return null;
		}

		$normalised = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ( [] !== $item && array_is_list( $item ) ) ) {
				return null;
			}

			$normalised[] = array_diff_key(
				$item,
				[
					self::CONFIRM_ARGUMENT => true,
					self::PREVIEW_ARGUMENT => true,
				]
			);
		}

		return $normalised;
	}
}
