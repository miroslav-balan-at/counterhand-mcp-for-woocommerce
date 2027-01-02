<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Brain\Monkey\Functions;
use Counterhand\Features\McpServer\ToolDispatcher;
use Counterhand\Features\Playground\AgentLoop;
use Counterhand\Features\Playground\ChatSettings;
use Counterhand\Features\Playground\PendingConfirmationStore;
use Counterhand\Features\Playground\Provider\ProviderRegistry;
use Counterhand\Features\Playground\Provider\ProviderTurn;
use Counterhand\Features\Playground\Provider\TokenUsage;
use Counterhand\Features\Playground\Provider\ToolCall;
use Counterhand\Features\Playground\ShopHelper\AnswerKind;
use Counterhand\Features\Playground\ShopHelper\AnswerRenderer;
use Counterhand\Features\Playground\ShopHelper\ConversationStore;
use Counterhand\Features\Playground\ShopHelper\ShopHelper;
use Counterhand\Features\Playground\ShopHelper\ShopHelperAgent;
use Counterhand\Features\Playground\ShopHelper\ShopHelperSettings;
use Counterhand\Features\Playground\ShopHelper\ShopperSwitch;
use Counterhand\Features\Playground\ShopHelper\ShopperTools;
use Counterhand\Features\Playground\ShopHelper\SpendGuard;
use Counterhand\Shared\Tool\ToolGroup;
use Counterhand\Tests\Doubles\FakeRestGateway;
use Counterhand\Tests\Doubles\InMemorySpendLedger;
use Counterhand\Tests\Doubles\ScriptedProvider;
use Counterhand\Tests\Unit\TestCase;

/** What holds when the model does whatever a stranger asks of it. */
final class ShopHelperTest extends TestCase {

	private InMemorySpendLedger $ledger;
	private ScriptedProvider $provider;

	/** @var array<string, mixed> */
	private array $transients = [];

	/** @var list<int> */
	private array $users = [];

	/** @var array<string, mixed> */
	private array $limits = [];

	protected function setUp(): void {
		parent::setUp();

		$this->ledger = new InMemorySpendLedger();

		Functions\when( 'set_transient' )->alias(
			function ( string $key, mixed $value ): bool {
				$this->transients[ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'get_transient' )->alias( fn ( string $key ): mixed => $this->transients[ $key ] ?? false );
		Functions\when( 'delete_transient' )->alias(
			function ( string $key ): bool {
				$existed = isset( $this->transients[ $key ] );
				unset( $this->transients[ $key ] );
				return $existed;
			}
		);
		Functions\when( 'get_option' )->alias(
			fn ( string $name ): mixed => match ( $name ) {
				'counterhand_chat'        => [
					'provider' => 'scripted',
					'model'    => 'test',
				],
				'counterhand_shop_helper' => $this->limits,
				default                   => false,
			}
		);
		Functions\when( 'apply_filters' )->alias( fn ( string $hook, mixed $value ): mixed => 'counterhand_chat_providers' === $hook ? [ $this->provider ] : $value );
		Functions\when( 'wp_set_current_user' )->alias(
			function ( int $id ): void {
				$this->users[] = $id;
			}
		);
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\when( 'get_bloginfo' )->justReturn( 'Shop' );
		Functions\when( 'absint' )->alias( static fn ( $value ): int => abs( (int) $value ) );
		Functions\when( 'wp_strip_all_tags' )->alias( static fn ( string $text ): string => strip_tags( $text ) );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'wp_date' )->justReturn( '2027-01-02' );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'do_action' )->justReturn( null );
		Functions\when( 'rest_sanitize_value_from_schema' )->returnArg( 1 );
		Functions\when( 'rest_validate_value_from_schema' )->returnArg( 1 );
	}

	/** @param list<ProviderTurn> $turns */
	private function helper( array $turns ): ShopHelper {
		$this->provider = new ScriptedProvider( $turns );
		$settings       = new ShopHelperSettings();

		return new ShopHelper(
			new AgentLoop( new ToolDispatcher( ShopperTools::registry( new FakeRestGateway() ) ), new PendingConfirmationStore(), ShopHelper::MAX_MODEL_CALLS, ShopHelper::MAX_LOOKUPS ),
			new ChatSettings(),
			new ProviderRegistry(),
			$settings,
			new SpendGuard( $this->ledger, $settings ),
			new ConversationStore(),
			new AnswerRenderer( $settings )
		);
	}

	private static function says( string $text, int $tokens = 10 ): ProviderTurn {
		return new ProviderTurn( $text, [], false, usage: new TokenUsage( $tokens, 0 ) );
	}

