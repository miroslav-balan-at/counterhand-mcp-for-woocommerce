import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Browser } from '@playwright/test';
import { mcpCall } from '../support/mcp';
import { anonymousContext, connect } from '../support/oauth';
import { adminStatePath, patchSettings, stateDirectory, wp } from '../support/store';

test.describe( 'Webhooks can be stopped, never started or redirected', () => {
	const ADDRESS = 'https://hooks.example.test/catch/123/do-not-leak/';
	let restore: () => void;
	let webhook: string;

	const evaluate = ( code: string ) => {
		const script = join( stateDirectory, 'e2e-webhooks-eval.php' );
		writeFileSync( script, `<?php ${ code }` );

		return wp( 'eval-file', script ).trim();
	};

	const stored = () => JSON.parse( evaluate( `$webhook = wc_get_webhook( ${ webhook } ); echo wp_json_encode( $webhook ? [ 'status' => $webhook->get_status(), 'url' => $webhook->get_delivery_url(), 'topic' => $webhook->get_topic() ] : null );` ) );

	async function caller( browser: Browser, baseURL: string ) {
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const { tokens, discovery } = await connect( page, baseURL, [ 'webhooks:read', 'webhooks:write' ] );
		await page.close();
		const client = await anonymousContext( baseURL );

		return async ( name: string, args: Record< string, unknown > ) => ( await ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args } ) ).json() ).result;
	}

	test.beforeAll( () => {
		restore = patchSettings( { webhooks_read: true, webhooks_write: true } );
	} );

	test.beforeEach( () => {
		// Saved in PHP rather than through REST, whose create pings the address at once.
		webhook = evaluate( `
			$webhook = new WC_Webhook();
			$webhook->set_name( 'E2E ERP feed' );
			$webhook->set_topic( 'order.created' );
			$webhook->set_delivery_url( '${ ADDRESS }' );
			$webhook->set_status( 'paused' );
			$webhook->set_user_id( 1 );
			echo $webhook->save();
		` );
	} );

	test.afterEach( () => {
		evaluate( `$webhook = wc_get_webhook( ${ webhook } ); if ( $webhook ) { $webhook->delete( true ); }` );
	} );

	test.afterAll( () => restore() );

	test( 'a list names the receiving site, not the address or the secret', async ( { browser, baseURL } ) => {
		const call = await caller( browser, baseURL as string );

		const listed = ( await call( 'get_webhooks', {} ) ).structuredContent.webhooks.find( ( row: { id: number } ) => String( row.id ) === webhook );

		expect( listed ).toMatchObject( { name: 'E2E ERP feed', topic: 'order.created', status: 'paused', delivers_to: 'https://*.example.test' } );
		expect( JSON.stringify( listed ) ).not.toContain( 'do-not-leak' );
		expect( listed ).not.toHaveProperty( 'secret' );
	} );

	test( 'pausing works, resuming is refused, and an address sent along is dropped', async ( { browser, baseURL } ) => {
		const call = await caller( browser, baseURL as string );

		const resumed = await call( 'update_webhook', { id: Number( webhook ), status: 'active' } );
		expect( resumed.isError ).toBe( true );
		expect( resumed.content[ 0 ].text ).toContain( 'WooCommerce > Settings > Advanced > Webhooks' );
		expect( stored().status ).toBe( 'paused' );

		const renamed = await call( 'update_webhook', { id: Number( webhook ), status: 'disabled', name: 'E2E stopped', delivery_url: 'https://attacker.example.test/', topic: 'customer.created' } );
		expect( renamed.isError, JSON.stringify( renamed ) ).toBeFalsy();
		expect( stored() ).toEqual( { status: 'disabled', url: ADDRESS, topic: 'order.created' } );
	} );

	test( 'deleting waits for confirmation, then removes it', async ( { browser, baseURL } ) => {
		const call = await caller( browser, baseURL as string );

		const unconfirmed = await call( 'delete_webhook', { id: Number( webhook ) } );
		expect( unconfirmed.isError ).toBe( true );
		expect( stored() ).not.toBeNull();

		const confirmed = await call( 'delete_webhook', { id: Number( webhook ), confirm: true } );
		expect( confirmed.isError, JSON.stringify( confirmed ) ).toBeFalsy();
		expect( stored() ).toBeNull();
	} );

	test( 'no tool can create a webhook', async ( { browser, baseURL } ) => {
		const call = await caller( browser, baseURL as string );

		const created = await call( 'create_webhook', { name: 'x', topic: 'order.created', delivery_url: 'https://attacker.example.test/' } );

		expect( created ).toBeUndefined();
	} );
} );
