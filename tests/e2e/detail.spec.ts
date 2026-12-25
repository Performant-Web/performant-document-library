import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC F10, the main flow: a library with its own view for each document, JavaScript off.
test.use( { javaScriptEnabled: false, storageState: { cookies: [], origins: [] } } );

const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';

test.describe( 'A document view', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Library detail', status: 'publish', content: '<!-- wp:performant/document-library {"detail":true} /-->' },
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'opens from the title, goes back, and previews an image', async ( { page, request } ) => {
		await page.goto( url );
		await page.getByRole( 'link', { name: 'Series A pump datasheet', exact: true } ).click();
		await expect( page.getByRole( 'heading', { name: 'Series A pump datasheet' } ) ).toBeVisible();
		await expect( page.locator( '.perfdocs-detail' ) ).toContainText( 'PDF' );
		await page.getByRole( 'link', { name: 'Back to the list' } ).click();
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );

		await page.getByRole( 'link', { name: 'Valve drawing', exact: true } ).click();
		const src = await page.locator( '.perfdocs-detail__preview img' ).getAttribute( 'src' );
		const response = await request.get( src as string );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-disposition' ] ).toContain( 'inline' );
	} );
} );
