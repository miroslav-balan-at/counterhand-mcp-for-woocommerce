<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\ShopHelper\VisitorAddress;
use Counterhand\Tests\Unit\TestCase;

final class VisitorAddressTest extends TestCase {

	/** @dataProvider requests */
	public function test_a_visitor_is_told_apart_by_what_cannot_be_made_up( VisitorAddress $source, array $server, string $expected ): void {
		self::assertSame( $expected, $source->of( $server ) );
	}

	/** @return array<string, array{VisitorAddress, array<string, string>, string}> */
	public static function requests(): array {
		$forged = [
			'REMOTE_ADDR'           => '203.0.113.5',
			'HTTP_X_FORWARDED_FOR'  => '1.1.1.1, 198.51.100.7',
			'HTTP_CF_CONNECTING_IP' => '198.51.100.9',
		];

		return [
			'headers are ignored unless a proxy is named' => [ VisitorAddress::Connection, $forged, '203.0.113.5' ],
			'Cloudflare'                                  => [ VisitorAddress::Cloudflare, $forged, '198.51.100.9' ],
			'the entry the proxy added, not the visitor'  => [ VisitorAddress::ForwardedFor, $forged, '198.51.100.7' ],
			'a header that is no address'                 => [ VisitorAddress::ForwardedFor, [ ...$forged, 'HTTP_X_FORWARDED_FOR' => 'x' ], '203.0.113.5' ],
			'a header that is missing'                    => [ VisitorAddress::Cloudflare, [ 'REMOTE_ADDR' => '203.0.113.5' ], '203.0.113.5' ],
			'an IPv6 network counts once'                 => [ VisitorAddress::Connection, [ 'REMOTE_ADDR' => '2001:db8:1:2:aaaa::1' ], '20010db800010002' ],
			'its next address too'                        => [ VisitorAddress::Connection, [ 'REMOTE_ADDR' => '2001:db8:1:2:bbbb::9' ], '20010db800010002' ],
			'IPv4 written as IPv6'                        => [ VisitorAddress::Connection, [ 'REMOTE_ADDR' => '::ffff:203.0.113.5' ], '203.0.113.5' ],
			'nothing'                                     => [ VisitorAddress::Connection, [], '' ],
		];
	}

	public function test_a_proxy_nobody_named_is_noticed(): void {
		self::assertTrue( VisitorAddress::Connection->looks_shared( [ 'REMOTE_ADDR' => '10.0.0.2' ] ) );
		self::assertTrue( VisitorAddress::Connection->looks_shared( [ 'REMOTE_ADDR' => '203.0.113.5', 'HTTP_CF_CONNECTING_IP' => '198.51.100.9' ] ) );
		self::assertFalse( VisitorAddress::Connection->looks_shared( [ 'REMOTE_ADDR' => '93.184.216.34' ] ) );
		self::assertFalse( VisitorAddress::Cloudflare->looks_shared( [ 'REMOTE_ADDR' => '10.0.0.2' ] ) );
	}
}
