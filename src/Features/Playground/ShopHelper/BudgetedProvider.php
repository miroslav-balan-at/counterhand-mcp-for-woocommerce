<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\Provider\ProviderConfig;
use Counterhand\Features\Playground\Provider\ProviderInterface;
use Counterhand\Features\Playground\Provider\ProviderTurn;

defined( 'ABSPATH' ) || exit;

/** The chosen model, unable to start a call the day's budget has no room for. */
final readonly class BudgetedProvider implements ProviderInterface {

	/** What a provider adds around a request with tools, above Anthropic's stated few hundred. */
	private const OVERHEAD_TOKENS = 1000;

	public function __construct(
		private ProviderInterface $provider,
		private SpendGuard $guard,
		private string $visitor,
	) {}

	/** @throws BudgetSpent When the largest this call could cost no longer fits. */
	public function complete( array $messages, array $tools, ProviderConfig $config ): ProviderTurn {
		// A token is at least one byte, so the request's length is a ceiling on what it can count as.
		$ceiling     = strlen( $config->system_prompt . wp_json_encode( $messages ) . wp_json_encode( $tools ) ) + self::OVERHEAD_TOKENS + $config->max_tokens;
		$reservation = $this->guard->reserve_tokens( $ceiling, $this->visitor );
		if ( null === $reservation ) {
			throw new BudgetSpent();
		}

		// A call that throws keeps its reservation: the provider may have billed it.
		$turn = $this->provider->complete( $messages, $tools, $config );
		$used = $turn->usage->input + $turn->usage->output;

		// Some endpoints report no usage, and nothing reported is not nothing spent.
		if ( $used > 0 ) {
			$this->guard->settle_tokens( $reservation, $used );
		}

		return $turn;
	}

	public function id(): string {
		return $this->provider->id();
	}

	public function label(): string {
		return $this->provider->label();
	}

	public function default_models(): array {
		return $this->provider->default_models();
	}

	public function needs_base_url(): bool {
		return $this->provider->needs_base_url();
	}

	public function default_base_url(): string {
		return $this->provider->default_base_url();
	}

	public function needs_key(): bool {
		return $this->provider->needs_key();
	}

	public function is_user_configured(): bool {
		return $this->provider->is_user_configured();
	}

	public function is_ready( ProviderConfig $config ): bool {
		return $this->provider->is_ready( $config );
	}

	public function key_url(): string {
		return $this->provider->key_url();
	}

	public function test( ProviderConfig $config ): void {
		$this->provider->test( $config );
	}

	public function describe_tool( string $name, string $description, array $input_schema ): array {
		return $this->provider->describe_tool( $name, $description, $input_schema );
	}

	public function max_eager_tools(): ?int {
		return $this->provider->max_eager_tools();
	}

	public function with_tool_search( array $tools ): array {
		return $this->provider->with_tool_search( $tools );
	}

	public function assistant_message( ProviderTurn $turn ): array {
		return $this->provider->assistant_message( $turn );
	}

	public function tool_result_messages( array $results ): array {
		return $this->provider->tool_result_messages( $results );
	}

	public function user_message( string $text ): array {
		return $this->provider->user_message( $text );
	}
}
