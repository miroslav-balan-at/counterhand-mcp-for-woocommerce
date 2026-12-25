<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\McpServer;

use Brain\Monkey\Functions;
use Counterhand\Features\McpServer\DispatchStatus;
use Counterhand\Features\McpServer\ToolDispatcher;
use Counterhand\Features\McpServer\ToolRegistry;
use Counterhand\Features\Settings\PluginSettings;
use Counterhand\Features\Tokens\Domain\ApiScope;
use Counterhand\Features\WooCommerceTools\Application\BatchTool;
use Counterhand\Features\WooCommerceTools\Domain\BatchDescriptor;
use Counterhand\Features\WooCommerceTools\Domain\ToolName;
use Counterhand\Features\WooCommerceTools\Infrastructure\BatchWrites;
use Counterhand\Shared\Exception\ToolCallException;
use Counterhand\Shared\Tool\ToolGroup;
use Counterhand\Tests\Doubles\AgentFactory;
use Counterhand\Tests\Doubles\StubTool;
use Counterhand\Tests\Unit\TestCase;

/**
 * A batch is only safe because each item is an ordinary call of its item tool: the
 * same validation, confirmation and audit as alone, and nothing written when one is wrong.
 */
final class BatchDispatchTest extends TestCase {

	private const ITEM_SCHEMA = [
		'type'       => 'object',
		'properties' => [
			'id'    => [ 'type' => 'integer' ],
			'price' => [ 'type' => 'string' ],
		],
	];

	private object $deferrer;

	private BatchWrites $writes;

	protected function setUp(): void {
		parent::setUp();

		$this->deferrer = new class() {
			/** @var list<string> */
			public array $calls = [];

			public function start_deferring(): void {
				$this->calls[] = 'start';
			}

			public function stop_deferring(): void {
				$this->calls[] = 'stop';
			}
		};
		$this->writes   = new BatchWrites( fn (): object => $this->deferrer );
	}

	/** @return array{0: ToolDispatcher, 1: StubTool} */
	private function dispatcher( bool $confirms = false, ?\Throwable $throws = null ): array {
		Functions\when( 'get_option' )->justReturn( [ 'products_read' => true ] );
		Functions\when( 'did_action' )->justReturn( 1 );
		Functions\when( 'rest_sanitize_value_from_schema' )->returnArg( 1 );
		Functions\when( 'rest_validate_value_from_schema' )->justReturn( true );

		$item     = new StubTool( 'update_thing', ApiScope::ProductsRead, ToolGroup::Products, self::ITEM_SCHEMA, $throws, confirms: $confirms );
		$registry = new ToolRegistry( new PluginSettings() );
		$registry->add( $item );
		$registry->add( new BatchTool( new BatchDescriptor( ToolName::from( 'batch_update_things' ), post_parameters: [ 'id' ] ), $item, 'things', $this->writes ) );

		return [ new ToolDispatcher( $registry ), $item ];
	}

	/** @param array<string, mixed> $arguments */
	private static function call( ToolDispatcher $dispatcher, array $arguments ): \Counterhand\Features\McpServer\DispatchOutcome {
		return $dispatcher->dispatch( 'batch_update_things', $arguments, AgentFactory::with_scopes( [ 'products:read' ] ) );
	}

	public function test_each_item_is_one_call_of_the_item_tool_and_reported_as_saved(): void {
		[ $dispatcher, $item ] = $this->dispatcher();

		$outcome = self::call(
			$dispatcher,
			[
				'items' => [
					[
						'id'    => 1,
						'price' => '5',
					],
					[
						'id'    => 2,
						'price' => '6',
					],
				],
			]
		);

		$this->assertSame( DispatchStatus::Succeeded, $outcome->status );
		$this->assertSame( 2, $item->calls );
		$this->assertSame(
			[
				'id'    => 2,
				'price' => '6',
			],
			$item->received
		);
		$this->assertSame( 2, $outcome->data['succeeded'] );
		$this->assertSame( [ 0, 1 ], array_column( $outcome->data['results'], 'index' ) );
		$this->assertSame( [ true, true ], array_column( $outcome->data['results'], 'saved' ) );
	}

