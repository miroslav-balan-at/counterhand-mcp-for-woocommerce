<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\Provider;

use Brain\Monkey\Functions;
use Counterhand\Features\Playground\Provider\AnthropicProvider;
use Counterhand\Features\Playground\Provider\OpenAiCompatibleProvider;
use Counterhand\Features\Playground\Provider\ProviderConfig;
use Counterhand\Features\Playground\Provider\ProviderInterface;
use Counterhand\Tests\Unit\TestCase;

final class ProviderTimeoutTest extends TestCase {

	/** @dataProvider waits */
	public function test_a_request_waits_as_long_as_it_was_told( ProviderInterface $provider, ?int $timeout, int $expected ): void {
		$waited = 0;
		Functions\when( 'untrailingslashit' )->returnArg();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{}' );
		Functions\when( 'wp_remote_post' )->alias(
			static function ( string $url, array $request ) use ( &$waited ): array {
				$waited = $request['timeout'];
				return [];
			}
		);

		$provider->complete( [], [], new ProviderConfig( api_key: 'key', model: 'm', base_url: '', system_prompt: '', timeout: $timeout ) );

		self::assertSame( $expected, $waited );
	}

	/** @return list<array{ProviderInterface, int|null, int}> */
	public static function waits(): array {
		return [
			[ new AnthropicProvider(), 20, 20 ],
			[ new AnthropicProvider(), null, 120 ],
			[ OpenAiCompatibleProvider::openai(), 20, 20 ],
			[ OpenAiCompatibleProvider::openai(), null, 120 ],
		];
	}
}
