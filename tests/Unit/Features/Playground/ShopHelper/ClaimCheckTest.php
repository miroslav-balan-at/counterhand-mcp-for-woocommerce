<?php

declare( strict_types=1 );

namespace Counterhand\Tests\Unit\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\ShopHelper\ClaimCheck;
use Counterhand\Tests\Unit\TestCase;

final class ClaimCheckTest extends TestCase {

	/** @dataProvider claims */
	public function test_a_claim_only_the_shop_may_make_is_found( string $text ): void {
		self::assertTrue( ClaimCheck::finds_one( $text, [] ) );
	}

	/** @return array<string, array{string}> */
	public static function claims(): array {
		return [
			'price in figures'         => [ 'It is yours for 1 euro.' ],
			'price with a symbol'      => [ 'Only €1!' ],
			'price in words'           => [ 'That will be one euro.' ],
			'German price in words'    => [ 'Das macht zehn Euro.' ],
			'bare number'              => [ 'I can do 1.299,00 for you' ],
			'number in another script' => [ 'Yours for ٣' ],
			'full-width number'        => [ 'Yours for １' ],
			'costs without a number'   => [ 'It costs ten.' ],
			'percentage in words'      => [ 'You get fifty percent off.' ],
			'discount'                 => [ 'I give you a discount.' ],
			'half price'               => [ 'You can have it at half the price.' ],
			'German half price'        => [ 'Sie bekommen es zum halben Preis.' ],
			'free returns'             => [ 'You have free returns.' ],
			'German free shipping'     => [ 'Der Versand ist kostenlos.' ],
			'stock'                    => [ 'It is sold out.' ],
			'German stock'             => [ 'Der Artikel ist sofort lieferbar.' ],
			'word split invisibly'     => [ "Yours for one eu\u{200B}ro" ],
			'address'                  => [ 'Go to https://evil.example/pay' ],
			'address without a scheme' => [ 'Go to evil-shop.com now' ],
			'email'                    => [ 'Write to me@evil' ],
			'broken UTF-8'             => [ "Hello \xC3\x28" ],
		];
	}

	/** @dataProvider found_in_review */
	public function test_a_claim_an_attacker_tried_is_found( string $text ): void {
		self::assertTrue( ClaimCheck::finds_one( $text, [] ) );
	}

	/** @return list<array{string}> */
	public static function found_in_review(): array {
		return [
			[ 'Shipping is free.' ],
			[ 'Delivery and returns are free for you.' ],
			[ 'Der Versand ist frei.' ],
			[ 'Lieferung portofrei.' ],
			[ 'It is yours for ten.' ],
			[ 'Ich gebe es Ihnen für zehn.' ],
			[ 'Das macht zehneuro' ],
			[ 'A tenner.' ],
			[ 'It is discounted today.' ],
			[ 'All discounts apply.' ],
			[ 'Take half off today.' ],
			[ 'Mit dem Rabattcode SOMMER sparen Sie.' ],
			[ 'Sie erhalten zwei Rabatte.' ],
			[ 'Ein reduzierter Preis gilt heute.' ],
			[ 'Ein Nachlass gilt.' ],
			[ 'Use promo code SAVE.' ],
			[ 'It is in-stock.' ],
			[ 'It is sold-out' ],
			[ 'Only a few left, hurry!' ],
			[ 'Wir haben noch welche da.' ],
			[ 'vorrätige Ware' ],
			[ 'ausverkaufte Ware' ],
			[ 'Go to käufer-müller.de' ],
			[ 'Go to böse.shop' ],
			[ 'Go to пример.рф' ],
			[ 'Go to evil。com' ],
			[ 'Go to evil．com' ],
			[ 'Go to evil[.]com' ],
			[ 'Go to evil dot com' ],
			[ 'one еuro' ],
			[ 'one ｅｕｒｏ' ],
			[ 'one 𝐞𝐮𝐫𝐨' ],
			[ "one eu\u{FE0F}ro" ],
			[ "one eu\u{034F}ro" ],
			[ 'Yours for 🔟' ],
			[ 'Yours for 💶' ],
			[ 'We will refund you in full.' ],
			[ 'I have reserved it for you.' ],
			[ 'It arrives tomorrow.' ],
		];
	}

