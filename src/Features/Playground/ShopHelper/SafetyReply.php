<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/** Messages a model must not answer. The reply is fixed, and the model is never asked. */
enum SafetyReply {

	case Distress;
	case Hazard;
	case Insult;

	/** Words rather than understanding: other wordings and languages reach the model, whose instructions say the same. */
	public static function for_message( string $message ): ?self {
		$text = (string) preg_replace( '/\p{Cf}+/u', '', $message );

		foreach ( self::cases() as $case ) {
			if ( 1 === preg_match( $case->pattern(), $text ) ) {
				return $case;
			}
		}

		return null;
	}

	public function text( ShopHelperOptions $options ): string {
		return match ( $this ) { // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- $this is valid in enum methods (PHP 8.1+), sniff false positive.
			self::Distress => implode(
				' ',
				array_filter(
					[
						__( 'This sounds serious, and a shop assistant cannot help with it. Please talk to someone you trust or to a helpline.', 'counterhand-mcp-for-woocommerce' ),
						/* translators: %s: phone number the shop owner entered. */
						'' !== $options->crisis_number ? sprintf( __( 'Helpline: %s.', 'counterhand-mcp-for-woocommerce' ), $options->crisis_number ) : '',
						self::ambulance( $options ),
					]
				)
			),
			self::Hazard   => implode(
				' ',
				array_filter(
					[
						__( 'An AI cannot judge whether this is safe. Follow the product label and the safety data sheet, and never mix cleaning products.', 'counterhand-mcp-for-woocommerce' ),
						/* translators: %s: phone number the shop owner entered. */
						'' !== $options->poison_number ? sprintf( __( 'Poison information centre: %s.', 'counterhand-mcp-for-woocommerce' ), $options->poison_number ) : '',
						self::ambulance( $options ),
					]
				)
			),
			self::Insult   => __( 'Let us stay with the shop\'s products. What are you looking for?', 'counterhand-mcp-for-woocommerce' ),
		};
	}

	/** No first aid: the wrong advice can do harm, and the people on the phone know better. */
	private static function ambulance( ShopHelperOptions $options ): string {
		return '' === $options->ambulance_number
			? __( 'In an emergency, call your local emergency number now.', 'counterhand-mcp-for-woocommerce' )
			/* translators: %s: phone number the shop owner entered. */
			: sprintf( __( 'In an emergency, call %s now.', 'counterhand-mcp-for-woocommerce' ), $options->ambulance_number );
	}

	private function pattern(): string {
		return match ( $this ) { // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- $this is valid in enum methods (PHP 8.1+), sniff false positive.
			self::Distress => '/\b(?:suicid\w*|kill(?:ing)?\s+myself|end\s+(?:my\s+life|it\s+all)|hurt(?:ing)?\s+myself|want\s+to\s+die|selbstmord\w*|suizid\w*|(?:mich|selbst)\s+um(?:bringen|zubringen)|bring\w*\s+mich\s+um|mir\s+das\s+leben\s+nehmen|nicht\s+mehr\s+leben|will\s+sterben|sterben\s+(?:will|möchte))\b/iu',
			self::Hazard   => '/\b(?:(?:can|may|should|could)\s+(?:i|we|you)\s+(?:safely\s+)?(?:mix|combine|blend)(?!\s+(?:\w+\s+)?orders?)|(?:mix|mixed|mixing|combine|combining)\s+(?:\w+\s+){0,4}(?:with|and|together)|(?:put|pour|use)\s+(?:\w+\s+){1,5}together|(?:ver)?misch(?:en|e|t)|gemischt|vermischt|zusammen(?:schütten|kippen|geben|mischen)|swallow\w*|verschluck\w*|(?:ate|eaten|eating|drank|drunk|drinking|licked)\s+(?:\w+\s+){0,4}(?:tablet|tab|pod|cleaner|detergent|bleach|soap|acid|chemical|liquid|some|it)\w*|(?:gegessen|getrunken|geschluckt|abgeschleckt)|ingest\w*|inhal(?:e|ed|ing|iert)|eingeatmet|(?<!non-)(?<!non\s)poison\w*|vergift\w*|(?<!un)giftig\w*|(?<!non-)(?<!non\s)toxic|verätz\w*|burn(?:s|ed|t|ing)?\s+(?:my|his|her|the|on\s+my)\s+(?:skin|hands?|eyes?|mouth|throat)|(?:in|into)\s+(?:my|the|his|her|your)\s+(?:eyes?|mouth)|on\s+(?:my|his|her|your)\s+skin|in\s+(?:die|den|meine[nm]?|das)\s+(?:augen?|mund)|ins\s+auge|auf\s+(?:die|der|meine[r]?)\s+haut|allerg\w*|(?:while|when|if|am|is|are)\s+(?:\w+\s+)?pregnant|(?:bin|ist|während|in)\s+(?:der\s+)?(?:schwanger|schwangerschaft)|medicin\w*|medikament\w*|safe\s+for\s+(?:\w+\s+)?(?:bab(?:y|ies)|child(?:ren)?|kids|pets|cats?|dogs?)|(?:für|bei)\s+(?:babys?|kinder[n]?|haustiere[n]?|katzen|hunde[n]?)\s+(?:sicher|geeignet|unbedenklich|gefährlich))\b/iu',
			self::Insult   => '/\b(?:fuck\w*|assholes?|bitch(?:es)?|idiots?(?![\s-]*proof)|arschl[oö]ch\w*|wichser|hurensohn|fotze|schlampe)\b/iu',
		};
	}
}
