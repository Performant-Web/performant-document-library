import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §10 and §12 (Must never 7): the budgets at 2,000 documents with 3 versions each. Each request is
// made once unmeasured, then 3 times through the perf mu-plugin; the median of the 3 is what counts.
const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';
const SCREEN = '/wp-admin/upload.php?page=performant-document-library';
const REST = '/wp-json/performant-docs/v1/documents?per_page=25';

type Sample = { ours: number; total_ms: number };

/** The median of three measured requests, each value sorted on its own. */
async function measure( client: APIRequestContext, path: string ): Promise< Sample > {
	await client.get( path, { maxRedirects: 0 } );
	perfSamples();
	for ( let i = 0; i < 3; i++ ) {
		const response = await client.get( path, { maxRedirects: 0, headers: { 'X-Perfdocs-Perf': '1' } } );
		expect( response.status(), `${ path } loads` ).toBe( 200 );
	}
	const rows = Object.entries( perfSamples() ).filter( ( [ uri ] ) => uri === path ).flatMap( ( [ , list ] ) => list );
	expect( rows.length, `samples for ${ path }` ).toBe( 3 );
	const middle = ( values: number[] ) => [ ...values ].sort( ( a, b ) => a - b )[ 1 ];
	return { ours: middle( rows.map( ( r ) => r.ours ) ), total_ms: middle( rows.map( ( r ) => r.total_ms ) ) };
}

test.describe( 'Budgets at 2,000 documents', () => {
	test.describe.configure( { timeout: 900_000 } );

	const pageIds: number[] = [];
	const paths: Record< number, string > = {};
	let visitor: APIRequestContext;
	let admin: APIRequestContext;

	test.beforeAll( async ( { requestUtils, baseURL } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_large( 2000 );'` );
		for ( const perPage of [ 25, 100 ] ) {
			const page = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title: `Budget ${ perPage }`, status: 'publish', content: `<!-- wp:performant/document-library {"per_page":${ perPage }} /-->` },
			} );
			pageIds.push( page.id );
			const url = new URL( page.link );
			paths[ perPage ] = url.pathname + url.search;
		}
		visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		perfHarness( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		perfHarness( 'off' );
		await visitor?.dispose();
		await admin?.dispose();
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
		for ( const id of pageIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } );
		}
	} );

	for ( const perPage of [ 25, 100 ] ) {
		test( `library page, ${ perPage } rows: 10 queries of ours or fewer`, async ( {}, testInfo ) => {
			const result = await measure( visitor, paths[ perPage ] );
			await testInfo.attach( 'median.txt', { body: JSON.stringify( result ), contentType: 'text/plain' } );
			console.log( `library ${ perPage } rows median`, result );
			expect( result.ours ).toBeLessThanOrEqual( 10 );
		} );
	}

	test( 'GET /documents, 25 rows: 10 queries of ours, under 200 ms', async ( {}, testInfo ) => {
		const result = await measure( visitor, REST );
		await testInfo.attach( 'median.txt', { body: JSON.stringify( result ), contentType: 'text/plain' } );
		console.log( 'GET /documents median', result );
		expect( result.ours ).toBeLessThanOrEqual( 10 );
		expect( result.total_ms ).toBeLessThan( 200 );
	} );

	test( 'our screen: 12 queries of ours, under 300 ms', async ( {}, testInfo ) => {
		const result = await measure( admin, SCREEN );
		await testInfo.attach( 'median.txt', { body: JSON.stringify( result ), contentType: 'text/plain' } );
		console.log( 'our screen median', result );
		expect( result.ours ).toBeLessThanOrEqual( 12 );
		expect( result.total_ms ).toBeLessThan( 300 );
	} );
} );
