<?php

declare( strict_types=1 );

namespace Counterhand\Shared;

defined( 'ABSPATH' ) || exit;

/** Masks what a pattern can find. Names and addresses have none, so a caller recognises those by their field. */
final class PersonalData {

	public static function masked( string $text ): string {
		// Email addresses → j***@d***.tld
		$text = (string) preg_replace_callback(
			'/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u',
			static function ( array $matches ): string {
				[ $local, $domain ] = explode( '@', $matches[0], 2 );

				return mb_substr( $local, 0, 1 ) . '***@' . mb_substr( $domain, 0, 1 ) . '***' . strrchr( $domain, '.' );
			},
			$text
		);

		// Dots, brackets and fixed spaces only where a number starts like a phone's or groups like a card's: a price has dots too.
		$text = (string) preg_replace_callback(
			'/(?:\+|\(\+?|\b0)[\d\s().\/\x{A0}\x{202F}-]{6,}\d|\b\d{4}([.\x{A0}\x{202F}])\d{4}\1\d{4}\1\d{4}\b/u',
			static fn ( array $matches ): string => strlen( (string) preg_replace( '/\D/', '', $matches[0] ) ) < 7 ? $matches[0] : '***' . substr( (string) preg_replace( '/\D/', '', $matches[0] ), -2 ),
			$text
		);

		// Phone-like sequences (7+ digits, allowing separators) → keep last 2.
		return (string) preg_replace_callback(
			'/\+?\d[\d\s\/-]{6,}\d/',
			static fn ( array $matches ): string => self::is_date( $matches[0] ) ? $matches[0] : '***' . substr( (string) preg_replace( '/\D/', '', $matches[0] ), -2 ),
			$text
		);
	}

	/** A report's date range matched the phone pattern; a real calendar date is no one's number. */
	private static function is_date( string $candidate ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?: \d{2})?$/', $candidate, $parts ) ) {
			return false;
		}

		return (int) $parts[1] >= 1900 && (int) $parts[1] <= 2199 && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}
}