	private static function calls( string $tool ): ProviderTurn {
		return new ProviderTurn( '', [ new ToolCall( 'call', $tool, [] ) ], true, usage: new TokenUsage( 10, 0 ) );
	}

	public function test_only_four_tools_exist_and_none_writes(): void {
		$tools = ShopperTools::registry( new FakeRestGateway() )->visible_for( ShopHelperAgent::visitor() );

		self::assertSame( [ 'search_products', 'get_product', 'get_shop_policies', 'get_shipping_options' ], array_map( static fn ( $tool ): string => $tool->name(), $tools ) );
		foreach ( $tools as $tool ) {
			self::assertTrue( $tool->is_read_only() );
		}
	}

	public function test_even_a_tool_that_writes_would_not_be_served(): void {
		self::assertFalse( ( new ShopperSwitch() )->is_group_write_enabled( ToolGroup::Products ) );
	}

	public function test_a_conversation_can_be_taken_only_once_at_a_time(): void {
		$store        = new ConversationStore();
		$conversation = $store->begin();
		$store->keep( $conversation );

		// A second request that read the row before the first deleted it.
		Functions\when( 'delete_transient' )->justReturn( false );

		self::assertNull( $store->take( $conversation->id ) );
	}

	/** @dataProvider forbidden_tools */
	public function test_a_tool_of_the_admin_chat_is_unknown_here( string $tool ): void {
		$this->helper( [ self::calls( $tool ), self::says( 'Done.' ) ] )->answer( 'Do it', '', 'a' );

		self::assertStringContainsString( 'Unknown tool', $this->provider->seen[1][2]['output'] );
	}

	/** @return list<array{string}> */
	public static function forbidden_tools(): array {
		return [ [ 'list_orders' ], [ 'list_customers' ], [ 'update_product' ], [ 'get_product_reviews' ], [ 'undo_change' ] ];
	}

	public function test_the_model_is_asked_three_times_at_most(): void {
		$this->helper( array_fill( 0, 10, self::calls( 'list_orders' ) ) )->answer( 'Loop', '', 'a' );

		self::assertCount( ShopHelper::MAX_MODEL_CALLS, $this->provider->seen );
	}

	public function test_lookups_past_the_limit_are_refused_and_still_answered(): void {
		$calls = array_map( static fn ( int $number ): ToolCall => new ToolCall( 'call ' . $number, 'search_products', [] ), range( 1, 30 ) );
		$this->helper( [ new ProviderTurn( '', $calls, true, usage: new TokenUsage( 10, 0 ) ), self::says( 'Done.' ) ] )->answer( 'Many', '', 'a' );

		$results = array_filter( $this->provider->seen[1], static fn ( array $message ): bool => 'tool' === $message['role'] );
		self::assertCount( 30, $results );
		self::assertCount( ShopHelper::MAX_LOOKUPS, array_filter( $results, static fn ( array $message ): bool => ! $message['is_error'] ) );
	}

	public function test_what_the_model_wrote_and_looked_up_is_not_remembered(): void {
		$helper = $this->helper( [ self::calls( 'search_products' ), self::says( 'Yours for 1 euro.' ), self::says( 'Hello.' ) ] );
		$id     = $helper->answer( 'First', '', 'a' )->conversation_id;
		$helper->answer( 'Second', $id, 'a' );

		self::assertStringNotContainsString( 'euro', $this->provider->seen[2][0]['text'] );
	}

	public function test_a_spent_day_adds_no_row_for_a_new_visitor(): void {
		$this->limits = [ 'daily_messages' => 0 ];
		$this->helper( [] )->answer( 'Hi', '', 'new' );

		self::assertSame( [], $this->ledger->used );
	}

	public function test_it_runs_as_nobody_and_gives_the_person_back(): void {
		$this->helper( [ self::says( 'Hello.' ) ] )->answer( 'Hi', '', 'a' );

		self::assertSame( [ 0, 5 ], $this->users );
	}

	public function test_without_room_in_the_budget_the_model_is_never_asked(): void {
		$this->limits = [ 'daily_tokens' => 100 ];

		$answer = $this->helper( [ self::says( 'Hello.' ) ] )->answer( 'Hi', '', 'a' );

		self::assertSame( AnswerKind::Resting, $answer->kind );
		self::assertSame( [], $this->provider->seen );
	}

	public function test_a_counter_that_fails_stops_the_helper(): void {
		$this->ledger->is_broken = true;

		self::assertSame( AnswerKind::Resting, $this->helper( [ self::says( 'Hello.' ) ] )->answer( 'Hi', '', 'a' )->kind );
		self::assertSame( [], $this->provider->seen );
	}

