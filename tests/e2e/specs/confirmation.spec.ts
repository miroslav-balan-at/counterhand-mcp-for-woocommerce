import { expect, test, type Browser } from '@playwright/test';
import { mcpCall, statelessCall } from '../support/mcp';
import { anonymousContext, authorizationUrl, connect, discover } from '../support/oauth';
import { adminStatePath, patchOption, patchSettings, wp } from '../support/store';

const FORMS = { elicitation: {} };

test.describe( 'A person decides what moves money or reaches a customer', () => {
	let restore: () => void;
	let product: string;
	let variable: string;
	let order: string;

	test.beforeAll( () => {
		restore = patchSettings( { products_read: true, products_write: true, orders_read: true, orders_write: true, coupons_read: true, coupons_write: true, refunds_read: true, refunds_write: true, variations_read: true, variations_write: true } );
	} );

	test.afterAll( () => restore() );

	test.beforeEach( () => {
		product = wp( 'wc', 'product', 'create', '--name=E2E gated', '--regular_price=10', '--status=publish', '--user=e2e-admin', '--porcelain' ).trim();
		variable = wp( 'wc', 'product', 'create', '--name=E2E gated variable', '--type=variable', '--status=publish', '--attributes=[{"name":"Size","options":["S","M"],"variation":true}]', '--user=e2e-admin', '--porcelain' ).trim();
		order = wp( 'wc', 'shop_order', 'create', '--status=processing', '--user=e2e-admin', '--porcelain' ).trim();
	} );

	test.afterEach( () => {
		wp( 'post', 'delete', product, '--force' );
		wp( 'wc', 'product', 'delete', variable, '--force=true', '--user=e2e-admin' );
		wp( 'wc', 'shop_order', 'delete', order, '--force=true', '--user=e2e-admin' );
	} );

	const price = () => wp( 'post', 'meta', 'get', product, '_regular_price' );
	const variations = () => wp( 'post', 'list', '--post_type=product_variation', `--post_parent=${ variable }`, '--post_status=any', '--format=count' );
	const named = ( name: string ) => wp( 'post', 'list', '--post_type=product', `--title=${ name }`, '--post_status=any', '--field=ID' ).split( /\s+/ ).filter( Boolean );

	async function caller( browser: Browser, baseURL: string ) {
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const { tokens, discovery } = await connect( page, baseURL, [ 'products:read', 'products:write', 'orders:read', 'orders:write', 'coupons:read', 'coupons:write', 'refunds:read', 'refunds:write', 'variations:read', 'variations:write' ] );
		await page.close();
		const client = await anonymousContext( baseURL );

		return {
			legacy: async ( name: string, args: Record< string, unknown > ) => ( await ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args } ) ).json() ),
			forms: async ( name: string, args: Record< string, unknown >, extra: Record< string, unknown > = {} ) => ( await ( await statelessCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args, ...extra }, { capabilities: FORMS } ) ).json() ),
			noForms: async ( name: string, args: Record< string, unknown > ) => ( await ( await statelessCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args } ) ).json() ),
		};
	}

	test( 'each risky write refuses without agreement, and the refusal says what to do', async ( { browser, baseURL } ) => {
		const { legacy } = await caller( browser, baseURL as string );

		for ( const [ name, args ] of [
			[ 'update_product', { id: Number( product ), regular_price: '1' } ],
			[ 'update_product', { id: Number( product ), sale_price: '1' } ],
			[ 'update_product', { id: Number( product ), status: 'publish' } ],
			[ 'update_product', { id: Number( product ), status: 'draft' } ],
			[ 'batch_update_products', { items: [ { id: Number( product ), name: 'E2E batch' }, { id: Number( product ), status: 'private' } ] } ],
			[ 'create_product', { name: 'E2E published', status: 'publish' } ],
			[ 'create_product', { name: 'E2E published', status: 'future', date_created: '2030-01-01T00:00:00' } ],
			[ 'create_product_variation', { product_id: Number( variable ), attributes: [ { name: 'Size', option: 'S' } ], regular_price: '5' } ],
			[ 'update_order_status', { id: Number( order ), status: 'completed' } ],
			[ 'add_order_note', { order_id: Number( order ), note: 'Hello', customer_note: true } ],
			[ 'create_order_refund', { order_id: Number( order ), amount: '1', api_refund: false } ],
			[ 'create_coupon', { code: `e2e-gated-${ Date.now() }`, amount: '5' } ],
		] as const ) {
			const result = ( await legacy( name, args ) ).result;
			expect( result.isError, `${ name } ${ JSON.stringify( args ) }` ).toBe( true );
			expect( result.content[ 0 ].text, name ).toContain( 'Tell the user' );
		}

		expect( price() ).toBe( '10' );
		expect( wp( 'wc', 'shop_order', 'get', order, '--field=status', '--user=e2e-admin' ) ).toBe( 'processing' );
		expect( named( 'E2E published' ), 'nothing was published' ).toEqual( [] );
		expect( wp( 'post', 'get', product, '--field=post_status' ), 'nothing was taken off sale' ).toBe( 'publish' );
		expect( variations(), 'no variation went on sale' ).toBe( '0' );
	} );

	test( 'what is not risky asks nothing, on the same tools', async ( { browser, baseURL } ) => {
		const { legacy } = await caller( browser, baseURL as string );

		expect( ( await legacy( 'update_product', { id: Number( product ), name: 'E2E renamed' } ) ).result.isError ).toBeFalsy();
		expect( ( await legacy( 'add_order_note', { order_id: Number( order ), note: 'For the team', customer_note: false } ) ).result.isError ).toBeFalsy();

		const draft = ( await legacy( 'create_product', { name: 'E2E draft', regular_price: '3' } ) ).result;
		expect( draft.isError, 'a draft is created at once' ).toBeFalsy();
		const drafts = named( 'E2E draft' );
		expect( drafts.map( ( id ) => wp( 'post', 'get', id, '--field=post_status' ) ) ).toEqual( [ 'draft' ] );
		drafts.forEach( ( id ) => wp( 'post', 'delete', id, '--force' ) );

		expect( ( await legacy( 'create_product_variation', { product_id: Number( variable ), attributes: [ { name: 'Size', option: 'M' } ] } ) ).result.isError, 'a variation with no price cannot be bought' ).toBeFalsy();
		expect( variations() ).toBe( '1' );
		expect( ( await legacy( 'update_product', { id: Number( product ), regular_price: '11', confirm: true } ) ).result.isError ).toBeFalsy();
		expect( price() ).toBe( '11' );
	} );

	test( 'a bad argument is an error the model can read, not a protocol failure', async ( { browser, baseURL } ) => {
		const { legacy } = await caller( browser, baseURL as string );

		const wrong = await legacy( 'update_product', { id: 'not a number' } );
		expect( wrong.error ).toBeUndefined();
		expect( wrong.result.isError ).toBe( true );

		expect( ( await legacy( 'no_such_tool', {} ) ).error.code, 'an unknown tool still is one' ).toBe( -32602 );
	} );

	test( 'a client with forms gets a form, and the model cannot approve for the person', async ( { browser, baseURL } ) => {
		const { forms } = await caller( browser, baseURL as string );
		const args = { id: Number( product ), regular_price: '99' };

		const asked = ( await forms( 'update_product', { ...args, confirm: true } ) ).result;
		expect( asked.resultType, 'confirm from the model is ignored' ).toBe( 'input_required' );
		expect( asked.inputRequests.confirm_change.method ).toBe( 'elicitation/create' );
		expect( asked.inputRequests.confirm_change.params.mode ).toBe( 'form' );
		expect( asked.inputRequests.confirm_change.params.message ).toContain( '99' );
		expect( price(), 'nothing yet' ).toBe( '10' );

		const approve = { inputResponses: { confirm_change: { action: 'accept', content: { approve: true } } }, requestState: asked.requestState };

		const declined = ( await forms( 'update_product', args, { ...approve, inputResponses: { confirm_change: { action: 'decline' } } } ) ).result;
		expect( declined.isError ).toBe( true );
		expect( JSON.stringify( declined ) ).toContain( 'did not approve' );
		expect( price() ).toBe( '10' );

		const unticked = ( await forms( 'update_product', args, { ...approve, inputResponses: { confirm_change: { action: 'accept', content: { approve: false } } } } ) ).result;
		expect( unticked.isError ).toBe( true );
		expect( price() ).toBe( '10' );

		expect( ( await forms( 'update_product', { ...args, regular_price: '1' }, approve ) ).error.code, 'an approval of 99 is no approval of 1' ).toBe( -32602 );
		expect( ( await forms( 'update_product', { ...args, id: 999999 }, approve ) ).error.code ).toBe( -32602 );
		expect( ( await forms( 'update_product', args, { ...approve, requestState: `${ asked.requestState }x` } ) ).error.code, 'tampered' ).toBe( -32602 );

		const done = ( await forms( 'update_product', args, approve ) ).result;
		expect( done.isError ).toBeFalsy();
		expect( done.resultType ).toBe( 'complete' );
		expect( price() ).toBe( '99' );

		expect( ( await forms( 'update_product', args, approve ) ).error.code, 'an approval is spent once' ).toBe( -32602 );
	} );

	test( 'a gated field sent as false still needs the person, whatever confirm the model sets', async ( { browser, baseURL } ) => {
		const { forms } = await caller( browser, baseURL as string );
		wp( 'wc', 'product', 'update', product, '--sale_price=8', '--user=e2e-admin' );
		const salePrice = () => wp( 'post', 'meta', 'get', product, '_sale_price' );

		const sent = ( await forms( 'update_product', { id: Number( product ), sale_price: false, confirm: true } ) ).result;

		expect( sent.resultType === 'complete' && ! sent.isError, 'the model could not approve its own change' ).toBe( false );
		expect( salePrice() ).toBe( '8' );
	} );

	test( 'the form shows the price even behind long text, and says when it cuts', async ( { browser, baseURL } ) => {
		const { forms } = await caller( browser, baseURL as string );

		const asked = ( await forms( 'update_product', { id: Number( product ), description: 'x'.repeat( 1500 ), regular_price: '77' } ) ).result;
		const message: string = asked.inputRequests.confirm_change.params.message;

		expect( message ).toContain( '"regular_price":"77"' );
		expect( message ).toMatch( /more characters\)$/ );
	} );

	test( 'two retries with one approval change the store once', async ( { browser, baseURL } ) => {
		const { forms } = await caller( browser, baseURL as string );
		const args = { id: Number( product ), regular_price: '42' };
		const asked = ( await forms( 'update_product', args ) ).result;
		const approve = { inputResponses: { confirm_change: { action: 'accept', content: { approve: true } } }, requestState: asked.requestState };

		const [ first, second ] = await Promise.all( [ forms( 'update_product', args, approve ), forms( 'update_product', args, approve ) ] );
		const spent = [ first, second ].filter( ( reply ) => reply.error?.code === -32602 );

		expect( spent, 'one of the two is refused as already used' ).toHaveLength( 1 );
		expect( price() ).toBe( '42' );
	} );

	test( 'an approval is for one connection only', async ( { browser, baseURL } ) => {
		const one = await caller( browser, baseURL as string );
		const other = await caller( browser, baseURL as string );
		const args = { id: Number( product ), regular_price: '50' };

		const asked = ( await one.forms( 'update_product', args ) ).result;
		const stolen = await other.forms( 'update_product', args, { inputResponses: { confirm_change: { action: 'accept', content: { approve: true } } }, requestState: asked.requestState } );

		expect( stolen.error.code ).toBe( -32602 );
		expect( price() ).toBe( '10' );
	} );

	test( 'a client without forms keeps the confirm argument, and a preview asks nobody', async ( { browser, baseURL } ) => {
		const { noForms, forms } = await caller( browser, baseURL as string );

		expect( ( await noForms( 'update_product', { id: Number( product ), regular_price: '20' } ) ).result.isError ).toBe( true );
		expect( ( await noForms( 'update_product', { id: Number( product ), regular_price: '20', confirm: true } ) ).result.isError ).toBeFalsy();
		expect( price() ).toBe( '20' );

		const preview = ( await forms( 'update_product', { id: Number( product ), regular_price: '30', preview: true } ) ).result;
		expect( preview.resultType ).toBe( 'complete' );
		expect( preview.structuredContent.saved ).toBe( false );
		expect( price() ).toBe( '20' );
	} );

	test( 'the chat parks a price change for the button, and leaves a rename alone', async ( { browser, baseURL } ) => {
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const restoreChat = patchOption( 'counterhand_chat', { provider: 'e2e-scripted', model: 'e2e-model' } );

		await page.goto( '/wp-admin/admin.php?page=counterhand-mcp' );
		await page.locator( '#counterhand-chat-input' ).fill( `set product ${ product } to 77` );
		await page.locator( '#counterhand-chat-send' ).click();
		await expect( page.locator( '.counterhand-confirm' ) ).toContainText( 'Approve this change?' );
		expect( price(), 'nothing until the person approves' ).toBe( '10' );

		await page.locator( '.counterhand-confirm' ).getByRole( 'button', { name: 'Approve' } ).click();
		await expect( page.locator( '#counterhand-chat-log' ) ).toContainText( 'E2E model read the tool result.' );
		expect( price() ).toBe( '77' );

		restoreChat();
		await page.close();
	} );

	test( 'the chat shows every item of a batch before and after, and only an approval saves them', async ( { browser, baseURL } ) => {
		const second = wp( 'wc', 'product', 'create', '--name=E2E gated two', '--regular_price=10', '--status=publish', '--user=e2e-admin', '--porcelain' ).trim();
		const prices = () => [ product, second ].map( ( id ) => wp( 'post', 'meta', 'get', id, '_regular_price' ).trim() );
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const restoreChat = patchOption( 'counterhand_chat', { provider: 'e2e-scripted', model: 'e2e-model' } );
		const ask = async ( to: string ) => {
			await page.goto( '/wp-admin/admin.php?page=counterhand-mcp' );
			await page.evaluate( () => window.sessionStorage.clear() );
			await page.locator( '#counterhand-chat-input' ).fill( `batch set products ${ product },${ second } to ${ to }` );
			await page.locator( '#counterhand-chat-send' ).click();
			await expect( page.locator( '.counterhand-confirm' ) ).toContainText( 'Approve this change?' );
		};
		try {
			await ask( '55' );
			const card = page.locator( '.counterhand-confirm' );
			await expect( card.locator( '.counterhand-confirm__diff' ) ).toContainText( '1. regular_price' );
			await expect( card.locator( '.counterhand-confirm__diff' ) ).toContainText( '2. regular_price' );
			await expect( card.locator( '.counterhand-confirm__diff' ) ).toContainText( '55' );
			expect( prices(), 'a preview saves nothing' ).toEqual( [ '10', '10' ] );

			await card.getByRole( 'button', { name: 'Decline' } ).click();
			await expect( card ).toContainText( 'Declined' );
			expect( prices() ).toEqual( [ '10', '10' ] );

			await ask( '66' );
			await page.locator( '.counterhand-confirm' ).getByRole( 'button', { name: 'Approve' } ).click();
			await expect( page.locator( '#counterhand-chat-log' ) ).toContainText( 'E2E model read the tool result.' );
			expect( prices() ).toEqual( [ '66', '66' ] );
		} finally {
			restoreChat();
			await page.close();
			wp( 'post', 'delete', second, '--force' );
		}
	} );
} );

