import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { lab, labSet } from './utils/lab';

// SPEC F5, the main flow: a page holding the block, JavaScript off (library.js is the next issue).
test.use( { javaScriptEnabled: false, storageState: { cookies: [], origins: [] } } );

const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';

test.describe( 'Library on a page', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'lists, filters, searches and downloads', async ( { page, request } ) => {
		await page.goto( url );
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );

		await page.getByLabel( 'All categories' ).selectOption( { label: 'Pumps' } );
		await page.getByRole( 'button', { name: 'Search' } ).click();
		await expect( page ).toHaveURL( /dl_cat=/ );
		await expect( page.locator( '.perfdocs-table tbody tr' ) ).toHaveCount( 5 );

		await page.goto( url + ( url.includes( '?' ) ? '&' : '?' ) + 'dl_s=ab-1234' );
		await expect( page.locator( '.perfdocs-table tbody tr' ) ).toHaveCount( 1 );

		await page.getByLabel( 'Search documents' ).fill( 'zzzz' );
		await page.getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdocs-results' ) ).toContainText( 'No documents match' );
		await page.getByRole( 'link', { name: 'Clear' } ).click();
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );

		await page.getByLabel( 'Sort by' ).selectOption( 'date' );
		await page.getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdocs-table tbody tr' ).first() ).toContainText( 'Valve data sheet' );

		const href = await page.locator( '.perfdocs-table tbody tr a' ).first().getAttribute( 'href' );
		expect( ( await request.get( href as string ) ).status() ).toBe( 200 );
	} );
} );

test.describe( 'Library with JavaScript', () => {
	test.use( { javaScriptEnabled: true } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_large( 30 );'` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Library JS', status: 'publish', content: '<!-- wp:performant/document-library {"per_page":10} /-->' },
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		lab( 'off' );
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'filters and pages without a page load', async ( { page } ) => {
		await page.goto( url );
		await page.evaluate( () => {
			( window as any ).perfdocsMarker = 1;
		} );
		await page.getByLabel( 'All categories' ).selectOption( { label: 'Pumps' } );
		await expect( page ).toHaveURL( /dl_cat=/ );
		await expect( page.locator( '.perfdocs-results' ) ).not.toHaveAttribute( 'aria-busy', 'true' );
		// Pumps holds 20 of the 38 documents here: the count and rows must be the filtered ones, not only the address.
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–10 of 20 documents' );
		await expect( page.locator( '.perfdocs-table tbody tr' ) ).toHaveCount( 10 );
		const firstBefore = ( await page.locator( '.perfdocs-table tbody tr' ).first().textContent() )?.trim() ?? '';
		await page.getByRole( 'link', { name: 'Next' } ).click();
		await expect( page ).toHaveURL( /dl_page=2/ );
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 11–20 of 20 documents' );
		await expect.poll( async () => ( await page.locator( '.perfdocs-table tbody tr' ).first().textContent() )?.trim() ).not.toBe( firstBefore );
		expect( await page.evaluate( () => ( window as any ).perfdocsMarker ) ).toBe( 1 );
	} );

	test( 'a refused REST request falls back to a page request', async ( { page } ) => {
		lab( 'on' );
		labSet( { rest_refuse_logged_out: true } );
		await page.goto( url );
		await page.getByLabel( 'Search documents' ).fill( 'ab-1234' );
		await page.getByRole( 'button', { name: 'Search', exact: true } ).click();
		await expect( page ).toHaveURL( /dl_s=ab-1234/ );
		await expect( page.locator( '.perfdocs-table tbody tr' ) ).toHaveCount( 1 );
	} );
} );

test.describe( 'Page size chosen by the visitor', () => {
	test.use( { javaScriptEnabled: true } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Library per page', status: 'publish', content: '[performant_document_library per_page_choice="1"]' },
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'the choice lives in the address only', async ( { page, context } ) => {
		await page.goto( url );
		await page.getByLabel( 'Documents per page' ).selectOption( '10' );
		await expect( page ).toHaveURL( /dl_per=10/ );
		await expect( page.locator( '.perfdocs-results' ) ).not.toHaveAttribute( 'aria-busy', 'true' );
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );
		expect( ( await context.cookies() ).filter( ( c ) => /perfdocs|dl_/.test( c.name ) ) ).toEqual( [] );
		// WordPress core's emoji script keeps one sessionStorage entry of its own; none of ours may exist.
		const keys = await page.evaluate( () => [ ...Object.keys( localStorage ), ...Object.keys( sessionStorage ) ] );
		expect( keys.filter( ( key ) => key !== 'wpEmojiSettingsSupports' ) ).toEqual( [] );
	} );
} );
