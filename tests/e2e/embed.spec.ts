import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC F5 and F4: the block, the shortcodes, and two libraries on one page (QUALITY §2).
const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';
const ROWS = '.perfdocs-table tbody tr';

// What these specs publish is deleted at the end: a leftover post with the shortcode is listed on the
// home page, where it adds a query when the plugin is active, and the front-end budget spec in the
// same run (tests/e2e/org/frontend-zero.spec.ts) would read that as ours (nightly #109).
const created: { type: 'posts' | 'pages'; id: number }[] = [];

function track( type: 'posts' | 'pages', id: number | string ): void {
	created.push( { type, id: Number( id ) } );
}

test.afterAll( async ( { requestUtils } ) => {
	for ( const { type, id } of created.splice( 0 ) ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/${ type }/${ id }`, params: { force: true } } );
	}
} );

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
		track( 'pages', page.id );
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

// Paging needs more rows than the 10-a-page minimum: the large fixture splits 30 documents 15 and 15.
test.describe( 'Two libraries on one page, paging', () => {
	test.use( { javaScriptEnabled: true, storageState: { cookies: [], origins: [] } } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_large( 30 );'` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Two paged libraries',
				status: 'publish',
				content:
					'<!-- wp:performant/document-library {"categories":"Pumps","per_page":10} /-->\n' +
					'<!-- wp:performant/document-library {"categories":"Valves","per_page":10} /-->',
			},
		} );
		track( 'pages', page.id );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'a page link in the second block leaves the first block unchanged', async ( { page } ) => {
		await page.goto( url );
		const pumps = page.locator( '[data-perfdocs-library]' ).nth( 0 );
		const valves = page.locator( '[data-perfdocs-library]' ).nth( 1 );

		await expect( pumps.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–10 of 15 documents' );
		await expect( valves.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–10 of 15 documents' );
		const before = await pumps.locator( ROWS ).allTextContents();

		await valves.getByRole( 'link', { name: 'Next' } ).click();
		await expect( valves.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 11–15 of 15 documents' );
		await expect( pumps.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–10 of 15 documents' );
		await expect( pumps.locator( ROWS ) ).toHaveText( before );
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
		const draft = await requestUtils.createPage( { title: 'Editor library', content: '', status: 'draft' } );
		track( 'pages', draft.id );
		await admin.editPost( draft.id );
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
		track( 'pages', page.id );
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

function activeTheme(): string {
	return testsCli( 'wp theme list --status=active --field=name' ).trim();
}

test.describe( 'Library in a block theme', () => {
	test.use( { javaScriptEnabled: true, storageState: { cookies: [], origins: [] } } );

	let url = '';
	let previous = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		previous = activeTheme();
		testsCli( 'wp theme activate twentytwentyfive' );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Block theme library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
		} );
		track( 'pages', page.id );
		url = page.link;
	} );

	test.afterAll( async () => {
		if ( previous ) {
			testsCli( `wp theme activate ${ previous }` );
		}
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'renders the count line and searches under Twenty Twenty-Five', async ( { page } ) => {
		await page.goto( url );
		await expect( page.locator( 'body.theme-twentytwentyfive, .wp-site-blocks' ).first() ).toBeAttached();
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );
		await page.getByLabel( 'Search documents' ).fill( 'ab-1234' );
		await page.getByRole( 'button', { name: 'Search', exact: true } ).click();
		await expect( page.locator( ROWS ) ).toHaveCount( 1 );
	} );
} );

test.describe( 'Library in the classic editor, with a search', () => {
	test.use( { javaScriptEnabled: true, storageState: { cookies: [], origins: [] } } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/posts',
			data: { title: 'Classic post', status: 'publish', content: { raw: '<p>All documents:</p>\n[performant_document_library]' } },
		} );
		track( 'posts', page.id );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'the shortcode renders and searches', async ( { page } ) => {
		await page.goto( url );
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );
		await page.getByLabel( 'Search documents' ).fill( 'ab-1234' );
		await page.getByRole( 'button', { name: 'Search', exact: true } ).click();
		await expect( page.locator( ROWS ) ).toHaveCount( 1 );
	} );
} );

function elementorInstalled(): boolean {
	try {
		testsCli( 'wp plugin is-installed elementor' );
		return true;
	} catch {
		return false;
	}
}

test.describe( 'Library in Elementor’s shortcode widget', () => {
	test.use( { javaScriptEnabled: true, storageState: { cookies: [], origins: [] } } );

	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		if ( ! elementorInstalled() ) {
			return;
		}
		await setPluginStatus( requestUtils, 'active' );
		testsCli( 'wp plugin activate elementor' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const data = JSON.stringify( [
			{
				id: 'a1b2c3d4',
				elType: 'container',
				settings: {},
				elements: [ { id: 'e5f6a7b8', elType: 'widget', widgetType: 'shortcode', settings: { shortcode: '[performant_document_library]' }, elements: [] } ],
			},
		] );
		const id = testsCli(
			`wp post create --post_type=page --post_status=publish --post_title='Elementor library' --porcelain --meta_input='${ JSON.stringify( {
				_elementor_edit_mode: 'builder',
				_elementor_data: data,
			} ) }'`
		).trim();
		track( 'pages', id );
		url = `/?page_id=${ id }`;
	} );

	test.afterAll( async () => {
		if ( ! elementorInstalled() ) {
			return;
		}
		testsCli( 'wp plugin deactivate elementor' );
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	test( 'the shortcode widget renders and searches', async ( { page } ) => {
		test.skip( ! elementorInstalled(), 'Elementor not in the dev image' );
		await page.goto( url );
		await expect( page.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );
		await page.getByLabel( 'Search documents' ).fill( 'ab-1234' );
		await page.getByRole( 'button', { name: 'Search', exact: true } ).click();
		await expect( page.locator( ROWS ) ).toHaveCount( 1 );
	} );
} );
