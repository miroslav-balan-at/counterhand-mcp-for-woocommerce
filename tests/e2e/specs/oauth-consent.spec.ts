import { randomBytes } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { listToolNames, mcpCall } from '../support/mcp';
import { anonymousContext, authorizationUrl, connect, discover, exchangeCode, pkcePair, REDIRECT_URI, runConsent, uniqueClientId } from '../support/oauth';
import { patchSettings, shopManagerStatePath } from '../support/store';

const state = () => randomBytes( 16 ).toString( 'base64url' );

test.describe( 'OAuth consent', () => {
	test( 'an unauthenticated MCP request is refused with a pointer to the resource metadata', async ( { baseURL } ) => {
		const client = await anonymousContext( baseURL as string );
		const discovery = await discover( client );

		const response = await mcpCall( client, discovery.resource, null, 'tools/list' );

		expect( response.status() ).toBe( 401 );
		expect( response.headers()[ 'www-authenticate' ] ).toContain( 'resource_metadata=' );
		await client.dispose();
	} );

	test( 'a client that asks for what the challenge names is offered the writes the store switched on', async ( { page, baseURL } ) => {
		const restore = patchSettings( { products_write: true } );
		const client = await anonymousContext( baseURL as string );
		try {
			const discovery = await discover( client );
			const challenge = ( await mcpCall( client, discovery.resource, null, 'tools/list' ) ).headers()[ 'www-authenticate' ];
			const scopes = ( /scope="([^"]*)"/.exec( challenge )?.[ 1 ] ?? '' ).split( ' ' );
			const metadataUrl = /resource_metadata="([^"]+)"/.exec( challenge )?.[ 1 ] as string;

			expect( scopes ).toEqual( ( await ( await client.get( metadataUrl ) ).json() ).scopes_supported );
			expect( scopes ).toContain( 'products:write' );
			expect( scopes, 'a group switched off is not challenged for' ).not.toContain( 'coupons:read' );

			await page.goto( authorizationUrl( discovery, { scopes, verifierChallenge: pkcePair().challenge, state: state() } ) );
			await expect( page.locator( 'input[value="products:write"]' ) ).toBeEnabled();
			await expect( page.locator( 'input[value="products:write"]' ), 'offered, but the person ticks it' ).not.toBeChecked();
			await expect( page.locator( 'input[value="products:read"]' ) ).toBeChecked();
			await expect( page.getByText( 'Not requested' ) ).toHaveCount( 0 );
		} finally {
			await client.dispose();
			restore();
		}
	} );

	test( 'the admin narrows the grant, and the token reaches exactly what was approved', async ( { page, baseURL } ) => {
		const client = await anonymousContext( baseURL as string );
		const discovery = await discover( client );
		const { verifier, challenge } = pkcePair();
		const sentState = state();

		const outcome = await runConsent(
			page,
			discovery,
			// coupons:read is switched off in the store, so the screen must offer it disabled.
			{ scopes: [ 'products:read', 'orders:read', 'reports:read', 'coupons:read' ], verifierChallenge: challenge, state: sentState },
			async ( consent ) => {
				await expect( consent.getByRole( 'heading', { name: /work with your store\?/ } ) ).toBeVisible();
				await expect( consent.getByText( 'E2E Test Client' ).first() ).toBeVisible();
				await expect( consent.locator( 'input[value="coupons:read"]' ) ).toBeDisabled();
				await expect( consent.locator( 'input[value="orders:read"]' ) ).toBeChecked();

				await consent.locator( 'input[value="orders:read"]' ).uncheck();
				await consent.getByRole( 'button', { name: 'Approve access' } ).click();
			}
		);

		expect( outcome.state ).toBe( sentState );
		// RFC 9207: the callback names its issuer so a client can detect mix-up.
		expect( outcome.iss ).toBe( discovery.issuer );

		const response = await exchangeCode( client, discovery, outcome.code as string, verifier );
		expect( response.status() ).toBe( 200 );
		const tokens = await response.json();
		expect( tokens.scope.split( ' ' ).sort() ).toEqual( [ 'products:read', 'reports:read' ] );
		expect( tokens.refresh_token, 'a client that declares refresh_token gets one' ).toBeTruthy();

		const tools = await listToolNames( client, discovery.resource, tokens.access_token );
		expect( tools ).toContain( 'list_products' );
		// get_order_totals stays: it is a Reports tool, and reports:read was granted.
		expect( tools ).toContain( 'get_order_totals' );
		expect( tools, 'no Orders tool without orders:read' ).not.toContain( 'list_orders' );
		expect( tools, 'no tool from a disabled group' ).not.toContain( 'get_coupons' );
		await client.dispose();
	} );

	test( 'a code is single-use and bound to its PKCE verifier', async ( { page, baseURL } ) => {
		const client = await anonymousContext( baseURL as string );
		const discovery = await discover( client );
		const { verifier, challenge } = pkcePair();

		const outcome = await runConsent( page, discovery, { scopes: [ 'products:read' ], verifierChallenge: challenge, state: state() }, async ( consent ) => {
			await consent.getByRole( 'button', { name: 'Approve access' } ).click();
		} );

		const wrongVerifier = await exchangeCode( client, discovery, outcome.code as string, pkcePair().verifier );
		expect( wrongVerifier.status() ).toBe( 400 );
		expect( ( await wrongVerifier.json() ).error ).toBe( 'invalid_grant' );

		// The failed attempt consumed the code: a correct retry must not succeed.
		const replay = await exchangeCode( client, discovery, outcome.code as string, verifier );
		expect( replay.status() ).toBe( 400 );
		expect( ( await replay.json() ).error ).toBe( 'invalid_grant' );
		await client.dispose();
	} );

	test( 'denying sends access_denied back with the original state', async ( { page, baseURL } ) => {
		const client = await anonymousContext( baseURL as string );
		const discovery = await discover( client );
		const sentState = state();

		const outcome = await runConsent( page, discovery, { scopes: [ 'products:read' ], verifierChallenge: pkcePair().challenge, state: sentState }, async ( consent ) => {
			await consent.getByRole( 'button', { name: 'Deny' } ).click();
		} );

		expect( outcome.error ).toBe( 'access_denied' );
		expect( outcome.code ).toBeUndefined();
		expect( outcome.state ).toBe( sentState );
		await client.dispose();
	} );

	test( 'a request that cannot go ahead tells a client it can verify, and nobody else', async ( { page, baseURL } ) => {
		const client = await anonymousContext( baseURL as string );
		const discovery = await discover( client );
		const url = ( change: Record< string, string > ) => {
			const authorize = new URL( authorizationUrl( discovery, { scopes: [ 'products:read' ], verifierChallenge: pkcePair().challenge, state: 'kept-state' } ) );
			for ( const [ name, value ] of Object.entries( change ) ) {
				authorize.searchParams.set( name, value );
			}

			return authorize.toString();
		};
		// Nothing listens on the loopback port, so the navigation fails; its request is what a
		// client would receive. A page each, because a failed navigation's error page can still
		// arrive and interrupt the next one.
		const visit = async ( address: string ) => {
			const visitor = await page.context().newPage();
			const callbacks: URL[] = [];
			visitor.on( 'request', ( request ) => {
				if ( request.url().startsWith( REDIRECT_URI ) ) {
					callbacks.push( new URL( request.url() ) );
				}
			} );
			await visitor.goto( address ).catch( () => null );

			return { visitor, callbacks };
		};

		for ( const [ change, error ] of [
			[ { response_type: 'token' }, 'unsupported_response_type' ],
			[ { code_challenge_method: 'plain' }, 'invalid_request' ],
			[ { resource: 'https://other.example.test/mcp' }, 'invalid_target' ],
		] as const ) {
			const { visitor, callbacks } = await visit( url( change ) );
			const callback = callbacks.pop() as URL;
			expect( callback.searchParams.get( 'error' ), JSON.stringify( change ) ).toBe( error );
			expect( callback.searchParams.get( 'state' ) ).toBe( 'kept-state' );
			expect( callback.searchParams.get( 'iss' ) ).toBe( discovery.issuer );
			await visitor.close();
		}

		const { visitor, callbacks } = await visit( url( { response_type: 'token', redirect_uri: 'https://attacker.example.test/callback' } ) );
		await expect( visitor.getByRole( 'heading', { name: 'Incomplete request' } ) ).toBeVisible();
		expect( callbacks ).toEqual( [] );
		await visitor.close();
		await client.dispose();
	} );

	test( 'revoking a connection in wp-admin cuts the token off', async ( { page, baseURL } ) => {
		const clientId = uniqueClientId( 'revoke' );
		const { tokens, discovery } = await connect( page, baseURL as string, [ 'products:read' ], clientId );
		const client = await anonymousContext( baseURL as string );
		expect( ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/list' ) ).status() ).toBe( 200 );

		await page.goto( '/wp-admin/admin.php?page=counterhand-mcp-connect&view=connections' );
		const row = page.getByRole( 'row' ).filter( { hasText: new URL( clientId ).host } );
		await expect( row ).toHaveCount( 1 );
		await row.getByRole( 'button', { name: 'Revoke' } ).click();
		await expect( page ).toHaveURL( /counterhand_revoked=1/ );

		expect( ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/list' ) ).status() ).toBe( 401 );
		await client.dispose();
	} );

	test( 'a shop manager reaches the consent screen, because consent follows manage_woocommerce', async ( { browser, baseURL } ) => {
		const context = await browser.newContext( { baseURL, storageState: shopManagerStatePath } );
		const page = await context.newPage();
		const client = await anonymousContext( baseURL as string );
		const discovery = await discover( client );

		const outcome = await runConsent( page, discovery, { scopes: [ 'products:read' ], verifierChallenge: pkcePair().challenge, state: state() }, async ( consent ) => {
			await expect( consent.getByRole( 'button', { name: 'Approve access' } ) ).toBeVisible();
			await consent.getByRole( 'button', { name: 'Deny' } ).click();
		} );

		expect( outcome.error ).toBe( 'access_denied' );
		await context.close();
		await client.dispose();
	} );
} );