	public function test_one_invalid_item_means_nothing_is_saved(): void {
		[ $dispatcher, $item ] = $this->dispatcher();

		$outcome = self::call( $dispatcher, [ 'items' => [ [ 'id' => 1 ], [ 'id' => [ 'not', 'an', 'id' ] ] ] ] );

		$this->assertSame( DispatchStatus::Failed, $outcome->status );
		$this->assertStringContainsString( '[1]', $outcome->message );
		$this->assertSame( 0, $item->calls );
	}

	public function test_more_items_than_allowed_are_refused_before_any_is_saved(): void {
		[ $dispatcher, $item ] = $this->dispatcher();

		$outcome = self::call( $dispatcher, [ 'items' => array_fill( 0, 26, [ 'id' => 1 ] ) ] );

		$this->assertSame( DispatchStatus::Failed, $outcome->status );
		$this->assertSame( 0, $item->calls );
	}

	public function test_a_gated_item_tool_makes_the_whole_list_wait_for_one_confirmation(): void {
		[ $dispatcher, $item ] = $this->dispatcher( confirms: true );

		$refused = self::call( $dispatcher, [ 'items' => [ [ 'id' => 1 ], [ 'id' => 2 ] ] ] );

		$this->assertSame( DispatchStatus::Failed, $refused->status );
		$this->assertStringContainsString( 'confirm', $refused->message );
		$this->assertSame( 0, $item->calls );

		self::call(
			$dispatcher,
			[
				'items'   => [ [ 'id' => 1 ], [ 'id' => 2 ] ],
				'confirm' => true,
			]
		);

		$this->assertSame( 2, $item->calls );
		$this->assertSame( [ 'id' => 2 ], $item->received, 'confirm stays with the pipeline' );
	}

	public function test_a_confirm_inside_an_item_confirms_nothing(): void {
		[ $dispatcher, $item ] = $this->dispatcher( confirms: true );

		$outcome = self::call(
			$dispatcher,
			[
				'items' => [
					[
						'id'      => 1,
						'confirm' => true,
					],
				],
			]
		);

		$this->assertSame( DispatchStatus::Failed, $outcome->status );
		$this->assertSame( 0, $item->calls );
	}

	public function test_an_item_the_store_refuses_does_not_stop_the_others_and_is_named(): void {
		[ $dispatcher, $item ] = $this->dispatcher( throws: new ToolCallException( 'Refused by the store.' ) );

		$outcome = self::call( $dispatcher, [ 'items' => [ [ 'id' => 1 ], [ 'id' => 2 ] ] ] );

		$this->assertSame( DispatchStatus::Succeeded, $outcome->status );
		$this->assertSame( 2, $item->calls );
		$this->assertSame( 2, $outcome->data['failed'] );
		$this->assertSame( [ false, false ], array_column( $outcome->data['results'], 'saved' ) );
		$this->assertSame( 'Refused by the store.', $outcome->data['results'][0]['error'] );
	}

	/**
	 * The chat decides whether to pause from needs_confirmation() on the raw call. A list
	 * sent as text once read there as empty, while the pipeline decoded it and let the
	 * model's own confirm through.
	 */
	public function test_a_list_sent_as_text_is_gated_and_run_like_the_list_itself(): void {
		[ $dispatcher, $item ] = $this->dispatcher( confirms: true );
		$batch                 = $dispatcher->resolve_for( AgentFactory::with_scopes( [ 'products:read' ] ), 'batch_update_things' );
		$text                  = (string) json_encode( [ [ 'id' => 1 ], [ 'id' => 2 ] ] );

		$this->assertTrue( $dispatcher->needs_confirmation( $batch, [ 'items' => $text ] ) );

		$refused = self::call( $dispatcher, [ 'items' => $text ] );
		$this->assertSame( DispatchStatus::Failed, $refused->status );
		$this->assertSame( 0, $item->calls );

		self::call(
			$dispatcher,
			[
				'items'   => $text,
				'confirm' => true,
			]
		);
		$this->assertSame( 2, $item->calls );
	}

