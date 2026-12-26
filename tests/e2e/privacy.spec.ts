import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests } from './utils/debug-log';
import { lab, labFind, labSnapshot } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { clearV02Fixture, fixtureDocs, loadSmallFixture, loadV02Fixture } from './utils/fixture';

// SPEC Must never 3 (§12): five downloads by two browsers change one number in the database, set no cookie of
// ours and leave no IP address or user agent in any option, meta or our table. PHPUnit's CounterTest covers the rule.
const AGENTS = [ 'PerfdocsPrivacyBrowserOne/1.0 (X11; Linux)', 'PerfdocsPrivacyBrowserTwo/2.0 (Macintosh)' ];

test.describe( 'Privacy (Must never 3)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		loadSmallFixture();
		loadV02Fixture();
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		clearV02Fixture();
		lab( 'off' );
	} );

	test( 'five downloads by two browsers change only the counter and store nothing about the visitors', async ( { browser, baseURL } ) => {
		const doc = fixtureDocs().find( ( d ) => 'Pump service manual' === d.title );
		expect( doc, 'a public fixture document' ).toBeTruthy();
		const link = `/?perfdocs_doc=${ doc!.id }`;
		const row = doc!.current!;

		const contexts = await Promise.all( AGENTS.map( ( userAgent ) => browser.newContext( { baseURL, userAgent, storageState: { cookies: [], origins: [] } } ) ) );
		// The second browser has a cookie jar from a first visit; it must not matter.
		await contexts[ 1 ].request.get( '/' );

		const before = labSnapshot();
		const cookieHeaders: string[] = [];
		for ( const [ index, context ] of [ 0, 1, 0, 1, 0 ].map( ( i ) => [ i, contexts[ i ] ] as const ) ) {
			const response = await context.request.get( link );
			expect( response.status(), `download ${ index }` ).toBe( 200 );
			cookieHeaders.push( ...response.headersArray().filter( ( h ) => 'set-cookie' === h.name.toLowerCase() ).map( ( h ) => h.value ) );
		}
		const after = labSnapshot();
		const cookies = ( await Promise.all( contexts.map( ( context ) => context.cookies() ) ) ).flat();
		await Promise.all( contexts.map( ( context ) => context.close() ) );

		const expected = before.versions.map( ( version ) => ( version.stored_name === row.stored_name ? { ...version, downloads: String( Number( version.downloads ) + 5 ) } : version ) );
		expect( after.versions, 'the only change: downloads + 5 on one version row' ).toEqual( expected );
		expect( after.tables, 'no table gained or lost a row' ).toEqual( before.tables );
		expect( after.options, 'none of our options changed' ).toEqual( before.options );

		expect( cookieHeaders, 'no Set-Cookie on a download' ).toEqual( [] );
		expect( cookies.filter( ( c ) => /perfdocs/i.test( c.name ) ), 'no cookie of ours' ).toEqual( [] );

		expect( labFind( [ ...AGENTS, '127.0.0.1' ] ), 'no user agent or IP address stored' ).toEqual( [] );
	} );

	// SPEC Must never 3 and 8 over the v0.2 flows: a view, a zip of two, a resumed Range download and the page size
	// choice change nothing but the counters, set no cookie, use no browser storage and ask no other host.
	test( 'the v0.2 flows store nothing about the visitor and send nothing off the site', async ( { browser, baseURL, requestUtils } ) => {
		const docs = fixtureDocs();
		const id = ( title: string ) => docs.find( ( d ) => title === d.title )!.id;
		const grid = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Privacy grid', status: 'publish', content: '<!-- wp:performant/document-library {"layout":"grid","per_page_choice":true,"detail":true} /-->' },
		} );
		const gridPath = new URL( grid.link ).pathname;
		const context = await browser.newContext( { baseURL, userAgent: AGENTS[ 0 ], storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		outboundLogger( 'on' );
		outboundRequests();
		const before = labSnapshot();
		const cookieHeaders: string[] = [];
		page.on( 'response', async ( response ) => {
			cookieHeaders.push( ...( await response.headersArray() ).filter( ( h ) => 'set-cookie' === h.name.toLowerCase() ).map( ( h ) => h.value ) );
		} );

		await page.goto( `${ gridPath }?dl_doc=${ id( 'Pump service manual' ) }` );
		await page.goto( `${ gridPath }?dl_per=50` );
		const range = await context.request.get( `/?perfdocs_doc=${ id( 'Pump service manual' ) }`, { headers: { Range: 'bytes=0-9' } } );
		expect( range.status(), 'a resumed download' ).toBe( 206 );
		const zip = await context.request.get( `/?perfdocs_zip=${ id( 'Pump installation manual' ) },${ id( 'Pump price list' ) }` );
		expect( zip.status(), 'the zip of two' ).toBe( 200 );
		cookieHeaders.push( ...[ range, zip ].flatMap( ( r ) => r.headersArray().filter( ( h ) => 'set-cookie' === h.name.toLowerCase() ).map( ( h ) => h.value ) ) );

		await page.goto( `${ gridPath }?dl_per=50` );
		// Core's own emoji check keeps one sessionStorage key on every front-end page; it is not ours and not about the visitor.
		const storage = await page.evaluate( () => ( {
			local: Object.keys( window.localStorage ),
			session: Object.keys( window.sessionStorage ).filter( ( key ) => 'wpEmojiSettingsSupports' !== key ),
		} ) );
		const after = labSnapshot();
		const cookies = await context.cookies();
		await context.close();
		const outbound = outboundRequests().filter( ( request ) => ! request.loopback );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ grid.id }`, params: { force: true } } );

		// Only the downloads columns may differ; every other value of every version row is as it was.
		const stripped = ( rows: typeof before.versions ) => rows.map( ( row ) => ( { ...row, downloads: '' } ) );
		expect( stripped( after.versions ), 'only the downloads counters changed' ).toEqual( stripped( before.versions ) );
		after.versions.forEach( ( row, index ) => expect( Number( row.downloads ), `downloads of ${ row.stored_name }` ).toBeGreaterThanOrEqual( Number( before.versions[ index ].downloads ) ) );
		expect( after.versions.reduce( ( sum, row ) => sum + Number( row.downloads ), 0 ), 'the counter rose' ).toBeGreaterThan( before.versions.reduce( ( sum, row ) => sum + Number( row.downloads ), 0 ) );
		expect( after.tables, 'no table, user meta or other row gained' ).toEqual( before.tables );
		expect( after.options, 'none of our options changed' ).toEqual( before.options );
		expect( cookieHeaders, 'no Set-Cookie' ).toEqual( [] );
		expect( cookies.filter( ( c ) => /perfdocs/i.test( c.name ) ), 'no cookie of ours' ).toEqual( [] );
		expect( storage, 'no key of ours (core\'s wpEmojiSettingsSupports excepted) in localStorage or sessionStorage' ).toEqual( { local: [], session: [] } );
		expect( labFind( [ AGENTS[ 0 ], '127.0.0.1' ] ), 'no user agent or IP address stored' ).toEqual( [] );
		expect( outbound, 'no request to any host' ).toEqual( [] );
	} );
} );
