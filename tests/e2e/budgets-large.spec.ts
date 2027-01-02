import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, testsCli, type PerfSample } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §10 and §12 (Must never 7): the budgets at 2,000 documents with 3 versions each. Each request is
// made once unmeasured, then 3 times through the perf mu-plugin; the median of the 3 is what counts.
const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';
const SCREEN = '/wp-admin/upload.php?page=performant-document-library';
const REST = '/wp-json/performant-docs/v1/documents?per_page=25';
const REST_GRID = '/wp-json/performant-docs/v1/documents?layout=grid&per_page=25';
const CATEGORY = 'Performant\\DocumentLibrary\\DocumentType::CATEGORY';

// SPEC §10 v0.2: the library pages using the new settings, each measured as the visitor sees it. The key names the test.
// `missed` names the agent-filed issue of a budget the product misses today: the test still runs and still asserts the
// SPEC number, marked as an expected failure, so it turns red when the fix lands and the mark goes with the fix.
const V02_PAGES: Record< string, { block: Record< string, unknown >; query?: Record< string, string >; budget: number; missed?: string } > = {
	'grid, 25 rows': { block: { layout: 'grid', per_page: 25 }, budget: 10 },
	'grid, 100 rows': { block: { layout: 'grid', per_page: 100 }, budget: 10 },
	'visitor\'s page size, 25 rows': { block: { per_page_choice: true }, budget: 10 },
	'visitor\'s page size, dl_per=100': { block: { per_page_choice: true }, query: { dl_per: '100' }, budget: 10 },
	'folders, top level': { block: { layout: 'folders' }, budget: 12 },
	'folders, in one category': { block: { layout: 'folders' }, query: { dl_cat: 'pumps' }, budget: 12 },
};

// 2,000 attachments of a few bytes each, marked so afterAll deletes exactly them (our screen's Media Library section).
const ATTACHMENTS_MAKE = `wp eval '$up = wp_upload_dir(); for ( $n = 1; $n <= 2000; $n++ ) { $file = $up["path"] . "/perfdocs-budget-" . $n . ".pdf"; file_put_contents( $file, "%PDF-1.4 " . $n ); $id = wp_insert_attachment( array( "post_title" => "Budget attachment " . $n, "post_mime_type" => "application/pdf", "post_status" => "inherit" ), $file ); update_post_meta( $id, "_perfdocs_budget_fixture", 1 ); }'`;
const ATTACHMENTS_CLEAR = `wp eval 'foreach ( get_posts( array( "post_type" => "attachment", "post_status" => "any", "posts_per_page" => -1, "fields" => "ids", "meta_key" => "_perfdocs_budget_fixture" ) ) as $id ) { wp_delete_attachment( $id, true ); }'`;

// `query_ms` and `slowest` are read from the sample with the median time, so a missed time budget names its slow query.
type Sample = { ours: number; total_ms: number; query_ms?: number; slowest?: PerfSample[ 'slowest' ] };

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
	const byTime = [ ...rows ].sort( ( a, b ) => a.total_ms - b.total_ms )[ 1 ];
	return { ours: middle( rows.map( ( r ) => r.ours ) ), total_ms: middle( rows.map( ( r ) => r.total_ms ) ), query_ms: byTime.query_ms, slowest: byTime.slowest };
}

test.describe( 'Budgets at 2,000 documents', () => {
	test.describe.configure( { timeout: 900_000 } );

	const pageIds: number[] = [];
	const paths: Record< number, string > = {};
	const v02Paths: Record< string, string > = {};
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
		const pumps = testsCli( `wp eval 'echo get_term_by( "name", "Pumps", ${ CATEGORY } )->term_id;'` ).trim();
		for ( const [ name, { block, query } ] of Object.entries( V02_PAGES ) ) {
			const page = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title: `Budget ${ name }`, status: 'publish', content: `<!-- wp:performant/document-library ${ JSON.stringify( block ) } /-->` },
			} );
			pageIds.push( page.id );
			const url = new URL( page.link );
			for ( const [ key, value ] of Object.entries( query ?? {} ) ) {
				url.searchParams.set( key, value === 'pumps' ? pumps : value );
			}
			v02Paths[ name ] = url.pathname + url.search;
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

	for ( const [ name, { budget, missed } ] of Object.entries( V02_PAGES ) ) {
		test( `library page, ${ name }: ${ budget } queries of ours or fewer`, async ( {}, testInfo ) => {
			test.fail( !! missed, `budget missed today, filed as ${ missed }` );
			const result = await measure( visitor, v02Paths[ name ] );
			await testInfo.attach( 'median.txt', { body: JSON.stringify( result ), contentType: 'text/plain' } );
			console.log( `library ${ name } median`, result );
			expect( result.ours ).toBeLessThanOrEqual( budget );
		} );
	}

	test( 'GET /documents?layout=grid, 25 rows: 10 queries of ours', async ( {}, testInfo ) => {
		const result = await measure( visitor, REST_GRID );
		await testInfo.attach( 'median.txt', { body: JSON.stringify( result ), contentType: 'text/plain' } );
		console.log( 'GET /documents grid median', result );
		expect( result.ours ).toBeLessThanOrEqual( 10 );
	} );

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

	test.describe( 'with 2,000 attachments in the Media Library', () => {
		test.beforeAll( () => {
			testsCli( ATTACHMENTS_MAKE );
		} );

		test.afterAll( () => {
			testsCli( ATTACHMENTS_CLEAR );
		} );

		test( 'our screen with the Media Library section: 14 queries of ours, under 300 ms', async ( {}, testInfo ) => {
			const result = await measure( admin, SCREEN );
			await testInfo.attach( 'median.txt', { body: JSON.stringify( result ), contentType: 'text/plain' } );
			console.log( 'our screen with 2,000 attachments median', result );
			expect( result.ours ).toBeLessThanOrEqual( 14 );
			expect( result.total_ms ).toBeLessThan( 300 );
		} );
	} );
} );
