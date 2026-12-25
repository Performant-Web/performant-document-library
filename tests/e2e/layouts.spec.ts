import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC F7, the grid's main flow, with JavaScript on and off.
test.use( { storageState: { cookies: [], origins: [] } } );

const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';

test.describe( 'Grid layout', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Grid library',
				status: 'publish',
				content: '[performant_document_library layout="grid" grid_columns="2"]',
			},
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'shows cards and filters them', async ( { page } ) => {
		await page.goto( url );
		await expect( page.locator( 'li.perfdocs-card' ) ).toHaveCount( 8 );
		await page.getByLabel( 'All categories' ).selectOption( { label: 'Valves' } );
		await expect( page.locator( 'li.perfdocs-card' ) ).toHaveCount( 3 );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'filters through the form', async ( { page } ) => {
			await page.goto( url );
			await expect( page.locator( 'li.perfdocs-card' ) ).toHaveCount( 8 );
			await page.getByLabel( 'All categories' ).selectOption( { label: 'Valves' } );
			await page.getByRole( 'button', { name: 'Search' } ).click();
			await expect( page.locator( 'li.perfdocs-card' ) ).toHaveCount( 3 );
		} );
	} );
} );

test.describe( 'Folders layout', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Folders library',
				status: 'publish',
				content: '[performant_document_library layout="folders"]',
			},
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	for ( const javaScriptEnabled of [ true, false ] ) {
		test.describe( `JavaScript ${ javaScriptEnabled ? 'on' : 'off' }`, () => {
			test.use( { javaScriptEnabled } );

			test( 'opens Pumps then Series A', async ( { page } ) => {
				await page.goto( url );
				await page.getByRole( 'link', { name: /^Pumps/ } ).click();
				await expect( page.getByRole( 'link', { name: /^Series A/ } ) ).toBeVisible();
				await page.getByRole( 'link', { name: /^Series A/ } ).click();
				await expect( page.locator( 'tbody tr' ) ).toHaveCount( 2 );
				await expect( page ).toHaveURL( /dl_cat=\d+/ );
			} );
		} );
	}
} );
