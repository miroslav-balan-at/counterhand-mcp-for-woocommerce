<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** What the owner set. Whatever is missing or unclear keeps shoppers out. */
final readonly class ShopHelperOptions {

	public const SELLS_NONE = 'none';
	public const SELLS_SOME = 'some';

	private const MAX_NOTE = 300;

	/**
	 * @param string             $hazard_answer        Empty until the owner says whether the shop sells hazardous products.
	 * @param list<int>          $hazardous_categories
	 * @param list<int>          $biocide_categories
	 * @param array<int, string> $hazard_notes         By category.
	 * @param float              $price_per_million    What the provider charges for a million tokens, as the owner entered it.
	 */
	public function __construct(
		public bool $is_public = false,
		public string $model = '',
		public int $daily_messages = 200,
		public int $daily_tokens = 500000,
		public float $price_per_million = 0.0,
		public string $contact_url = '',
		public string $poison_number = '',
		public string $ambulance_number = '',
		public string $crisis_number = '',
		public string $hazard_answer = '',
		public array $hazardous_categories = [],
		public array $biocide_categories = [],
		public array $hazard_notes = [],
		public VisitorAddress $visitor_address = VisitorAddress::Connection,
	) {}

	/** Cleans as it reads, so a form and a stored option take the same path. */
	public static function from_array( mixed $data ): self {
		$data  = is_array( $data ) ? $data : [];
		$text  = static fn ( string $key, int $length ): string => mb_substr( sanitize_text_field( is_scalar( $data[ $key ] ?? '' ) ? (string) ( $data[ $key ] ?? '' ) : '' ), 0, $length );
		$terms = static fn ( string $key ): array => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $data[ $key ] ?? [] ) ) ) ) );

		$marked = [ ...$terms( 'hazardous_categories' ), ...$terms( 'biocide_categories' ) ];
		$notes  = [];

		foreach ( (array) ( $data['hazard_notes'] ?? [] ) as $category => $note ) {
			$note = is_string( $note ) ? mb_substr( sanitize_text_field( $note ), 0, self::MAX_NOTE ) : '';

			if ( '' !== $note && in_array( absint( $category ), $marked, true ) ) {
				$notes[ absint( $category ) ] = $note;
			}
		}

		return new self(
			is_public: true === ( $data['is_public'] ?? false ),
			model: $text( 'model', 200 ),
			daily_messages: max( 0, (int) ( $data['daily_messages'] ?? 200 ) ),
			daily_tokens: max( 0, (int) ( $data['daily_tokens'] ?? 500000 ) ),
			price_per_million: max( 0.0, (float) str_replace( ',', '.', $text( 'price_per_million', 20 ) ) ),
			contact_url: esc_url_raw( is_string( $data['contact_url'] ?? '' ) ? ( $data['contact_url'] ?? '' ) : '', [ 'http', 'https' ] ),
			poison_number: $text( 'poison_number', 40 ),
			ambulance_number: $text( 'ambulance_number', 40 ),
			crisis_number: $text( 'crisis_number', 40 ),
			hazard_answer: in_array( $data['hazard_answer'] ?? '', [ self::SELLS_NONE, self::SELLS_SOME ], true ) ? $data['hazard_answer'] : '',
			hazardous_categories: $terms( 'hazardous_categories' ),
			biocide_categories: $terms( 'biocide_categories' ),
			hazard_notes: $notes,
			visitor_address: VisitorAddress::tryFrom( $text( 'visitor_address', 20 ) ) ?? VisitorAddress::Connection,
		);
	}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return [
			...get_object_vars( $this ),
			'visitor_address' => $this->visitor_address->value,
		];
	}

	/** Marks by the original category's id, as the form names them: a shop's default language can change after they were set. */
	public function with_original_marks(): self {
		$notes = [];

		foreach ( $this->hazard_notes as $id => $note ) {
			$notes[ HazardLabel::original( $id ) ] ??= $note;
		}

		return self::from_array(
			[
				...$this->to_array(),
				'hazardous_categories' => array_map( [ HazardLabel::class, 'original' ], $this->hazardous_categories ),
				'biocide_categories'   => array_map( [ HazardLabel::class, 'original' ], $this->biocide_categories ),
				'hazard_notes'         => $notes,
			]
		);
	}

	/**
	 * Adds the marks for categories the form did not show, such as those of another
	 * language, so saving never makes a product less hazardous unseen.
	 *
	 * @param list<int> $offered
	 */
	public function with_marks_beyond( array $offered, self $stored ): self {
		return self::from_array(
			[
				...$this->to_array(),
				'hazardous_categories' => [ ...$this->hazardous_categories, ...array_diff( $stored->hazardous_categories, $offered ) ],
				'biocide_categories'   => [ ...$this->biocide_categories, ...array_diff( $stored->biocide_categories, $offered ) ],
				'hazard_notes'         => $this->hazard_notes + array_diff_key( $stored->hazard_notes, array_flip( $offered ) ),
			]
		);
	}

	/** A deleted category took its marks with it, so the owner has to say again what is hazardous. */
	public function without_category( int $id ): self {
		return in_array( $id, [ ...$this->hazardous_categories, ...$this->biocide_categories ], true )
			? self::from_array(
				[
					...$this->to_array(),
					'hazard_answer'        => '',
					'hazardous_categories' => array_diff( $this->hazardous_categories, [ $id ] ),
					'biocide_categories'   => array_diff( $this->biocide_categories, [ $id ] ),
				]
			)
			: $this;
	}

	public function made_public( bool $is_public ): self {
		return self::from_array(
			[
				...$this->to_array(),
				'is_public' => $is_public,
			]
		);
	}

	public function knows_hazards(): bool {
		return match ( $this->hazard_answer ) {
			self::SELLS_NONE => true,
			self::SELLS_SOME => [] !== $this->hazardous_categories || [] !== $this->biocide_categories,
			default          => false,
		};
	}

	/** Asked on every storefront page, so it reads only what is stored. */
	public function is_open_to_shoppers(): bool {
		return $this->is_public && $this->has_limits() && '' !== $this->contact_url && $this->knows_hazards();
	}

	public function has_limits(): bool {
		return $this->daily_messages > 0 && $this->daily_tokens > 0;
	}
}
