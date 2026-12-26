<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\WooCommerceTools\Application;

use Counterhand\Features\WooCommerceTools\Application\ToolFactory;
use Counterhand\Features\WooCommerceTools\Descriptors\StaticDescriptorCatalog;
use Counterhand\Features\WooCommerceTools\Domain\MetaKeyPolicy;
use Counterhand\Features\WooCommerceTools\Infrastructure\RouteCatalog;
use Counterhand\Features\WooCommerceTools\Infrastructure\RoutePermissionProbe;
use Counterhand\Features\WooCommerceTools\Infrastructure\SchemaProvider;
use Counterhand\Tests\Doubles\FakeRestGateway;
use Counterhand\Tests\Unit\TestCase;
use Brain\Monkey\Functions;

/**
 * Descriptions are assembled from a sentence per operation, the resource's noun
 * and a hint, and counterhand.app prints them word for word. Each joint went
 * wrong once: a result key read as a noun, "a order", and a hint repeating the
 * sentence before it.
 */
final class ToolDescriptionWordingTest extends TestCase {

	/** @return array<string, string> */
	private function descriptions(): array {
		Functions\when( 'apply_filters' )->returnArg( 2 );

		$catalog = new RouteCatalog();
		$factory = new ToolFactory( new FakeRestGateway(), $catalog, new RoutePermissionProbe( $catalog ), new SchemaProvider( $catalog ), new MetaKeyPolicy( 'wp_' ) );

		$descriptions = [];

		foreach ( [ ...$factory->tools( new StaticDescriptorCatalog() ), ...$factory->multilingual_tools() ] as $tool ) {
			$descriptions[ $tool->name() ] = $tool->description();
		}

		return $descriptions;
	}

	public function test_no_description_names_a_resource_by_its_key(): void {
		foreach ( $this->descriptions() as $name => $description ) {
			$this->assertDoesNotMatchRegularExpression( '/^(List|Fetch one|Create an?|Update an existing|Delete an?) [a-z]+_[a-z_]+/', $description, $name );
		}
	}

	public function test_no_description_puts_a_before_a_vowel(): void {
		foreach ( $this->descriptions() as $name => $description ) {
			$this->assertDoesNotMatchRegularExpression( '/\ba [aeio]/', $description, $name );
		}
	}

	public function test_no_description_says_the_same_sentence_twice(): void {
		foreach ( $this->descriptions() as $name => $description ) {
			$sentences = array_map( 'trim', preg_split( '/(?<=\.)\s+/', $description ) ?: [] );

			$this->assertSame( array_unique( $sentences ), $sentences, $name );
		}
	}
}
