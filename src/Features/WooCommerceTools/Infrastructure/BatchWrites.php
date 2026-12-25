<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * What WooCommerce does once for a batch rather than per write. Each save clears the
 * store's product transients, about two thirds of its queries; WooCommerce's own
 * variations batch defers that to one clearing at the end, and so does this.
 */
final readonly class BatchWrites {

	/** Internal to WooCommerce (11.3), so a release that drops it only costs the saving. */
	private const DEFERRER = 'Automattic\\WooCommerce\\Internal\\Caches\\ProductTransientsDeferrer';

	/** @param \Closure(): ?object|null $deferrer Finds the deferrer; null asks WooCommerce's container. */
	public function __construct(
		private ?\Closure $deferrer = null,
	) {}

	/**
	 * @template T
	 * @param  list<int>     $post_ids
	 * @param  callable(): T $run
	 * @return T
	 */
	public function run( array $post_ids, callable $run ): mixed {
		if ( [] !== $post_ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( array_unique( $post_ids ) ), true, true );
		}

		$deferrer = null === $this->deferrer ? self::woocommerce_deferrer() : ( $this->deferrer )();

		if ( null === $deferrer || ! method_exists( $deferrer, 'start_deferring' ) || ! method_exists( $deferrer, 'stop_deferring' ) ) {
			return $run();
		}

		$deferrer->start_deferring();

		try {
			return $run();
		} finally {
			$deferrer->stop_deferring();
		}
	}

	private static function woocommerce_deferrer(): ?object {
		if ( ! function_exists( 'wc_get_container' ) || ! class_exists( self::DEFERRER ) ) {
			return null;
		}

		try {
			$deferrer = wc_get_container()->get( self::DEFERRER );
		} catch ( \Throwable ) {
			return null;
		}

		return is_object( $deferrer ) ? $deferrer : null;
	}
}
