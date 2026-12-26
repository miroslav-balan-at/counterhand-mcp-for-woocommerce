<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Shared;

use Brain\Monkey\Functions;
use Counterhand\Shared\DailyEvent;
use Counterhand\Tests\Unit\TestCase;

final class DailyEventTest extends TestCase {

	/** @var list<string> */
	private array $scheduled = [];

	/** @var list<string> */
	private array $waiting = [];

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_schedule_event' )->alias( fn ( int $time, string $recurrence, string $hook ) => $this->scheduled[] = $recurrence . ' ' . $hook );
		Functions\when( 'add_action' )->alias( fn ( string $hook ) => $this->waiting[] = $hook );
	}

	public function test_before_init_it_waits_for_init_instead_of_reading_the_schedules(): void {
		Functions\when( 'did_action' )->justReturn( 0 );

		DailyEvent::keep_scheduled( 'counterhand_purge' );

		$this->assertSame( [], $this->scheduled );
		$this->assertSame( [ 'init' ], $this->waiting );
	}

	public function test_after_init_a_missing_event_is_scheduled_at_once(): void {
		Functions\when( 'did_action' )->justReturn( 1 );
		Functions\when( 'wp_next_scheduled' )->justReturn( false );

		DailyEvent::keep_scheduled( 'counterhand_purge' );

		$this->assertSame( [ 'daily counterhand_purge' ], $this->scheduled );
		$this->assertSame( [], $this->waiting );
	}

	public function test_an_event_already_scheduled_is_left_alone(): void {
		Functions\when( 'did_action' )->justReturn( 1 );
		Functions\when( 'wp_next_scheduled' )->justReturn( 1767225600 );

		DailyEvent::keep_scheduled( 'counterhand_purge' );

		$this->assertSame( [], $this->scheduled );
	}
}
