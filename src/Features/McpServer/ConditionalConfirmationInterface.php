<?php

declare( strict_types=1 );

namespace Counterhand\Features\McpServer;

defined( 'ABSPATH' ) || exit;

/** A tool where only some calls need a person: a price on a product, not its description. */
interface ConditionalConfirmationInterface {

	/** @return list<string> Arguments whose presence, unless false, makes a call need confirmation. */
	public function fields_needing_confirmation(): array;

	/**
	 * @return array<string, list<string>> Field => values of it that ask nothing. The pipeline fills in a
	 *                                     schema default before the gate, so a default must be listed here.
	 */
	public function values_asking_nothing(): array;
}
