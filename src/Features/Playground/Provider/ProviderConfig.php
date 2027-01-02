<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Per-request provider settings: credentials, model, endpoint.
 */
final readonly class ProviderConfig {

	public function __construct(
		public string $api_key,
		public string $model,
		public string $base_url,
		public string $system_prompt,
		public int $max_tokens = 8192,
		/** Whether a provider that leaves the answer's length to the model must send max_tokens too. */
		public bool $caps_answer = false,
		/** Seconds to wait for one answer. Null leaves it to the provider's adapter. */
		public ?int $timeout = null,
	) {}
}
