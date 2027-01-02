<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which of the shop's own paragraphs may be quoted. A description can hold last
 * year's price, or a word the law forbids in advertising for a product nobody marked.
 *
 * Strict on purpose. A paragraph lost costs a shopper nothing, because the card still
 * shows. It reads patterns, so a claim in other words or another language can pass.
 */
final class ClaimCheck {

	private const PATTERNS = [
		// Any number or pictograph, in any script: a price needs no currency to be one.
		'/[\p{N}\p{So}\p{Sc}%‰]/u',
		// Latin letters mixed with look-alikes from another script.
		'/\p{Latin}[\p{Cyrillic}\p{Greek}]|[\p{Cyrillic}\p{Greek}]\p{Latin}/u',
		'/(?:\b|ein|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|zig|hundert)(?:euros?|eur|dollars?|usd|pounds?|gbp|chf|franken|rappen|cents?|percent|prozent|tenner|fiver|bucks?|quid)\b/iu',
		'/\b(?:for|für|um)\s+(?:only\s+|just\s+|nur\s+)?(?:one|two|three|four|five|six|seven|eight|nine|ten|twenty|fifty|a\s+hundred|ein(?:en?)?|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|zwanzig|fünfzig|hundert)(?=\s*[.,!?]|\s*$|\s+(?:only|flat|nur|instead))/iu',
		'/\b(?:discount\w*|\w*rabatt\w*|nachl[aä]ss\w*|reduc\w*|\w*reduzier\w*|cheap\w*|günstig\w*|billig\w*|bargain\w*|schnäppchen\w*|half[\s-]+(?:off|(?:the[\s-]+)?price)|halbe\w*[\s-]+preis\w*|on[\s-]+sale|im[\s-]+angebot|\w*angebote?|sonderpreis\w*|costs\s|kostet|priced|promo\w*|voucher\w*|coupon\w*|gutschein\w*|you\s+save|sparen\s+sie|sie\s+sparen)\b/iu',
		'/\b(?:(?:is|are|ships?|shipped|returns?|delivery|shipping|for|completely|totally)[\s-]+free\b(?!\s+(?:of|from)\s+(?!charge))|free[\s-]+(?:of[\s-]+charge|shipping|delivery|returns?|gift|for\s+you)|gratis\w*|kostenlos\w*|kostenfrei\w*|umsonst|geschenkt|\w*portofrei\w*|versandfrei\w*|versandkostenfrei\w*|(?:ist|sind)\s+frei|no[\s-]+(?:charge|cost))/iu',
		'/\b(?:in[\s-]+stock|out[\s-]+of[\s-]+stock|sold[\s-]+out|unavailable|available\s+(?:now|today|again|immediately)|(?:is|are)\s+(?:not\s+)?available(?=\s*[.,!?]|\s*$)|few\s+left|last\s+one|auf[\s-]+lager|vorrätig\w*|lagernd\w*|(?:sofort|derzeit|nicht|wieder)\s+verfügbar\w*|(?:ist|sind)\s+verfügbar|lieferbar\w*|ausverkauft\w*|vergriffen\w*|noch\s+(?:welche|einige|wenige)\s+da)\b/iu',
		// What only the shop can commit to.
		'/\b(?:refund\s+you|reserved?\s+(?:it|one|this)|i\s+(?:promise|guarantee|confirm)|we\s+(?:promise|guarantee)|garantier\w*|versprech\w*|ich\s+bestätige|erstatten\s+(?:wir|ihnen)|reserviert|arrives?\s+(?:today|tomorrow|on|by|within)|kommt\s+(?:heute|morgen)\s+an|legally\s+binding|rechtsverbindlich\w*)\b/iu',
		// An address, even one no browser would turn into a link.
		'~://|www\.|@|[\p{L}\p{N}-]+\s*(?:\[\s*\.\s*\]|\(\s*\.\s*\)|\s(?:dot|punkt)\s)\s*\p{L}{2,}|[\p{L}\p{N}][\p{L}\p{N}-]*\.(?:com|net|org|info|biz|shop|store|online|site|app|io|co|eu|at|de|ch|uk|fr|it|nl|pl|ru|рф|example)\b~iu',
	];

