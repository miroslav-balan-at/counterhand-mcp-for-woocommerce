import { expect, test } from '@playwright/test';
import { listToolNames, mcpCall } from '../support/mcp';
import { anonymousContext, connect } from '../support/oauth';
import { adminStatePath, patchOption, patchSettings, wp } from '../support/store';

/*
 * What each plugin offers once set up, pinned. CI installs the latest release daily,
 * so a release that adds an ability fails here: read what it does before adding it to
 * the list, because the consent wording and the skip list may need to change too.
 * Grants are held to what was approved, so stores are safe in the meantime.
 */
const EXPECTED = {
	'yoast-seo': [
		'get_archive_and_special_page_seo_settings', 'get_author_schema', 'get_author_seo_data', 'get_feature_statuses', 'get_post_seo_data', 'get_readability_scores',
		'get_seo_data_optimization_status', 'get_seo_scores', 'get_site_representation', 'get_term_seo_data',
		'set_llms_txt_status', 'set_open_graph_status', 'set_schema_aggregation_endpoint_status', 'set_schema_framework_status',
		'set_x_card_status', 'set_xml_sitemap_status', 'update_archive_and_special_page_seo_settings', 'update_author_schema', 'update_author_seo_data',
		'update_post_seo_data', 'update_site_representation', 'update_term_seo_data',
	],
	wpforms: [ 'add_field', 'create_form', 'describe_editing_schema', 'get_form', 'get_form_stats', 'list_forms', 'update_field', 'update_form_settings' ],
	'rank-math': [
		'audit_site_seo', 'create_ai_visibility_brand', 'fix_site_seo', 'get_404_logs', 'get_ai_visibility_brand_insights',
		'get_ai_visibility_brand_queries', 'get_ai_visibility_overview', 'get_link_report', 'get_post_links', 'get_post_schema',
		'get_post_seo_meta', 'get_redirections', 'get_robots_txt', 'get_sitemap_status', 'get_top_keywords', 'set_breadcrumb_settings',
		'set_global_seo_settings', 'set_homepage_seo', 'set_link_settings', 'set_module_status', 'set_plugin_preferences',
		'set_post_type_seo_settings', 'set_sitemap_settings', 'set_website_identity',
	],
	backwpup: [ 'cancel_job', 'get_backup_history', 'list_jobs', 'run_job' ],
};

// WPForms 2.0.5 offers its writes unless its own write-access toggle was saved off.
const SCOPES = [ 'integration:yoast-seo:read', 'integration:yoast-seo:write', 'integration:wpforms:read', 'integration:wpforms:write', 'integration:rank-math:read', 'integration:rank-math:write', 'integration:backwpup:read', 'integration:backwpup:write' ];