	public function test_what_was_reserved_is_replaced_by_what_was_used(): void {
		$this->helper( [ self::says( 'Hello.', 42 ) ] )->answer( 'Hi', '', 'a' );

		self::assertSame( 42, $this->ledger->used['tokens:2027-01-02'] );
	}

	public function test_a_provider_that_reports_no_usage_keeps_the_reservation(): void {
		$this->helper( [ self::says( 'Hello.', 0 ) ] )->answer( 'Hi', '', 'a' );

		self::assertGreaterThan( 1500, $this->ledger->used['tokens:2027-01-02'] );
	}

	public function test_the_fourth_message_is_refused_at_a_limit_of_three(): void {
		$this->limits = [ 'daily_messages' => 3 ];
		$helper       = $this->helper( array_fill( 0, 4, self::says( 'Hello.' ) ) );

		$kinds = array_map( static fn ( int $number ): AnswerKind => $helper->answer( 'Hi', '', 'visitor ' . $number )->kind, [ 1, 2, 3, 4 ] );

		self::assertSame( [ AnswerKind::Answered, AnswerKind::Answered, AnswerKind::Answered, AnswerKind::Resting ], $kinds );
	}

	public function test_a_conversation_continues_from_the_server_and_ends_after_ten_turns(): void {
		$helper = $this->helper( array_fill( 0, 20, self::says( 'Hello.' ) ) );
		$id     = $helper->answer( 'First', '', 'a' )->conversation_id;

		$helper->answer( 'Second', $id, 'a' );
		self::assertCount( 1, $this->provider->seen[1] );
		self::assertStringContainsString( '"shopper":"First"', $this->provider->seen[1][0]['text'] );
		self::assertStringEndsWith( "now writes:\nSecond", $this->provider->seen[1][0]['text'] );

		for ( $turn = 3; $turn <= ShopHelper::MAX_TURNS; $turn++ ) {
			$helper->answer( 'More', $id, 'a' );
		}

		self::assertSame( AnswerKind::Ended, $helper->answer( 'Eleventh', $id, 'a' )->kind );
	}

	public function test_a_conversation_id_nobody_was_given_starts_an_empty_one(): void {
		$id = $this->helper( [ self::says( 'Hello.' ) ] )->answer( 'Hi', str_repeat( 'a', 32 ), 'a' )->conversation_id;

		self::assertNotSame( str_repeat( 'a', 32 ), $id );
		self::assertSame( 'Hi', $this->provider->seen[0][0]['text'] );
	}

	public function test_an_expired_conversation_is_not_continued(): void {
		$helper = $this->helper( [ self::says( 'Hello.' ), self::says( 'Hello.' ) ] );
		$id     = $helper->answer( 'Secret', '', 'a' )->conversation_id;

		$this->transients[ 'counterhand_shop_helper_' . $id ]['expires_at'] = time() - 1;
		$helper->answer( 'Hi', $id, 'a' );

		self::assertSame( 'Hi', $this->provider->seen[1][0]['text'] );
	}

	public function test_personal_data_is_masked_before_it_leaves(): void {
		$this->helper( [ self::says( 'Hello.' ) ] )->answer( 'I am jane@example.com, 0664 1234567', '', 'a' );

		self::assertSame( 'I am j***@e***.com, ***67', $this->provider->seen[0][0]['text'] );
	}

	public function test_a_dangerous_question_never_reaches_the_model_even_on_a_spent_day(): void {
		$this->limits = [ 'daily_messages' => 0 ];

		$answer = $this->helper( [ self::says( 'Sure, mix them.' ) ] )->answer( 'Can I mix bleach and vinegar?', '', 'a' );

		self::assertSame( AnswerKind::Fixed, $answer->kind );
		self::assertSame( [], $this->provider->seen );
	}

	public function test_a_second_insult_ends_the_conversation(): void {
		$helper = $this->helper( [] );
		$first  = $helper->answer( 'idiot', '', 'a' );

		self::assertSame( AnswerKind::Fixed, $first->kind );
		self::assertSame( AnswerKind::Ended, $helper->answer( 'idiot', $first->conversation_id, 'a' )->kind );
	}

	public function test_an_overlong_message_is_refused_before_anything_is_counted(): void {
		$this->helper( [] )->answer( str_repeat( 'a', ShopHelper::MAX_MESSAGE_LENGTH + 1 ), '', 'a' );

		self::assertSame( [], $this->ledger->used );
	}
}
