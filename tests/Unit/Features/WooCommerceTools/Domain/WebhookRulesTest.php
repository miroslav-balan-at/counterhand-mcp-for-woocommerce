<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\WooCommerceTools\Domain;

use Brain\Monkey\Functions;
use Counterhand\Features\WooCommerceTools\Domain\WebhookDestinationRedaction;
use Counterhand\Features\WooCommerceTools\Domain\WebhookStatusPolicy;
use Counterhand\Tests\Unit\TestCase;

/**
 * An app may only reduce where the store's data goes, and never learns the address
 * that would let it post as the store's receiver.
 */
final class WebhookRulesTest extends TestCase {

	/** @dataProvider stopping */
	public function test_stopping_or_renaming_a_webhook_is_allowed( array $arguments ): void {
		$this->assertTrue( ( new WebhookStatusPolicy() )->verdict( $arguments )->allowed );
	}

	/** @return iterable<string, array{array<string, mixed>}> */
	public static function stopping(): iterable {
		yield 'paused' => [ [ 'status' => 'paused' ] ];
		yield 'disabled' => [ [ 'status' => 'disabled' ] ];
		yield 'a rename only' => [ [ 'name' => 'Old ERP feed' ] ];
	}

	/** @dataProvider resuming */
	public function test_resuming_a_webhook_is_refused_however_it_is_spelled( string $status ): void {
		$verdict = ( new WebhookStatusPolicy() )->verdict( [ 'status' => $status ] );

		$this->assertFalse( $verdict->allowed );
		$this->assertStringContainsString( 'WooCommerce > Settings > Advanced > Webhooks', $verdict->reason );
	}

	/** @return iterable<string, array{string}> */
	public static function resuming(): iterable {
		yield 'lower case' => [ 'active' ];
		yield 'capitalised' => [ 'Active' ];
		yield 'padded' => [ ' active ' ];
	}

	public function test_only_the_receiving_site_is_shown(): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		$record = ( new WebhookDestinationRedaction() )->redact(
			[
				'id'           => 7,
				'delivery_url' => 'https://hooks.zapier.com/hooks/catch/123/abcdef/?token=secret',
			]
		);

		$this->assertSame(
			[
				'id'          => 7,
				'delivers_to' => 'https://*.zapier.com',
			],
			$record
		);
	}

	public function test_a_port_is_part_of_the_site_and_credentials_in_the_address_are_not(): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		$record = ( new WebhookDestinationRedaction() )->redact( [ 'delivery_url' => 'http://user:pass@erp.example:8080/feed' ] );

		$this->assertSame( [ 'delivers_to' => 'http://erp.example:8080' ], $record );
	}

	/** @dataProvider hosts */
	public function test_nothing_below_the_registrable_domain_is_shown( string $address, string $shown ): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );

		$this->assertSame( $shown, ( new WebhookDestinationRedaction() )->redact( [ 'delivery_url' => $address ] )['delivers_to'] );
	}

	/** @return iterable<string, array{string, string}> */
	public static function hosts(): iterable {
		yield 'a token as the subdomain' => [ 'https://eo1a2b3c4d5e.m.pipedream.net/', 'https://*.pipedream.net' ];
		yield 'a country domain with a shared second level' => [ 'https://erp.shop.example.co.uk/in', 'https://*.example.co.uk' ];
		yield 'a bare domain' => [ 'https://example.at/hook', 'https://example.at' ];
		yield 'an IP address' => [ 'https://203.0.113.9/hook', 'https://203.0.113.9' ];
	}

	public function test_a_record_without_an_address_is_left_alone(): void {
		$this->assertSame( [ 'id' => 3 ], ( new WebhookDestinationRedaction() )->redact( [ 'id' => 3 ] ) );
	}
}
