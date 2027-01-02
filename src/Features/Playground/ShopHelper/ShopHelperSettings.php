<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** In its own option, so saving it never touches the chat's model or key. */
final class ShopHelperSettings {

	public const OPTION = 'counterhand_shop_helper';

	private ?ShopHelperOptions $cached = null;

	public function options(): ShopHelperOptions {
		return $this->cached ??= ShopHelperOptions::from_array( get_option( self::OPTION, [] ) );
	}

	public function save( ShopHelperOptions $options ): void {
		// Read on every storefront page.
		update_option( self::OPTION, $options->to_array(), true );

		$this->cached = null;
	}
}
