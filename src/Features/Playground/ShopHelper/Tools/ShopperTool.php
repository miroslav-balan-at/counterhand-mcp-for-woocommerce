<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper\Tools;

use Counterhand\Shared\Tool\ToolInterface;

defined( 'ABSPATH' ) || exit;

/** What every shopper tool promises: it reads public shop data and changes nothing. */
abstract readonly class ShopperTool implements ToolInterface {

	/** What it reads, in the words the owner sees on the screen. */
	abstract public function reads(): string;

	public function is_available(): bool {
		return true;
	}

	public function requires_confirmation(): bool {
		return false;
	}

	public function is_read_only(): bool {
		return true;
	}

	public function is_destructive(): bool {
		return false;
	}

	public function is_idempotent(): bool {
		return true;
	}

	public function is_open_world(): bool {
		return false;
	}
}