test.describe( 'Authorization details', () => {
	test( 'the consent screen shows where access goes, and warns about this computer', async ( { browser, baseURL } ) => {
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const discovery = await discover( await anonymousContext( baseURL as string ) );

		await page.goto( authorizationUrl( discovery, { scopes: [ 'products:read' ], verifierChallenge: 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', state: 'a b+c/=' } ) );

		await expect( page.locator( 'body' ) ).toContainText( 'Access goes to' );
		await expect( page.locator( 'body' ) ).toContainText( '127.0.0.1' );
		await expect( page.locator( 'body' ) ).toContainText( 'a program on your own computer' );
		expect( await page.locator( 'input[name="state"]' ).inputValue(), 'returned byte for byte' ).toBe( 'a b+c/=' );
		await page.close();
	} );

	test( 'a request with no credentials gets a clean challenge, and the fallback names itself', async ( { baseURL } ) => {
		const client = await anonymousContext( baseURL as string );

		const pretty = await client.post( '/mcp', { data: { jsonrpc: '2.0', id: 1, method: 'tools/list' } } );
		expect( pretty.status() ).toBe( 401 );
		expect( pretty.headers()[ 'www-authenticate' ] ).not.toContain( 'error=' );
		expect( pretty.headers()[ 'www-authenticate' ] ).toContain( 'scope=' );

		const wrong = await client.post( '/mcp', { data: { jsonrpc: '2.0', id: 1, method: 'tools/list' }, headers: { Authorization: 'Bearer nope' } } );
		expect( wrong.headers()[ 'www-authenticate' ] ).toContain( 'error="invalid_token"' );

		const fallback = await client.post( '/wp-json/counterhand/v1/mcp', { data: { jsonrpc: '2.0', id: 1, method: 'tools/list' } } );
		const metadataUrl = /resource_metadata="([^"]+)"/.exec( fallback.headers()[ 'www-authenticate' ] )?.[ 1 ] as string;
		const metadata = await ( await client.get( metadataUrl ) ).json();
		expect( new URL( metadata.resource ).pathname ).toBe( '/wp-json/counterhand/v1/mcp' );
	} );

	test( 'an origin that may not call is refused even for the wrong method, and a stray cursor is refused', async ( { browser, baseURL } ) => {
		const client = await anonymousContext( baseURL as string );
		const refused = await client.get( '/mcp', { headers: { Origin: 'https://evil.example' } } );
		expect( refused.status() ).toBe( 403 );

		const restore = patchSettings( { products_read: true } );
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const { tokens, discovery } = await connect( page, baseURL as string, [ 'products:read' ] );
		await page.close();
		restore();

		expect( ( await ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/list', { cursor: 'x' } ) ).json() ).error.code ).toBe( -32602 );

		const unknownVersion = await client.post( discovery.resource, { headers: { Authorization: `Bearer ${ tokens.access_token }`, 'MCP-Protocol-Version': '2024-01-01' }, data: { jsonrpc: '2.0', id: 1, method: 'tools/list' } } );
		expect( unknownVersion.status() ).toBe( 400 );
	} );
} );
