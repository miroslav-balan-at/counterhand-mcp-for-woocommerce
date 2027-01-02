<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** Where a visitor's address comes from. A header is believed only when the owner says a proxy sets it, because anyone can send one. */
enum VisitorAddress: string {

	case Connection   = '';
	case Cloudflare   = 'cloudflare';
	case ForwardedFor = 'forwarded_for';

	/** @param array<string, mixed> $server */
	public function of( array $server ): string {
		$direct = (string) ( $server['REMOTE_ADDR'] ?? '' );
		// The nearest proxy adds its entry last; the ones before it are the visitor's own claim.
		$forwarded = explode( ',', (string) ( $server['HTTP_X_FORWARDED_FOR'] ?? '' ) );

		$named = match ( $this ) { // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- $this is valid in enum methods (PHP 8.1+), sniff false positive.
			self::Connection   => $direct,
			self::Cloudflare   => (string) ( $server['HTTP_CF_CONNECTING_IP'] ?? '' ),
			self::ForwardedFor => end( $forwarded ),
		};

		return self::household( false !== filter_var( trim( $named ), FILTER_VALIDATE_IP ) ? trim( $named ) : $direct );
	}

	/** Whether every visitor seems to come from one place, which a proxy nobody named would explain. */
	public function looks_shared( array $server ): bool {
		return self::Connection === $this // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- see above.
			&& ( isset( $server['HTTP_CF_CONNECTING_IP'] ) || isset( $server['HTTP_X_FORWARDED_FOR'] ) || false === filter_var( (string) ( $server['REMOTE_ADDR'] ?? '' ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
	}

	/** One IPv6 connection holds a whole /64, and could otherwise be a new visitor every time. */
	private static function household( string $address ): string {
		$packed = false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $address ) : false;

		if ( false === $packed ) {
			return $address;
		}

		// An IPv4 address written as IPv6: its first half is the same for everyone.
		return str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" )
			? (string) inet_ntop( substr( $packed, 12 ) )
			: bin2hex( substr( $packed, 0, 8 ) );
	}
}
