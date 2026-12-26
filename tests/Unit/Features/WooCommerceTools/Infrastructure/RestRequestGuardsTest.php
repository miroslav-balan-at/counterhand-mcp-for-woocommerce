<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\WooCommerceTools\Infrastructure;

use Counterhand\Features\WooCommerceTools\Descriptors\AcfDescriptors;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestRequestGuards;
use Brain\Monkey\Filters;
use Counterhand\Features\WooCommerceTools\Descriptors\WpmlDescriptors;
use Counterhand\Tests\Unit\TestCase;

final class RestRequestGuardsTest extends TestCase {

	public function test_password_fields_are_dropped_and_the_rest_kept(): void {
		$fields = ( new RestRequestGuards() )->without_passwords(
			[
				[
					'name' => 'care_notes',
					'type' => 'text',
				],
				[
					'name' => 'api_secret',
					'type' => 'password',
				],
			]
		);

		$this->assertSame( [ 'care_notes' ], array_column( $fields, 'name' ) );
	}

	/** A group writes its sub-fields one by one, so the top-level filter never sees them. */
	public function test_writing_a_password_field_is_skipped_and_anything_else_is_not(): void {
		$guards = new RestRequestGuards();

		$this->assertTrue( $guards->keep_stored_password( null, 'changed', 5, [ 'type' => 'password' ] ) );
		$this->assertNull( $guards->keep_stored_password( null, 'changed', 5, [ 'type' => 'text' ] ) );
	}

	public function test_every_acf_operation_forces_the_marker(): void {
		foreach ( ( new AcfDescriptors() )->resources() as $resource ) {
			foreach ( $resource->operations as $operation ) {
				$this->assertArrayHasKey( RestRequestGuards::WITHHOLD_PASSWORDS, $operation->forced_params, $operation->name->value );
			}
		}
	}

	public function test_only_unfiltered_html_is_denied(): void {
		$guards = new RestRequestGuards();

		$this->assertSame( [ 'do_not_allow' ], $guards->deny_unfiltered_html( [ 'unfiltered_html' ], 'unfiltered_html' ) );
		$this->assertSame( [ 'edit_posts' ], $guards->deny_unfiltered_html( [ 'edit_posts' ], 'edit_posts' ) );
	}

	public function test_every_write_to_contact_forms_and_custom_fields_loses_unfiltered_html(): void {
		$providers = [ new AcfDescriptors(), new \Counterhand\Features\WooCommerceTools\Descriptors\ContactForm7Descriptors() ];

		foreach ( $providers as $provider ) {
			foreach ( $provider->resources() as $resource ) {
				foreach ( $resource->operations as $operation ) {
					if ( \Counterhand\Features\WooCommerceTools\Domain\Operation::UpdateItem === $operation->operation || \Counterhand\Features\WooCommerceTools\Domain\Operation::CreateItem === $operation->operation ) {
						$this->assertArrayHasKey( RestRequestGuards::NO_UNFILTERED_HTML, $operation->forced_params, $operation->name->value );
					}
				}
			}
		}
	}

	/** Multilingual answered with the term's own id, or its translation's, for every language. */
	public function test_term_translations_name_each_language_s_term_id_not_its_taxonomy_id(): void {
		Filters\expectApplied( 'wpml_element_trid' )->with( null, 31, 'tax_product_cat' )->andReturn( 9040 );
		Filters\expectApplied( 'wpml_get_element_translations' )->with( null, 9040, 'tax_product_cat' )->andReturn(
			[
				'en' => (object) [ 'element_id' => '31', 'term_id' => '30' ],
				'de' => (object) [ 'element_id' => '33', 'term_id' => '32' ],
			]
		);
		$response = new \WP_REST_Response(
			[
				'id'           => 30,
				'translations' => [ 'en' => 32, 'de' => 32 ],
			]
		);

		( new RestRequestGuards() )->term_translation_ids( $response, (object) [ 'term_taxonomy_id' => 31, 'taxonomy' => 'product_cat' ] );

		$this->assertSame( [ 'en' => 30, 'de' => 32 ], $response->get_data()['translations'] );
	}

	public function test_a_term_with_no_recorded_language_keeps_its_empty_translations(): void {
		$response = new \WP_REST_Response( [ 'translations' => [] ] );

		( new RestRequestGuards() )->term_translation_ids( $response, (object) [ 'term_taxonomy_id' => 31, 'taxonomy' => 'product_cat' ] );

		$this->assertSame( [], $response->get_data()['translations'] );
	}

	public function test_every_wpml_term_operation_forces_the_marker(): void {
		foreach ( ( new WpmlDescriptors() )->resources() as $resource ) {
			if ( ! str_ends_with( $resource->id, '_categories' ) && ! str_ends_with( $resource->id, '_tags' ) && ! str_ends_with( $resource->id, '_terms' ) ) {
				continue;
			}

			foreach ( $resource->operations as $operation ) {
				$this->assertArrayHasKey( RestRequestGuards::TERM_TRANSLATION_IDS, $operation->forced_params, $operation->name->value );
			}
		}
	}
}