	/** @dataProvider unreadable_lists */
	public function test_a_list_that_cannot_be_read_asks_first_and_saves_nothing( mixed $items ): void {
		[ $dispatcher, $item ] = $this->dispatcher( confirms: true );
		$batch                 = $dispatcher->resolve_for( AgentFactory::with_scopes( [ 'products:read' ] ), 'batch_update_things' );

		$this->assertTrue( $dispatcher->needs_confirmation( $batch, [ 'items' => $items ] ), 'fails closed' );

		$outcome = self::call(
			$dispatcher,
			[
				'items'   => $items,
				'confirm' => true,
			]
		);
		$this->assertSame( DispatchStatus::Failed, $outcome->status );
		$this->assertSame( 0, $item->calls );
	}

	/** @return iterable<string, array{mixed}> */
	public static function unreadable_lists(): iterable {
		yield 'a number' => [ 5 ];
		yield 'broken text' => [ '[{"id":1' ];
		yield 'an object, not a list' => [ [ 'id' => 1 ] ];
		yield 'a list holding a scalar' => [ [ [ 'id' => 1 ], 7 ] ];
	}

	/** @dataProvider previews_not_sent_as_true */
	public function test_a_preview_in_any_spelling_is_never_a_write( array $arguments ): void {
		[ $dispatcher, $item ] = $this->dispatcher();

		self::call(
			$dispatcher,
			[
				'items' => [ [ 'id' => 1 ] ],
				...$arguments,
			]
		);

		$this->assertSame( 0, $item->calls, 'the stub item tool has no preview, so a dry run must be refused, not written' );
	}

	/** @return iterable<string, array{array<string, mixed>}> */
	public static function previews_not_sent_as_true(): iterable {
		yield 'as text' => [ [ 'preview' => 'true' ] ];
		yield 'as a number' => [ [ 'preview' => 1 ] ];
	}

	public function test_a_preview_inside_an_item_refuses_the_whole_call(): void {
		[ $dispatcher, $item ] = $this->dispatcher();

		$outcome = self::call(
			$dispatcher,
			[
				'items' => [
					[ 'id' => 1 ],
					[
						'id'      => 2,
						'preview' => true,
					],
				],
			]
		);

		$this->assertSame( DispatchStatus::Failed, $outcome->status );
		$this->assertStringContainsString( 'preview', $outcome->message );
		$this->assertSame( 0, $item->calls );
	}

	public function test_the_records_are_read_once_and_the_store_clears_its_caches_once_for_the_whole_list(): void {
		Functions\expect( '_prime_post_caches' )->once()->with( [ 1, 2 ], true, true );
		[ $dispatcher, $item ] = $this->dispatcher();

		self::call( $dispatcher, [ 'items' => [ [ 'id' => 1 ], [ 'id' => '2' ], [ 'id' => 1 ] ] ] );

		$this->assertSame( 3, $item->calls );
		$this->assertSame( [ 'start', 'stop' ], $this->deferrer->calls );
	}

	public function test_the_store_clears_its_caches_even_when_the_run_fails(): void {
		try {
			$this->writes->run( [], static fn () => throw new \RuntimeException( 'failed' ) );
			$this->fail( 'The failure should reach the caller.' );
		} catch ( \RuntimeException ) {
			$this->assertSame( [ 'start', 'stop' ], $this->deferrer->calls );
		}
	}

	public function test_without_the_stores_deferral_the_items_still_run(): void {
		foreach ( [ null, new \stdClass() ] as $missing ) {
			$this->assertSame( 'ran', ( new BatchWrites( static fn (): ?object => $missing ) )->run( [], static fn (): string => 'ran' ) );
		}
	}

	public function test_the_batch_publishes_the_item_tools_arguments_and_its_gate(): void {
		[ $dispatcher ] = $this->dispatcher( confirms: true );

		$tool   = $dispatcher->resolve_for( AgentFactory::with_scopes( [ 'products:read' ] ), 'batch_update_things' );
		$schema = $dispatcher->published_schema( $tool );

		$this->assertSame( self::ITEM_SCHEMA['properties'], $schema['properties']['items']['items']['properties'] );
		$this->assertSame( 25, $schema['properties']['items']['maxItems'] );
		$this->assertContains( 'confirm', $schema['required'] );
	}
}