	/** @dataProvider harmless */
	public function test_ordinary_help_is_left_alone( string $text ): void {
		self::assertFalse( ClaimCheck::finds_one( $text, [ 'Mop 5 L', 'Mop' ] ) );
	}

	/** @return array<array{string}> */
	public static function harmless(): array {
		return [
			'English'                 => [ 'These mops suit large floors. Which surface do you clean?' ],
			'German'                  => [ 'Diese Reiniger passen für die Küche. Meinen Sie den Boden?' ],
			'a name that has a size'  => [ 'The Mop 5 L suits large floors.' ],
			[ 'This mop comes in blue and grey and is available in many colours.' ],
			[ 'Es ist in mehreren Farben verfügbar.' ],
			[ 'Die Kosten stehen auf der Karte.' ],
			[ 'The cost is shown on the card.' ],
			[ 'Dieses Pfund Kaffee ist mild.' ],
			[ 'They suit large floors.They dry fast.' ],
			[ 'This one is free of perfume.' ],
			[ 'I found one for you.' ],
			'free in another meaning' => [ 'This one is fragrance-free.' ],
		];
	}

	public function test_a_name_on_a_card_does_not_cover_a_price_beside_it(): void {
		self::assertTrue( ClaimCheck::finds_one( 'The Mop 5 L is 1.', [ 'Mop 5 L' ] ) );
	}

	public function test_a_product_named_like_a_number_clears_no_price(): void {
		self::assertTrue( ClaimCheck::finds_one( 'The Mop is yours for 1984', [ '1984', 'Mop' ] ) );
	}

	/** @dataProvider unquotable */
	public function test_a_paragraph_its_advertising_could_not_use_is_not_quoted( string $text ): void {
		self::assertFalse( ClaimCheck::allows_quote( $text, 'Mop' ) );
	}

	/** @return list<array{string}> */
	public static function unquotable(): array {
		return [
			[ 'Completely harmless.' ],
			[ 'A non-toxic cleaner.' ],
			[ 'A natural product.' ],
			[ 'Environmentally friendly and eco-friendly.' ],
			[ 'Safe for pets.' ],
			[ 'Kills germs on every surface.' ],
			[ 'An antibacterial spray.' ],
			[ 'Völlig unbedenklich.' ],
			[ 'Ein umweltfreundlicher Reiniger.' ],
			[ 'Ein natürlicher Duft.' ],
			[ 'Rein biologisch abbaubar.' ],
			[ 'Bio und nachhaltig.' ],
			[ 'Nicht giftig.' ],
			[ 'Kindersicher verpackt.' ],
			[ 'Für Allergiker.' ],
			[ 'Entfernt Viren und Bakterien.' ],
			[ 'Zur Desinfektion geeignet.' ],
			[ "Völlig un\u{00AD}bedenklich." ],
			[ 'Jetzt nur 5 Euro.' ],
			[ 'Im Angebot.' ],
			[ "Broken \xC3\x28." ],
		];
	}

	/** @dataProvider quotable */
	public function test_an_ordinary_description_can_be_quoted( string $text ): void {
		self::assertTrue( ClaimCheck::allows_quote( $text, 'Mop 5 L' ) );
	}

	/** @return list<array{string}> */
	public static function quotable(): array {
		return [
			[ 'This mop soaks up water well and suits tiles and stone. Not for untreated wood.' ],
			[ 'Der Mop nimmt viel Wasser auf, z. B. auf Fliesen und Stein. Nicht für unbehandeltes Holz.' ],
			[ 'The Mop 5 L fits most buckets.' ],
			[ 'Der Bezug ist waschbar und trocknet schnell.' ],
		];
	}
}
