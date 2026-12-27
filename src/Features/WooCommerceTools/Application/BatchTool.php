<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Application;

use Counterhand\Features\McpServer\BatchToolInterface;
use Counterhand\Features\McpServer\ConditionalConfirmationInterface;
use Counterhand\Features\McpServer\ConfirmationFields;
use Counterhand\Features\Tokens\Domain\ScopeGroupInterface;
use Counterhand\Features\Tokens\Domain\ScopeInterface;
use Counterhand\Features\WooCommerceTools\Domain\BatchDescriptor;
use Counterhand\Features\WooCommerceTools\Domain\Noun;
use Counterhand\Features\WooCommerceTools\Infrastructure\BatchWrites;
use Counterhand\Shared\Tool\ToolInterface;

defined( 'ABSPATH' ) || exit;

/**
 * One write applied to several records, each item being exactly the arguments of the
 * single-item tool. It has no execute() of its own: the dispatcher runs every item as
 * a call of that tool (BatchToolInterface).
 */
final readonly class BatchTool implements ToolInterface, BatchToolInterface, ConditionalConfirmationInterface {

	/** Keeps one person's approval readable, and the reply and the request's run time small. */
	private const MAXIMUM_ITEMS = 25;

	public function __construct(
		private BatchDescriptor $batch,
		private ToolInterface $item_tool,
		private string $plural,
		private BatchWrites $writes,
	) {}

	public function name(): string {
		return $this->batch->name->value;
	}

	public function run_together( array $items, callable $run ): mixed {
		$post_ids = [];

		foreach ( $items as $item ) {
			foreach ( $this->batch->post_parameters as $parameter ) {
				if ( is_int( $item[ $parameter ] ?? null ) || ( is_string( $item[ $parameter ] ?? null ) && ctype_digit( $item[ $parameter ] ) ) ) {
					$post_ids[] = (int) $item[ $parameter ];
				}
			}
		}

		return $this->writes->run( $post_ids, $run );
	}

	public function description(): string {
		return trim(
			sprintf(
				'Runs %1$s on up to %2$d %3$s in one call: each entry of items takes exactly the arguments %1$s takes. Every item is checked first, and if any is invalid nothing is saved. Then each is saved on its own, so one the store refuses does not stop the others: the result lists every item with saved true or false, and its change_id where undo history is kept. %4$s',
				$this->item_tool->name(),
				self::MAXIMUM_ITEMS,
				Noun::readable( $this->plural ),
				$this->confirmation_sentence()
			)
		);
	}

	private function confirmation_sentence(): string {
		if ( $this->item_tool->requires_confirmation() ) {
			return 'One confirmation covers the whole list: show the user every item before setting confirm.';
		}

		if ( [] === $this->fields_needing_confirmation() ) {
			return '';
		}

		return sprintf( 'When any item sends %s, one confirmation covers the whole list: show the user every item before setting confirm.', ConfirmationFields::describe( $this ) );
	}

	public function input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				self::ITEMS => [
					'type'        => 'array',
					'description' => sprintf( 'The %1$s to change, each as the arguments of one %2$s call.', Noun::readable( $this->plural ), $this->item_tool->name() ),
					'minItems'    => 1,
					'maxItems'    => self::MAXIMUM_ITEMS,
					'items'       => $this->item_tool->input_schema(),
				],
			],
			'required'             => [ self::ITEMS ],
			'additionalProperties' => false,
		];
	}

	public function item_tool(): ToolInterface {
		return $this->item_tool;
	}

	public function maximum_items(): int {
		return self::MAXIMUM_ITEMS;
	}

	public function fields_needing_confirmation(): array {
		return $this->item_tool instanceof ConditionalConfirmationInterface ? $this->item_tool->fields_needing_confirmation() : [];
	}

	public function values_asking_nothing(): array {
		return $this->item_tool instanceof ConditionalConfirmationInterface ? $this->item_tool->values_asking_nothing() : [];
	}

	public function required_scope(): ScopeInterface {
		return $this->item_tool->required_scope();
	}

	public function group(): ScopeGroupInterface {
		return $this->item_tool->group();
	}

	public function is_available(): bool {
		return $this->item_tool->is_available();
	}

	public function requires_confirmation(): bool {
		return $this->item_tool->requires_confirmation();
	}

	public function is_read_only(): bool {
		return false;
	}

	public function is_destructive(): bool {
		return $this->item_tool->is_destructive();
	}

	public function is_idempotent(): bool {
		return $this->item_tool->is_idempotent();
	}

	public function is_open_world(): bool {
		return $this->item_tool->is_open_world();
	}

	/**
	 * @throws \LogicException Always: reaching this means a caller skipped the pipeline.
	 */
	public function execute( array $arguments ): array {
		throw new \LogicException( 'A batch tool runs only through ToolDispatcher, which makes one call of its item tool per item.' );
	}
}
