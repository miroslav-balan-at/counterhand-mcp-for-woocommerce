<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\Provider;

use Brain\Monkey\Functions;
use Counterhand\Features\Playground\Provider\OpenAiCompatibleProvider;
use Counterhand\Features\Playground\Provider\ProviderConfig;
use Counterhand\Features\Playground\Provider\ProviderTurn;
use Counterhand\Tests\Unit\TestCase;

final class OpenAiCompatibleProviderTest extends TestCase {

	/** @var array<string, mixed> */
	private array $sent = [];

	/** @param array<string, int> $usage */
	private function complete( OpenAiCompatibleProvider $provider, array $usage, bool $caps_answer = false ): ProviderTurn {
		Functions\when( 'untrailingslashit' )->alias( static fn ( string $url ): string => rtrim( $url, '/' ) );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( (string) json_encode( [ 'usage' => $usage ] ) );
		Functions\when( 'wp_remote_post' )->alias(
			function ( string $url, array $request ): array {
				$this->sent = json_decode( $request['body'], true );
				return [];
			}
		);

		return $provider->complete( [], [], new ProviderConfig( api_key: 'key', model: 'm', base_url: '', system_prompt: 'Be brief.', max_tokens: 50, caps_answer: $caps_answer ) );
	}

	public function test_reasoning_only_the_total_counts_is_counted(): void {
		$usage = $this->complete(
			OpenAiCompatibleProvider::xai(),
			[
				'prompt_tokens'     => 32,
				'completion_tokens' => 9,
				'total_tokens'      => 135,
			]
		)->usage;

		self::assertSame( 135, $usage->input + $usage->output );
	}

	public function test_a_missing_total_leaves_the_counts_alone(): void {
		$usage = $this->complete(
			OpenAiCompatibleProvider::mistral(),
			[
				'prompt_tokens'     => 32,
				'completion_tokens' => 9,
			]
		)->usage;

		self::assertSame( 9, $usage->output );
	}

	public function test_the_answer_is_capped_only_when_asked_and_by_the_name_each_endpoint_knows(): void {
		$this->complete( OpenAiCompatibleProvider::openai(), [] );
		self::assertArrayNotHasKey( 'max_completion_tokens', $this->sent );

		$this->complete( OpenAiCompatibleProvider::openai(), [], true );
		self::assertSame( 50, $this->sent['max_completion_tokens'] );

		$this->complete( OpenAiCompatibleProvider::mistral(), [], true );
		self::assertSame( 50, $this->sent['max_tokens'] );
	}
}
