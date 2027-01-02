<?php

declare( strict_types=1 );

namespace Counterhand\Shared;

defined( 'ABSPATH' ) || exit;

/** Austria, Switzerland and formal German read the one German file there is, rather than English. */
final class GermanTranslation {

	private const DOMAIN = 'counterhand-mcp-for-woocommerce';

	public static function register(): void {
		add_filter( 'load_textdomain_mofile', [ self::class, 'file_for' ], 10, 2 );
	}

	public static function file_for( mixed $file, mixed $domain ): mixed {
		if ( self::DOMAIN !== $domain || ! is_string( $file ) || 1 !== preg_match( '/-de_[A-Za-z_]+\.mo$/', $file ) || is_readable( $file ) || is_readable( substr( $file, 0, -3 ) . '.l10n.php' ) ) {
			return $file;
		}

		return dirname( __DIR__, 2 ) . '/languages/' . self::DOMAIN . '-de_DE.mo';
	}
}