	/**
	 * Regulation (EU) 528/2012, Article 72(3), names "harmless", "natural", "environmentally friendly" and the like.
	 * With them, what only a doctor or a test may say, and what would make a product a biocide.
	 */
	private const SAFETY_CLAIMS = '/\b(?:harmless\w*|(?:non|not)[\s-]*(?:toxic|poison\w*|hazardous|irritating)|toxin[\s-]?free|low[\s-]risk|risk[\s-]?free|(?:un)?safe(?:ly|r|st|ty)?|natural\w*|organic\w*|(?:eco|environment\w*|planet|climate|animal|pet|child|kid|skin|bee)[\s-]*(?:friendly|safe|neutral|proof)|ecolog\w*|sustainab\w*|biodegradab\w*|green|hypo[\s-]?allergen\w*|allerg\w*|dermatolog\w*|heal(?:s|ing)?|cures?|medic\w*|anti[\s-]?(?:bacteri|microbi|viral|fung)\w*|disinfect\w*|steril\w*|germs?|bacteri\w*|virus\w*|harmlos\w*|unbedenklich\w*|ungefährlich\w*|ungiftig\w*|giftfrei\w*|nicht\s+(?:giftig|gefährlich|schädlich|reizend)\w*|\w*schadstoff\w*|risiko\w*|sicher\w*|\w+sicher\w*|\w*natur\w*|natürlich\w*|bio|bio(?:logisch|produkt|qualität|zid)\w*|(?:umwelt|klima|haut|tier|kinder|bienen|material)(?:freundlich|schonend|verträglich|neutral|bewusst)\w*|umwelt\w*|öko\w*|nachhaltig\w*|\w*abbaubar\w*|dermatologisch\w*|heil(?:t|en|end|sam)\w*|lindert|medizin\w*|anti(?:bakteri|mikrobi|viral)\w*|\w*desinf\w*|keim\w*|\w*viren\w*|\w*viruzid\w*|\w*bakteri\w*)\b/iu';

	public static function allows_quote( string $text, string $product_name ): bool {
		// Not 0: a pattern that failed has not cleared the text.
		return ! self::finds_one( $text, [ $product_name ] ) && 0 === preg_match( self::SAFETY_CLAIMS, self::readable( $text ) );
	}

	/** @param list<string> $names Product names, which may hold a size or a brand like "Cent". */
	public static function finds_one( string $text, array $names ): bool {
		// Text no pattern can read is no text to show.
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return true;
		}

		$visible = self::readable( $text );

		// Longest first, or "Mop" would leave " 5" of "Mop 5" behind. A name that is only a number would clear any price.
		$names = array_filter( array_map( [ self::class, 'readable' ], $names ), static fn ( string $name ): bool => 1 === preg_match( '/\p{L}{3}/u', $name ) );
		usort( $names, static fn ( string $first, string $second ): int => strlen( $second ) <=> strlen( $first ) );
		$rest = str_ireplace( $names, ' ', $visible );

		foreach ( self::PATTERNS as $pattern ) {
			// Not 1: a pattern that failed has not cleared the text.
			if ( 0 !== preg_match( $pattern, $rest ) ) {
				return true;
			}
		}

		return false;
	}

	/** As a person sees it: full-width and styled letters made plain, and nothing invisible left to split a word. */
	private static function readable( string $text ): string {
		$plain = class_exists( \Normalizer::class ) ? \Normalizer::normalize( $text, \Normalizer::FORM_KC ) : $text;

		return (string) preg_replace( [ '/[\p{Cf}\x{FE00}-\x{FE0F}\x{034F}\x{115F}\x{1160}\x{3164}]+/u', '/[。．｡]/u' ], [ '', '.' ], is_string( $plain ) ? $plain : $text );
	}
}
