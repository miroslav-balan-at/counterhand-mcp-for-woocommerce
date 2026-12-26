<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\WooCommerceTools\Domain;

use Counterhand\Features\WooCommerceTools\Domain\Noun;
use Counterhand\Tests\Unit\TestCase;

final class NounTest extends TestCase {

	public function test_a_key_reads_as_words(): void {
		$this->assertSame( 'product categories', Noun::readable( 'product_categories' ) );
		$this->assertSame( 'product category', Noun::readable( 'product category' ) );
	}

	public function test_the_article_follows_the_sound(): void {
		$this->assertSame( 'an attribute term', Noun::with_article( 'attribute term' ) );
		$this->assertSame( 'an order', Noun::with_article( 'order' ) );
		$this->assertSame( 'an allergen', Noun::with_article( 'allergen' ) );
		$this->assertSame( 'a unit', Noun::with_article( 'unit' ) );
		$this->assertSame( 'a system tool', Noun::with_article( 'system_tool' ) );
	}
}
