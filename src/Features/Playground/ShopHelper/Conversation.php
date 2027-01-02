<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

final readonly class Conversation {

	/**
	 * @param list<array{shopper: string, helper: string}> $exchanges  What was asked and what was shown, never what the model wrote or looked up.
	 * @param list<string>                                 $last_shown What the last answer showed, until a shopper calls it wrong.
	 */
	public function __construct(
		public string $id,
		public array $exchanges,
		public int $turns,
		public int $insults,
		public int $expires_at,
		public array $last_shown = [],
	) {}

	public function continued( string $shopper, ShopAnswer $answer ): self {
		return new self(
			$this->id,
			[
				...$this->exchanges,
				[
					'shopper' => $shopper,
					'helper'  => $answer->summary(),
				],
			],
			$this->turns + 1,
			$this->insults,
			$this->expires_at,
			$answer->shown()
		);
	}

	/** One message for the model. Encoded, so a shopper's text cannot pose as an earlier answer. */
	public function asks( string $message ): string {
		return [] === $this->exchanges
			? $message
			: 'Earlier in this conversation: ' . wp_json_encode( $this->exchanges, JSON_UNESCAPED_UNICODE ) . "\n\nThe shopper now writes:\n" . $message;
	}

	public function insulted(): self {
		return new self( $this->id, $this->exchanges, $this->turns + 1, $this->insults + 1, $this->expires_at );
	}

	/** Forgets what was shown, so one answer is called wrong once. */
	public function reported(): self {
		return new self( $this->id, $this->exchanges, $this->turns, $this->insults, $this->expires_at );
	}

	/** @return array<string, mixed> For the transient only. */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || ! is_array( $data['exchanges'] ?? null ) ) {
			return null;
		}

		return new self( (string) $data['id'], array_values( $data['exchanges'] ), (int) $data['turns'], (int) $data['insults'], (int) $data['expires_at'], array_values( (array) ( $data['last_shown'] ?? [] ) ) );
	}
}
