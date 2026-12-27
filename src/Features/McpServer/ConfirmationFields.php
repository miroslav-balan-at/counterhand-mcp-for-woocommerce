<?php

declare( strict_types=1 );

namespace Counterhand\Features\McpServer;

defined( 'ABSPATH' ) || exit;

/** When a call to a conditionally gated tool needs a person, said once for the gate and for the words a model reads. */
final readonly class ConfirmationFields {

	/** @param array<string, mixed> $arguments */
	public static function asks( ConditionalConfirmationInterface $tool, array $arguments ): bool {
		$asking_nothing = $tool->values_asking_nothing();

		foreach ( $tool->fields_needing_confirmation() as $field ) {
			if ( ! array_key_exists( $field, $arguments ) || false === $arguments[ $field ] ) {
				continue;
			}

			if ( ! in_array( $arguments[ $field ], $asking_nothing[ $field ] ?? [], true ) ) {
				return true;
			}
		}

		return false;
	}

	/** "regular_price or status other than draft or pending" */
	public static function describe( ConditionalConfirmationInterface $tool ): string {
		$asking_nothing = $tool->values_asking_nothing();
		$named          = [];

		foreach ( $tool->fields_needing_confirmation() as $field ) {
			$named[] = [] === ( $asking_nothing[ $field ] ?? [] )
				? $field
				: sprintf( '%s other than %s', $field, self::alternatives( $asking_nothing[ $field ] ) );
		}

		return implode( ' or ', $named );
	}

	/** @param list<string> $values */
	private static function alternatives( array $values ): string {
		$last = array_pop( $values );

		return [] === $values ? (string) $last : implode( ', ', $values ) . ' or ' . $last;
	}
}
