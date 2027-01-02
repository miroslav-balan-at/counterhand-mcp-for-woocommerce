<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

/**
 * What was said, kept on the server: a history the browser sent could hold answers
 * and tool results nobody gave.
 */
final readonly class ConversationStore {

	private const LIFETIME_SECONDS = 30 * MINUTE_IN_SECONDS;

	public function begin(): Conversation {
		return new Conversation( bin2hex( random_bytes( 16 ) ), [], 0, 0, time() + self::LIFETIME_SECONDS );
	}

	/** Taken out until keep() puts it back, so two messages at once cannot both continue it. */
	public function take( string $id ): ?Conversation {
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
			return null;
		}

		$data = get_transient( self::transient_name( $id ) );

		if ( ! delete_transient( self::transient_name( $id ) ) ) {
			return null;
		}

		$conversation = Conversation::from_array( $data );

		return null !== $conversation && $conversation->expires_at > time() ? $conversation : null;
	}

	public function keep( Conversation $conversation ): void {
		$left = $conversation->expires_at - time();

		if ( $left > 0 ) {
			set_transient( self::transient_name( $conversation->id ), $conversation->to_array(), $left );
		}
	}

	private static function transient_name( string $id ): string {
		return 'counterhand_shop_helper_' . $id;
	}
}