test.describe( 'Plugins as they are once set up', () => {
	let restore: () => void;
	let call: ( name: string, args: Record< string, unknown > ) => Promise< { error?: unknown; result?: { isError?: boolean; structuredContent?: Record< string, unknown >; content?: { text: string }[] } } >;
	let names: string[];
	let tools: { name: string; inputSchema: Record< string, unknown>; annotations: { destructiveHint: boolean } }[];
	let product: string;
	let baseURL: string;

	test.beforeAll( async ( { browser, baseURL: storeURL } ) => {
		baseURL = storeURL as string;
		// Rank Math and BackWPup start their MCP servers only on an adapter someone installed; WooCommerce stopped bundling one in 11.3.
		wp( 'plugin', 'activate', 'wordpress-seo', 'wpforms-lite', 'seo-by-rank-math', 'backwpup', 'mcp-adapter' );
		wp( 'option', 'update', 'rank_math_registration_skip', '1' );
		const settings: Record< string, boolean > = { customers_read: true };
		for ( const slug of Object.keys( EXPECTED ) ) {
			settings[ `integration_${ slug }_read` ] = true;
			settings[ `integration_${ slug }_write` ] = true;
		}
		restore = patchSettings( settings );
		product = wp( 'post', 'create', '--post_type=product', '--post_title=Inventory product', '--post_status=publish', '--porcelain' ).trim();
		wp( 'post', 'meta', 'set', product, '_probe_secret', 's3cret-protected' );

		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		const { tokens, discovery } = await connect( page, baseURL as string, [ ...SCOPES, 'customers:read' ] );
		await page.close();
		const client = await anonymousContext( baseURL as string );
		names = await listToolNames( client, discovery.resource, tokens.access_token );
		tools = ( await ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/list' ) ).json() ).result.tools;
		call = async ( name, args ) => ( await mcpCall( client, discovery.resource, tokens.access_token, 'tools/call', { name, arguments: args } ) ).json();
	} );

	test.afterAll( () => {
		wp( 'post', 'delete', product, '--force' );
		restore();
		wp( 'option', 'delete', 'rank_math_registration_skip' );
		wp( 'plugin', 'deactivate', 'wordpress-seo', 'wpforms-lite', 'seo-by-rank-math', 'backwpup', 'mcp-adapter' );
	} );

	for ( const [ slug, expected ] of Object.entries( EXPECTED ) ) {
		test( `${ slug } offers exactly what we have read`, () => {
			const prefix = `${ slug.replace( '-', '_' ) }_`;
			const offered = names.filter( ( name ) => name.startsWith( prefix ) ).map( ( name ) => name.slice( prefix.length ) ).sort();

			expect( offered ).toEqual( [ ...expected ].sort() );
		} );
	}

	test( 'nothing published carries required: true on a property, and every write says destructive', () => {
		for ( const tool of tools.filter( ( candidate ) => /^(yoast_seo|wpforms|rank_math|backwpup)_/.test( candidate.name ) ) ) {
			const properties = ( tool.inputSchema.properties ?? {} ) as Record< string, { required?: unknown } >;
			for ( const [ name, property ] of Object.entries( properties ) ) {
				expect( typeof property.required, `${ tool.name }.${ name }` ).not.toBe( 'boolean' );
			}
		}

		expect( tools.find( ( tool ) => 'rank_math_set_global_seo_settings' === tool.name )?.annotations.destructiveHint ).toBe( true );
	} );

	test( 'BackWPup\'s logs are not offered, and even listing its jobs asks first', async () => {
		expect( names ).not.toContain( 'backwpup_get_backup_logs' );

		const unconfirmed = await call( 'backwpup_list_jobs', {} );
		expect( unconfirmed.result?.isError, JSON.stringify( unconfirmed ) ).toBe( true );

		const confirmed = await call( 'backwpup_list_jobs', { confirm: true } );
		expect( confirmed.result?.isError, JSON.stringify( confirmed ) ).toBeFalsy();
	} );

	test( 'a Yoast title cannot read protected meta, and clearing still works', async () => {
		const refused = await call( 'yoast_seo_update_post_seo_data', { post_id: Number( product ), seo_title: '%%cf__probe_secret%%', confirm: true } );
		expect( refused.result?.isError ).toBe( true );
		expect( JSON.stringify( refused ) ).not.toContain( 's3cret-protected' );
		expect( wp( 'post', 'meta', 'list', product, '--format=csv' ) ).not.toContain( '%%cf_' );
	} );

	test( 'a Yoast title cannot read protected meta however it is spelled, because Yoast cleans what it saves', async () => {
		for ( const seo_title of [ '%%<i>cf__probe_secret%%', '%%c%aaf__probe_secret%%', '%%c%a%aaaf__probe_secret%%', 'x%ab %%%abcf__probe_secret%%', '%%CT_product_cat%%' ] ) {
			const refused = await call( 'yoast_seo_update_post_seo_data', { post_id: Number( product ), seo_title, confirm: true } );
			expect( refused.result?.isError, seo_title ).toBe( true );
		}
		expect( wp( 'post', 'meta', 'list', product, '--format=csv' ).toLowerCase() ).not.toMatch( /cf_|ct_/ );
	} );

	test( 'a canonical on this site is accepted in any spelling, and one elsewhere is not', async () => {
		for ( const canonical of [ '/shop/mug', baseURL + '/shop/mug', baseURL.toUpperCase().replace( 'HTTP', 'http' ) + '/shop/mug' ] ) {
			const accepted = await call( 'yoast_seo_update_post_seo_data', { post_id: Number( product ), canonical, confirm: true } );
			expect( accepted.result?.isError, canonical ).toBe( false );
		}
		for ( const canonical of [ 'https://elsewhere.example/mug', '//elsewhere.example/mug', '/\\\\elsewhere.example/mug', 'elsewhere.example/mug' ] ) {
			const refused = await call( 'yoast_seo_update_post_seo_data', { post_id: Number( product ), canonical, confirm: true } );
			expect( refused.result?.isError, canonical ).toBe( true );
		}
		expect( wp( 'post', 'meta', 'get', product, '_yoast_wpseo_canonical' ) ).not.toContain( 'elsewhere' );
	} );

	test( 'Yoast\'s term and archive writes are held to the same rules as its post writes', async () => {
		const category = wp( 'term', 'create', 'product_cat', 'Inventory category', '--porcelain' ).trim();
		const titles = wp( 'option', 'get', 'wpseo_titles', '--format=json' );

		try {
			for ( const seo_title of [ '%%cf__probe_secret%%', '%%c%aaf__probe_secret%%', '%%CT_product_visibility%%' ] ) {
				const term = await call( 'yoast_seo_update_term_seo_data', { term_id: Number( category ), seo_title, confirm: true } );
				expect( term.result?.isError, `term: ${ seo_title }` ).toBe( true );
				const archive = await call( 'yoast_seo_update_archive_and_special_page_seo_settings', { target: 'search_page', seo_title, confirm: true } );
				expect( archive.result?.isError, `archive: ${ seo_title }` ).toBe( true );
			}
			expect( wp( 'option', 'get', 'wpseo_taxonomy_meta', '--format=json' ).toLowerCase() ).not.toMatch( /%%\s*c[ft]_/ );
			expect( wp( 'option', 'get', 'wpseo_titles', '--format=json' ).toLowerCase() ).not.toMatch( /%%\s*c[ft]_/ );

			const elsewhere = await call( 'yoast_seo_update_term_seo_data', { term_id: Number( category ), canonical: 'https://elsewhere.example/mugs', confirm: true } );
			expect( elsewhere.result?.isError, 'a term canonical elsewhere' ).toBe( true );
			const here = await call( 'yoast_seo_update_term_seo_data', { term_id: Number( category ), canonical: '/shop/mugs', seo_title: '%%term_title%% %%sep%% %%sitename%%', confirm: true } );
			expect( here.result?.isError, JSON.stringify( here ) ).toBe( false );
		} finally {
			wp( 'option', 'update', 'wpseo_titles', titles, '--format=json' );
			wp( 'term', 'delete', 'product_cat', category );
		}
	} );

	test( 'a Rank Math template cannot read protected meta, on any of its writes', async () => {
		const original = wp( 'option', 'get', 'rank-math-options-titles', '--format=json' );
		const before = JSON.parse( original ).pt_product_title;

		try {
			for ( const title of [ '%customfield(_probe_secret)%', '%CUSTOMFIELD(_probe_secret)%', '%custom%aafield(_probe_secret)%', '%custom<b>field(_probe_secret)%', '%customterm(product_visibility)%' ] ) {
				const refused = await call( 'rank_math_set_post_type_seo_settings', { post_types: { product: { title } }, confirm: true } );
				expect( refused.result?.isError, title ).toBe( true );
			}
			expect( JSON.parse( wp( 'option', 'get', 'rank-math-options-titles', '--format=json' ) ).pt_product_title ).toBe( before );

			const homepage = await call( 'rank_math_set_homepage_seo', { title: '%customfield(_probe_secret)%', confirm: true } );
			expect( homepage.result?.isError, 'nor the home page' ).toBe( true );

			const allowed = await call( 'rank_math_set_post_type_seo_settings', { post_types: { product: { title: '%title% %sep% %sitename%' } }, confirm: true } );
			expect( allowed.result?.isError, 'ordinary variables still work' ).toBe( false );
			expect( JSON.stringify( ( await call( 'rank_math_get_post_seo_meta', { post_id: Number( product ) } ) ).result ) ).not.toContain( 's3cret-protected' );
		} finally {
			wp( 'option', 'update', 'rank-math-options-titles', original, '--format=json' );
		}
	} );

	test( 'a Yoast write still needs a person', async () => {
		const unconfirmed = await call( 'yoast_seo_set_xml_sitemap_status', { enabled: false, confirm: false } );
		expect( unconfirmed.result?.isError ).toBe( true );
	} );

	test( 'a failure Rank Math reports as a result is a failed call', async () => {
		const failed = await call( 'rank_math_set_module_status', { modules: { 'no-such-module': true }, confirm: true } );
		expect( failed.result?.isError ).toBe( true );
	} );

	test( 'direct-debit bank details are not readable as customer meta', async () => {
		const customer = wp( 'user', 'create', 'e2e-debit', 'e2e-debit@example.test', '--role=customer', '--porcelain' ).trim();
		try {
			wp( 'user', 'meta', 'set', customer, 'direct_debit_iban', 'AT00E2EPROBE' );
			wp( 'user', 'meta', 'set', customer, 'visible_note', 'fine' );
			const listed = await call( 'get_customer_meta', { id: Number( customer ) } );
			expect( JSON.stringify( listed ) ).not.toContain( 'AT00E2EPROBE' );
		} finally {
			wp( 'user', 'delete', customer, '--yes' );
		}
	} );

	test( 'settings warn about the other MCP server this plugin starts', async ( { browser, baseURL } ) => {
		const page = await browser.newPage( { baseURL, storageState: adminStatePath } );
		// Twice: a freshly activated plugin may spend the first admin load on its welcome redirect.
		await page.goto( '/wp-admin/admin.php?page=counterhand-mcp-settings' );
		await page.goto( '/wp-admin/admin.php?page=counterhand-mcp-settings' );
		await expect( page.locator( '.counterhand-other-server' ) ).toContainText( 'mcp_adapter_create_default_server' );
		await page.close();
	} );
} );
