<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Tokens\Authentication\AuthenticatedAgent;
use Counterhand\Features\Tokens\Domain\ApiScope;
use Counterhand\Features\Tokens\Domain\ApiToken;
use Counterhand\Features\Tokens\Domain\GrantedScopeSet;
use Counterhand\Features\Tokens\Domain\TokenId;
use Counterhand\Features\Tokens\Domain\TokenStatus;

defined( 'ABSPATH' ) || exit;

/** Nobody in particular: no WordPress user, and reads only. */
final class ShopHelperAgent {

	private const TOKEN_ID = 'shophelper000000';

	public static function visitor(): AuthenticatedAgent {
		return new AuthenticatedAgent(
			new ApiToken(
				id: 0,
				token_id: TokenId::try_from_string( self::TOKEN_ID ) ?? throw new \RuntimeException( 'Invalid shop helper token id.' ),
				label: __( 'Shop helper', 'counterhand-mcp-for-woocommerce' ),
				scopes: GrantedScopeSet::from_values( [ ApiScope::ProductsRead->value, ApiScope::ContentRead->value, ApiScope::ShippingRead->value ] ),
				status: TokenStatus::Active,
				owner_user_id: 0,
				created_at: new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ),
				last_used_at: null,
				expires_at: null,
			)
		);
	}
}
