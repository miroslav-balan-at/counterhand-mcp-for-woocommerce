<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** Official numbers for the owner to check and enter, read on oesterreich.gv.at, bvl.bund.de and telefonseelsorge.de in January 2027. */
final readonly class EmergencyNumbers {

	private function __construct(
		public string $poison,
		public string $ambulance,
		public string $crisis,
	) {}

	public static function of_country( string $country ): ?self {
		return match ( $country ) {
			'AT'    => new self( '01 406 43 43', '144', '142' ),
			// Germany has one poison centre per region: these are Berlin's and Munich's.
			'DE'    => new self( '030 192 40 (Berlin), 089 192 40 (München)', '112', '0800 1110111' ),
			default => null,
		};
	}
}
