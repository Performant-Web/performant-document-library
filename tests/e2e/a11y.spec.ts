import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { seriousViolations } from './utils/axe';

// SPEC F4, F7 and F10, accessibility: axe-core on each layout and on a document's view, logged out.
test.use( { storageState: { cookies: [], origins: [] } } );

const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';
const LIBRARY = '.perfdocs-library';

test.describe( 'Accessibility of the library', () => {
	const urls: Record< string, string > = {};

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const pages: Record< string, string > = {
			table: '[performant_document_library layout="table"]',
			grid: '[performant_document_library layout="grid"]',
			folders: '[performant_document_library layout="folders"]',
			detail: '<!-- wp:performant/document-library {"detail":true} /-->',
		};
		for ( const [ key, content ] of Object.entries( pages ) ) {
			const created = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title: `A11y ${ key }`, status: 'publish', content },
			} );
			urls[ key ] = created.link;
		}
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	for ( const layout of [ 'table', 'grid', 'folders' ] ) {
		test( `the ${ layout } layout has no serious or critical violation`, async ( { page } ) => {
			await page.goto( urls[ layout ] );
			await expect( page.locator( LIBRARY ) ).toBeVisible();
			expect( await seriousViolations( page, [ LIBRARY ] ) ).toEqual( [] );
		} );
	}

	test( 'a document’s view has no serious or critical violation', async ( { page } ) => {
		await page.goto( urls.detail );
		await page.getByRole( 'link', { name: 'Series A pump datasheet', exact: true } ).click();
		await expect( page.locator( '.perfdocs-detail' ) ).toBeVisible();
		expect( await seriousViolations( page, [ LIBRARY ] ) ).toEqual( [] );
	} );

	test( 'Tab goes through the form to the first row’s link, and results are announced', async ( { page } ) => {
		await page.goto( urls.table );
		await expect( page.locator( '.perfdocs-results' ) ).toHaveAttribute( 'aria-live', 'polite' );
		const describe = () =>
			page.evaluate( () => {
				const el = document.activeElement as HTMLElement | null;
				if ( ! el || ! el.closest( '.perfdocs-library' ) ) {
					return 'outside';
				}
				const tag = el.tagName.toLowerCase();
				return tag === 'input' || tag === 'button' ? `${ tag }:${ el.getAttribute( 'type' ) }` : tag;
			} );
		await page.bringToFront();
		// Start just before the library (the theme's own links are not ours to order), then Tab.
		await page.evaluate( () => {
			const lib = document.querySelector< HTMLElement >( '.perfdocs-library' )!;
			lib.tabIndex = -1;
			lib.focus();
		} );
		await page.keyboard.press( 'Tab' );
		expect( await describe(), 'the search box is first' ).toBe( 'input:search' );
		const stops: string[] = [];
		for ( let i = 0; i < 5; i++ ) {
			await page.keyboard.press( 'Tab' );
			stops.push( await describe() );
		}
		// The category, type and sort selects, Search, then the first row's link.
		expect( stops ).toEqual( [ 'select', 'select', 'select', 'button:submit', 'a' ] );
	} );

	test( 'a folder’s link reads its name and count', async ( { page } ) => {
		await page.goto( urls.folders );
		const link = page.locator( '.perfdocs-folder a' ).first();
		const name = ( await link.locator( '.perfdocs-folder__name' ).textContent() ) ?? '';
		const count = ( await link.locator( '.perfdocs-folder__count' ).textContent() ) ?? '';
		await expect( page.getByRole( 'link', { name: new RegExp( `${ name.trim() }.*${ count.trim().replace( /[()]/g, '\\$&' ) }` ) } ).first() ).toBeVisible();
	} );
} );
