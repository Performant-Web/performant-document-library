import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { lab, labFind, labSnapshot } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { clearSmallFixture, fixtureDocs, loadSmallFixture } from './utils/fixture';

// SPEC Must never 3 (§12): five downloads by two browsers change one number in the database, set no cookie of
// ours and leave no IP address or user agent in any option, meta or our table. PHPUnit's CounterTest covers the rule.
const AGENTS = [ 'PerfdocsPrivacyBrowserOne/1.0 (X11; Linux)', 'PerfdocsPrivacyBrowserTwo/2.0 (Macintosh)' ];

test.describe( 'Privacy (Must never 3)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		loadSmallFixture();
	} );

	test.afterAll( () => {
		clearSmallFixture();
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
} );
