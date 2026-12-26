import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { loadSmallFixture, clearSmallFixture } from '../utils/fixture';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';
import { seriousViolations } from '../utils/axe';

// Org pain suite, a11y (QUALITY §1, §3): axe-core on each of our admin screens, in our own markup only
// (WordPress's screen chrome is not ours to judge). No serious or critical violation.

test.describe( 'Org pain suite: a11y', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		loadSmallFixture();
	} );

	test.afterAll( () => clearSmallFixture() );

	async function check( page: import( '@playwright/test' ).Page, include: string[] ) {
		const present: string[] = [];
		for ( const selector of include ) {
			if ( await page.locator( selector ).count() ) {
				present.push( selector );
			}
		}
		expect( present.length, 'something of ours is on the screen' ).toBeGreaterThan( 0 );
		expect( await seriousViolations( page, present ) ).toEqual( [] );
	}

	test( 'Media → Document Library', async ( { page } ) => {
		await page.goto( OUR_SCREEN as string );
		await check( page, [ '#wpbody-content .wrap' ] );
	} );

	test( 'All documents', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=perfdocs_doc' );
		await check( page, [ '#wpbody-content .wrap' ] );
	} );

	test( 'a document’s edit screen', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=perfdocs_doc' );
		await page.locator( '#the-list a.row-title' ).first().click();
		await page.waitForLoadState( 'domcontentloaded' );
		// Our boxes only; the block editor's chrome is WordPress's.
		await check( page, [ '#perfdocs-document', '#perfdocs-versions' ] );
	} );
} );
