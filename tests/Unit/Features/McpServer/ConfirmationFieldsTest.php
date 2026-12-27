<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\McpServer;

use Counterhand\Features\McpServer\ConditionalConfirmationInterface;
use Counterhand\Features\McpServer\ConfirmationFields;
use Counterhand\Tests\Unit\TestCase;

final class ConfirmationFieldsTest extends TestCase {

	private function tool(): ConditionalConfirmationInterface {
		return new class() implements ConditionalConfirmationInterface {
			public function fields_needing_confirmation(): array {
				return [ 'regular_price', 'status' ];
			}

			public function values_asking_nothing(): array {
				return [ 'status' => [ 'draft', 'pending', 'private' ] ];
			}
		};
	}

	public function test_a_status_that_keeps_it_off_sale_asks_nothing(): void {
		self::assertFalse( ConfirmationFields::asks( $this->tool(), [ 'name' => 'Mug', 'status' => 'draft' ] ) );
		self::assertFalse( ConfirmationFields::asks( $this->tool(), [ 'status' => 'private' ] ) );
		self::assertFalse( ConfirmationFields::asks( $this->tool(), [ 'name' => 'Mug' ] ) );
	}

	public function test_publishing_or_scheduling_asks(): void {
		self::assertTrue( ConfirmationFields::asks( $this->tool(), [ 'status' => 'publish' ] ) );
		self::assertTrue( ConfirmationFields::asks( $this->tool(), [ 'status' => 'future' ] ) );
	}

	public function test_a_field_with_no_exceptions_asks_for_any_value_but_false(): void {
		self::assertTrue( ConfirmationFields::asks( $this->tool(), [ 'regular_price' => '', 'status' => 'draft' ] ) );
		self::assertFalse( ConfirmationFields::asks( $this->tool(), [ 'regular_price' => false ] ) );
	}

	public function test_a_value_of_another_type_is_not_mistaken_for_a_harmless_one(): void {
		self::assertTrue( ConfirmationFields::asks( $this->tool(), [ 'status' => [ 'draft' ] ] ) );
	}

	public function test_the_description_names_the_values_that_ask_nothing(): void {
		self::assertSame( 'regular_price or status other than draft, pending or private', ConfirmationFields::describe( $this->tool() ) );
	}
}
