import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC F5 and F4: the block, the shortcodes, and two libraries on one page (QUALITY §2).
const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';
const ROWS = '.perfdocs-table tbody tr';

test.describe( 'Two libraries on one page', () => {
	test.use( { javaScriptEnabled: true, storageState: { cookies: [], origins: [] } } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Two libraries',
				status: 'publish',
				content:
					'<!-- wp:performant/document-library {"categories":"Pumps","per_page":10} /-->\n' +
					'<!-- wp:performant/document-library {"categories":"Valves"} /-->',
			},
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'filtering one block leaves the other block unchanged', async ( { page } ) => {
		await page.goto( url );
		// Blocks are in content order: the first is Pumps, the second is Valves.
		const pumps = page.locator( '[data-perfdocs-library]' ).nth( 0 );
		const valves = page.locator( '[data-perfdocs-library]' ).nth( 1 );

		await expect( valves.locator( ROWS ) ).toHaveCount( 3 );
		const before = await valves.locator( ROWS ).allTextContents();

		await pumps.getByLabel( 'Search documents' ).fill( 'zzzz' );
		await pumps.getByRole( 'button', { name: 'Search', exact: true } ).click();
		await expect( pumps.locator( '.perfdocs-results' ) ).toContainText( 'No documents match' );

		await expect( valves.locator( ROWS ) ).toHaveText( before );
	} );
} );

test.describe( 'Library in the block editor', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_large( 30 );'` );
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'the inserted block shows the server render and Documents per page changes it', async ( { requestUtils, admin, editor } ) => {
		const created = await requestUtils.createPage( { title: 'Editor library', content: '', status: 'draft' } );
		await admin.editPost( created.id );
		await editor.insertBlock( { name: 'performant/document-library' } );

		const canvasBox = editor.canvas.locator( '[data-perfdocs-library]' ).first();
		await expect( canvasBox.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–25 of 30 documents' );

		await editor.page.getByLabel( 'Documents per page' ).first().fill( '10' );
		await expect( canvasBox.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–10 of 30 documents' );
		await expect( canvasBox.locator( ROWS ) ).toHaveCount( 10 );
	} );
} );

test.describe( 'Library in a classic-editor post', () => {
	test.use( { javaScriptEnabled: false, storageState: { cookies: [], origins: [] } } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		// Raw content with the shortcode: what a classic editor post holds.
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Classic valves',
				status: 'publish',
				content: '<p>Valves:</p>[performant_document_library categories="valves"]',
			},
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'the shortcode shows the category rows', async ( { page } ) => {
		await page.goto( url );
		await expect( page.locator( ROWS ) ).toHaveCount( 3 );
	} );
} );
