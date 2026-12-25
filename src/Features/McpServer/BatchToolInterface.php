<?php

declare( strict_types=1 );

namespace Counterhand\Features\McpServer;

use Counterhand\Shared\Tool\ToolInterface;

defined( 'ABSPATH' ) || exit;

/**
 * A tool that makes one call of another tool per item. The dispatcher runs every item as
 * that call, so validation, policies, confirmation, preview, undo and the audit hook hold
 * for each one exactly as they do alone. WooCommerce's own /batch routes skip all of them.
 */
interface BatchToolInterface {

	public const ITEMS = 'items';

	public function item_tool(): ToolInterface;

	public function maximum_items(): int;

	/**
	 * Runs the items' calls, letting the store do once what it would otherwise repeat for
	 * every write, such as reading the records or clearing its caches.
	 *
	 * @template T
	 * @param  list<array<string, mixed>> $items
	 * @param  callable(): T              $run
	 * @return T
	 */
	public function run_together( array $items, callable $run ): mixed;
}
