<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Shared;

use Counterhand\Shared\PersonalData;
use Counterhand\Tests\Unit\TestCase;

final class PersonalDataTest extends TestCase {

	public function test_a_report_date_range_is_kept(): void {
		self::assertSame(
			'{"date_min":"2026-11-02T00:00:00","date_max":"2026-11-08 23:59:59"}',
			PersonalData::masked( '{"date_min":"2026-11-02T00:00:00","date_max":"2026-11-08 23:59:59"}' )
		);
	}

	public function test_phone_numbers_are_still_masked_even_when_shaped_like_a_date(): void {
		self::assertSame( '{"phone":"***67"}', PersonalData::masked( '{"phone":"+43 664 1234567"}' ) );
		self::assertSame( '{"phone":"***34"}', PersonalData::masked( '{"phone":"0664-12-34"}' ) );
		self::assertSame( '{"phone":"***31"}', PersonalData::masked( '{"phone":"0800-02-31"}' ) );
	}

	/** @dataProvider written_differently */
	public function test_other_ways_to_write_them_are_masked( string $text, string $expected ): void {
		self::assertSame( $expected, PersonalData::masked( $text ) );
	}

	/** @return list<array{string, string}> */
	public static function written_differently(): array {
		return [
			[ '0664.123.45.67', '***67' ],
			[ '(0664) 1234567', '***67' ],
			[ "0664\u{A0}123\u{A0}4567", '***67' ],
			[ '4111.1111.1111.1111', '***11' ],
			[ 'max@exämple.at', 'm***@e***.at' ],
			[ '1.299.000,00', '1.299.000,00' ],
			[ '0.5 l', '0.5 l' ],
		];
	}
}
