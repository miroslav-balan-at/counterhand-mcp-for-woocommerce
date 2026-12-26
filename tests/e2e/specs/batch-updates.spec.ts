import { expect, test, type Browser } from '@playwright/test';
import { mcpCall, statelessCall } from '../support/mcp';
import { anonymousContext, connect } from '../support/oauth';
import { adminStatePath, patchSettings, wp } from '../support/store';

const FORMS = { elicitation: {} };

test.describe( 'A batch is each item through the single-item tool', () => {
	let restore: () => void;
	let products: string[] = [];
	const orders: string[] = [];

	const price = ( id: string ) => wp( 'post', 'meta', 'get', id, '_regular_price' ).trim();
	const status = ( id: string ) => JSON.parse( wp( 'wc', 'shop_order', 'get', id, '--fields=status', '--format=json', '--user=e2e-admin' ) ).status;

	async function caller( browser: Browser, baseURL: string ) {
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const { tokens, discovery } = await connect( page, baseURL, [ 'products:read', 'products:write', 'variations:read', 'variations:write', 'orders:read', 'orders:write', 'changes:read', 'changes:write' ] );
		await page.close();
		const client = await anonymousContext( baseURL );

		return {
			call: async ( name: string, args: Record< string, unknown > ) => ( await ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args } ) ).json() ).result,
			forms: async ( name: string, args: Record< string, unknown >, extra: Record< string, unknown > = {} ) => ( await ( await statelessCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args, ...extra }, { capabilities: FORMS } ) ).json() ).result,
		};
	}

	test.beforeAll( () => {
		restore = patchSettings( { products_read: true, products_write: true, variations_read: true, variations_write: true, orders_read: true, orders_write: true, changes_read: true, changes_write: true } );
	} );

	test.beforeEach( () => {
		products = [ 'one', 'two' ].map( ( name ) => wp( 'wc', 'product', 'create', `--name=E2E batch ${ name }`, '--regular_price=10', '--status=publish', '--user=e2e-admin', '--porcelain' ).trim() );
	} );

	test.afterEach( () => {
		for ( const id of products ) {
			wp( 'post', 'delete', id, '--force' );
		}
	} );

	test.afterAll( () => {
		for ( const order of orders ) {
			wp( 'wc', 'shop_order', 'delete', order, '--force=true', '--user=e2e-admin' );
		}
		restore();
	} );

	test( 'prices in a batch wait for one confirmation, can be previewed, and each saved item can be undone', async ( { browser, baseURL } ) => {
		const { call } = await caller( browser, baseURL as string );
		const items = [ { id: Number( products[ 0 ] ), regular_price: '12' }, { id: Number( products[ 1 ] ), regular_price: '13' } ];

		const unconfirmed = await call( 'batch_update_products', { items } );
		expect( unconfirmed.isError ).toBe( true );
		expect( products.map( price ) ).toEqual( [ '10', '10' ] );

		const preview = ( await call( 'batch_update_products', { items, preview: true } ) ).structuredContent;
		expect( preview.results.map( ( result: { saved: boolean } ) => result.saved ) ).toEqual( [ false, false ] );
		expect( preview.results[ 1 ].changes ).toEqual( [ { field: 'regular_price', before: '10', after: '13' } ] );
		expect( products.map( price ), 'a preview saves nothing' ).toEqual( [ '10', '10' ] );

		const spelled = ( await call( 'batch_update_products', { items, preview: 'true' } ) ).structuredContent;
		expect( spelled.results[ 0 ].changes, 'a preview sent as text is still a preview' ).toEqual( [ { field: 'regular_price', before: '10', after: '12' } ] );
		expect( products.map( price ), 'and saves nothing' ).toEqual( [ '10', '10' ] );

		const saved = ( await call( 'batch_update_products', { items, confirm: true } ) ).structuredContent;
		expect( saved.succeeded ).toBe( 2 );
		expect( saved.results[ 0 ].record ).toEqual( { id: items[ 0 ].id, regular_price: '12' } );
		expect( products.map( price ) ).toEqual( [ '12', '13' ] );

		const undone = await call( 'undo_change', { change_id: saved.results[ 0 ].change_id, confirm: true } );
		expect( undone.isError, JSON.stringify( undone ) ).toBeFalsy();
		expect( products.map( price ), 'one item undone, the other kept' ).toEqual( [ '10', '13' ] );
	} );

	test( 'the store clears its product caches once for the whole list, and they are cleared', async ( { browser, baseURL } ) => {
		const { call } = await caller( browser, baseURL as string );
		wp( 'transient', 'set', 'wc_products_onsale', '[1]' );
		wp( 'option', 'update', 'counterhand_e2e_count_cache_clearing', '1' );
		wp( 'option', 'update', 'counterhand_e2e_cache_clearings', '0' );
		try {
			const saved = ( await call( 'batch_update_products', { items: products.map( ( id ) => ( { id: Number( id ), name: `E2E batch renamed ${ id }` } ) ) } ) ).structuredContent;
			expect( saved.succeeded ).toBe( 2 );
			expect( Number( wp( 'option', 'get', 'counterhand_e2e_cache_clearings' ).trim() ), 'WooCommerce clears it twice per save without the deferral' ).toBe( 1 );
			expect( wp( 'transient', 'get', 'wc_products_onsale' ).trim() ).toBe( '' );
		} finally {
			wp( 'option', 'delete', 'counterhand_e2e_count_cache_clearing' );
			wp( 'option', 'delete', 'counterhand_e2e_cache_clearings' );
		}
	} );

	test( 'one invalid item means nothing is saved, and an item the store refuses is named while the rest are saved', async ( { browser, baseURL } ) => {
		const { call } = await caller( browser, baseURL as string );

		const invalid = await call( 'batch_update_products', { items: [ { id: Number( products[ 0 ] ), name: 'Renamed' }, { id: { not: 'an id' }, name: 'x' } ] } );
		expect( invalid.isError ).toBe( true );
		expect( invalid.content[ 0 ].text ).toContain( '[1]' );
		expect( wp( 'post', 'get', products[ 0 ], '--field=post_title' ).trim() ).toBe( 'E2E batch one' );

		const partial = ( await call( 'batch_update_products', { items: [ { id: 999999, name: 'Ghost' }, { id: Number( products[ 1 ] ), name: 'Renamed' } ] } ) ).structuredContent;
		expect( partial.failed ).toBe( 1 );
		expect( partial.results[ 0 ] ).toMatchObject( { index: 0, saved: false } );
		expect( partial.results[ 1 ] ).toMatchObject( { index: 1, saved: true } );
		expect( wp( 'post', 'get', products[ 1 ], '--field=post_title' ).trim() ).toBe( 'Renamed' );
	} );

	test( 'a client with forms shows the person every item, and its approval covers exactly that list', async ( { browser, baseURL } ) => {
		const { forms } = await caller( browser, baseURL as string );
		const items = [ { id: Number( products[ 0 ] ), regular_price: '21' }, { id: Number( products[ 1 ] ), regular_price: '22' } ];

		const asked = await forms( 'batch_update_products', { items, confirm: true } );
		expect( asked.resultType ).toBe( 'input_required' );
		const message = asked.inputRequests.confirm_change.params.message;
		expect( message ).toContain( '1. ' );
		expect( message ).toContain( '"regular_price":"22"' );
		expect( products.map( price ) ).toEqual( [ '10', '10' ] );

		const approve = { inputResponses: { confirm_change: { action: 'accept', content: { approve: true } } }, requestState: asked.requestState };
		const changed = await forms( 'batch_update_products', { items: [ items[ 0 ], { ...items[ 1 ], regular_price: '1' } ] }, approve );
		expect( changed, 'an approval of one list is none of another' ).toBeUndefined();

		const done = await forms( 'batch_update_products', { items }, approve );
		expect( done.isError, JSON.stringify( done ) ).toBeFalsy();
		expect( products.map( price ) ).toEqual( [ '21', '22' ] );
	} );

	test( 'a list sent as text, with a nested list as text, is stored as update_product would store it', async ( { browser, baseURL } ) => {
		const { call } = await caller( browser, baseURL as string );
		const category = wp( 'wc', 'product_cat', 'create', `--name=E2E batch ${ Date.now() }`, '--user=e2e-admin', '--porcelain' ).trim();
		const categories = ( id: string ) => JSON.parse( wp( 'wc', 'product', 'get', id, '--fields=categories', '--format=json', '--user=e2e-admin' ) ).categories.map( ( term: { id: number } ) => term.id );

		try {
			const items = JSON.stringify( [ { id: Number( products[ 0 ] ), categories: JSON.stringify( [ { id: Number( category ) } ] ) } ] );
			const saved = await call( 'batch_update_products', { items } );

			expect( saved.isError, JSON.stringify( saved ) ).toBeFalsy();
			expect( categories( products[ 0 ] ) ).toEqual( [ Number( category ) ] );
		} finally {
			wp( 'wc', 'product_cat', 'delete', category, '--force=true', '--user=e2e-admin' );
		}
	} );

	test( 'variation prices change under their own product, after one confirmation', async ( { browser, baseURL } ) => {
		const { call } = await caller( browser, baseURL as string );
		const parent = wp( 'wc', 'product', 'create', '--name=E2E batch variable', '--type=variable', '--attributes=[{"name":"Size","options":["S","M"],"variation":true}]', '--user=e2e-admin', '--porcelain' ).trim();
		products.push( parent );
		const variations = [ 'S', 'M' ].map( ( size ) => wp( 'wc', 'product_variation', 'create', parent, '--regular_price=10', `--attributes=[{"name":"Size","option":"${ size }"}]`, '--user=e2e-admin', '--porcelain' ).trim() );
		const items = variations.map( ( id, index ) => ( { product_id: Number( parent ), id: Number( id ), regular_price: String( 30 + index ) } ) );

		expect( ( await call( 'batch_update_product_variations', { items } ) ).isError ).toBe( true );
		expect( variations.map( price ) ).toEqual( [ '10', '10' ] );

		const saved = ( await call( 'batch_update_product_variations', { items, confirm: true } ) ).structuredContent;
		expect( saved.succeeded, JSON.stringify( saved ) ).toBe( 2 );
		expect( variations.map( price ) ).toEqual( [ '30', '31' ] );
	} );

	test( 'order statuses change together after one confirmation', async ( { browser, baseURL } ) => {
		const { call } = await caller( browser, baseURL as string );
		const ids = [ 0, 1 ].map( () => {
			const id = wp( 'wc', 'shop_order', 'create', '--status=pending', `--line_items=[{"product_id":${ products[ 0 ] },"quantity":1}]`, '--user=e2e-admin', '--porcelain' ).trim();
			orders.push( id );

			return id;
		} );
		const items = ids.map( ( id ) => ( { id: Number( id ), status: 'on-hold' } ) );

		expect( ( await call( 'batch_update_order_statuses', { items } ) ).isError ).toBe( true );
		expect( ids.map( status ) ).toEqual( [ 'pending', 'pending' ] );

		const saved = await call( 'batch_update_order_statuses', { items, confirm: true } );
		expect( saved.isError, JSON.stringify( saved ) ).toBeFalsy();
		expect( ids.map( status ) ).toEqual( [ 'on-hold', 'on-hold' ] );
	} );
} );
