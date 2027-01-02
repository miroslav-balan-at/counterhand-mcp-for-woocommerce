<?php

declare( strict_types=1 );

namespace Counterhand\Features\Settings;

use Counterhand\Features\Tokens\Domain\ScopeGroupInterface;

defined( 'ABSPATH' ) || exit;

/** Whether a tool registry may serve an area at all, before any grant is asked. */
interface GroupSwitchInterface {

	public function is_group_read_enabled( ScopeGroupInterface $group ): bool;

	public function is_group_write_enabled( ScopeGroupInterface $group ): bool;
}
