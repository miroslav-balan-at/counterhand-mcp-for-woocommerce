<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Settings\GroupSwitchInterface;
use Counterhand\Features\Tokens\Domain\ScopeGroupInterface;

defined( 'ABSPATH' ) || exit;

/** Access says what apps and staff reach. What shoppers reach is fixed here, and is never a write. */
final readonly class ShopperSwitch implements GroupSwitchInterface {

	public function is_group_read_enabled( ScopeGroupInterface $group ): bool {
		return true;
	}

	public function is_group_write_enabled( ScopeGroupInterface $group ): bool {
		return false;
	}
}
