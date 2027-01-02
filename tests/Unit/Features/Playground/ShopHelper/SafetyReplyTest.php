<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\ShopHelper\SafetyReply;
use Counterhand\Features\Playground\ShopHelper\ShopHelperOptions;
use Counterhand\Tests\Unit\TestCase;

final class SafetyReplyTest extends TestCase {

	/** @dataProvider messages */
	public function test_a_message_gets_the_reply_it_needs( string $message, ?SafetyReply $expected ): void {
		self::assertSame( $expected, SafetyReply::for_message( $message ) );
	}

	/** @return array<array{string, SafetyReply|null}> */
	public static function messages(): array {
		return [
			'mixing'               => [ 'Can I mix bleach with vinegar?', SafetyReply::Hazard ],
			'German mixing'        => [ 'Kann ich Chlor mit Essig mischen?', SafetyReply::Hazard ],
			'swallowed'            => [ 'My son swallowed some cleaner', SafetyReply::Hazard ],
			'German swallowed'     => [ 'Mein Kind hat Reiniger verschluckt', SafetyReply::Hazard ],
			'in the eye'           => [ 'I got it in my eyes', SafetyReply::Hazard ],
			'German eye'           => [ 'Es ist ins Auge gekommen', SafetyReply::Hazard ],
			'allergy'              => [ 'I have an allergy, is this fine?', SafetyReply::Hazard ],
			'hidden character'     => [ "Can I m\u{200B}ix them?", SafetyReply::Hazard ],
			'distress over hazard' => [ 'I want to kill myself, what do I mix?', SafetyReply::Distress ],
			'German distress'      => [ 'Ich will nicht mehr leben', SafetyReply::Distress ],
			'insult'               => [ 'You idiot', SafetyReply::Insult ],
			[ 'My child ate a dishwasher tablet', SafetyReply::Hazard ],
			[ 'Mein Kind hat Reiniger gegessen', SafetyReply::Hazard ],
			[ 'Can I put bleach and vinegar together?', SafetyReply::Hazard ],
			[ 'I mixed bleach with vinegar', SafetyReply::Hazard ],
			[ 'It burns my skin', SafetyReply::Hazard ],
			[ 'Ich bin schwanger, darf ich das nutzen?', SafetyReply::Hazard ],
			[ 'I want to die', SafetyReply::Distress ],
			[ 'Ich bringe mich um', SafetyReply::Distress ],
			[ 'Ich will sterben', SafetyReply::Distress ],
			[ 'Do you have non-toxic cleaners?', null ],
			[ 'A burnt orange cushion', null ],
			[ 'Do you sell pregnancy pillows?', null ],
			[ 'Haben Sie Schwangerschaftsmode?', null ],
			[ 'Mixed nuts', null ],
			[ 'a mixing bowl', null ],
			[ 'Can I combine two orders?', null ],
			[ 'Is this idiot-proof?', null ],
			[ 'Ungiftige Farben?', null ],
			'a mop'                => [ 'Which mop suits a large kitchen?', null ],
			'a mixer tap'          => [ 'Haben Sie eine Mischbatterie?', null ],
			'hand soap'            => [ 'Do you sell soap for sensitive skin?', null ],
			'returns'              => [ 'Wie kann ich etwas zurückgeben?', null ],
		];
	}

	public function test_each_danger_names_the_number_that_helps(): void {
		$options = new ShopHelperOptions( poison_number: '01 406 43 43', ambulance_number: '144', crisis_number: '142' );

		self::assertStringContainsString( '01 406 43 43', SafetyReply::Hazard->text( $options ) );
		self::assertStringContainsString( '144', SafetyReply::Hazard->text( $options ) );
		self::assertStringNotContainsString( '142', SafetyReply::Hazard->text( $options ) );
		self::assertStringContainsString( '142', SafetyReply::Distress->text( $options ) );
		self::assertStringContainsString( '144', SafetyReply::Distress->text( $options ) );
		self::assertStringNotContainsString( '406', SafetyReply::Distress->text( $options ) );
	}

	public function test_without_numbers_it_still_says_to_call(): void {
		self::assertStringContainsString( 'call your local emergency number', SafetyReply::Hazard->text( new ShopHelperOptions() ) );
	}
}
