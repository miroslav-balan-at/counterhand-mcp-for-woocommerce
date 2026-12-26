<?php
/**
 * Just enough of WordPress for bin/tool-surface.php to build tool objects and
 * read their English text, which is what the marketing site shows.
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html( string $text ): string {
	return $text;
}

/** @param mixed $value */
function apply_filters( string $hook_name, $value ): mixed {
	return $value;
}
