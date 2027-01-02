<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** In its own option, so saving it never touches the chat's model or key. */
final class ShopHelperSettings {

	public const OPTION = 'counterhand_shop_helper';

	private const DEFAULTS = [
		'model'                => '',
		'daily_messages'       => 200,
		'daily_tokens'         => 500000,
		'contact_url'          => '',
		'emergency_number'     => '',
		'hazardous_categories' => [],
	];

	/** @var array<string, mixed>|null */
	private ?array $cached = null;

	/** Empty means the model the chat uses. */
	public function model(): string {
		return (string) $this->all()['model'];
	}

	public function daily_messages(): int {
		return max( 0, (int) $this->all()['daily_messages'] );
	}

	public function daily_tokens(): int {
		return max( 0, (int) $this->all()['daily_tokens'] );
	}

	public function contact_url(): string {
		return (string) $this->all()['contact_url'];
	}

	public function emergency_number(): string {
		return (string) $this->all()['emergency_number'];
	}

	/** @return list<int> */
	public function hazardous_categories(): array {
		return array_values( array_map( 'absint', (array) $this->all()['hazardous_categories'] ) );
	}

	/** @param list<int> $hazardous_categories */
	public function save( string $model, int $daily_messages, int $daily_tokens, string $contact_url, string $emergency_number, array $hazardous_categories ): void {
		update_option(
			self::OPTION,
			[
				...$this->all(),
				'model'                => sanitize_text_field( $model ),
				'daily_messages'       => max( 0, $daily_messages ),
				'daily_tokens'         => max( 0, $daily_tokens ),
				'contact_url'          => esc_url_raw( $contact_url, [ 'http', 'https' ] ),
				'emergency_number'     => mb_substr( sanitize_text_field( $emergency_number ), 0, 40 ),
				'hazardous_categories' => array_values( array_unique( array_filter( array_map( 'absint', $hazardous_categories ) ) ) ),
			],
			false
		);

		$this->cached = null;
	}

	/** @return array<string, mixed> */
	private function all(): array {
		if ( null === $this->cached ) {
			$stored       = get_option( self::OPTION, [] );
			$this->cached = array_merge( self::DEFAULTS, is_array( $stored ) ? $stored : [] );
		}

		return $this->cached;
	}
}
