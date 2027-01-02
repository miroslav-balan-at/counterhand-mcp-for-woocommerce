<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Shared;

use Counterhand\Shared\GermanTranslation;
use Counterhand\Tests\Unit\TestCase;

final class GermanTranslationTest extends TestCase {

	private const DOMAIN = 'counterhand-mcp-for-woocommerce';

	/** @dataProvider missing */
	public function test_german_of_another_country_reads_the_one_german_file( string $locale ): void {
		self::assertStringEndsWith( '/languages/' . self::DOMAIN . '-de_DE.mo', GermanTranslation::file_for( '/nowhere/' . self::DOMAIN . '-' . $locale . '.mo', self::DOMAIN ) );
	}

	/** @return list<array{string}> */
	public static function missing(): array {
		return [ [ 'de_AT' ], [ 'de_CH' ], [ 'de_CH_informal' ], [ 'de_DE_formal' ] ];
	}

	public function test_other_languages_and_plugins_are_left_alone(): void {
		self::assertSame( '/nowhere/' . self::DOMAIN . '-fr_FR.mo', GermanTranslation::file_for( '/nowhere/' . self::DOMAIN . '-fr_FR.mo', self::DOMAIN ) );
		self::assertSame( '/nowhere/other-de_AT.mo', GermanTranslation::file_for( '/nowhere/other-de_AT.mo', 'other' ) );
	}

	public function test_a_translation_of_its_own_wins(): void {
		$file = sys_get_temp_dir() . '/' . self::DOMAIN . '-de_AT.mo';
		touch( $file );

		try {
			self::assertSame( $file, GermanTranslation::file_for( $file, self::DOMAIN ) );
		} finally {
			unlink( $file );
		}
	}
}
