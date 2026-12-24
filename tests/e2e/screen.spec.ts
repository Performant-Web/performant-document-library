import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';
import { testsCli } from './utils/debug-log';

const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';

// SPEC F6: Media → Document Library.
test.describe( 'Document Library screen', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'opens from Media for an administrator, with the empty state', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'upload.php' );
		await page.locator( '#menu-media' ).getByRole( 'link', { name: 'Document Library' } ).click();
		await expect( page ).toHaveURL( /upload\.php\?page=performant-document-library/ );
		await expect( page.locator( '.perfdocs-status-grey' ) ).toContainText( 'No documents yet.' );
		await page.getByRole( 'link', { name: 'Add document' } ).click();
		await expect( page ).toHaveURL( /post-new\.php\?post_type=perfdocs_doc/ );
	} );

	test( 'refuses a subscriber and sends a visitor to log in', async ( { browser, requestUtils, baseURL } ) => {
		const login = 'perfdocs-screen-subscriber';
		// A failed earlier run may have left the user behind.
		const stale = await requestUtils.rest( { method: 'GET', path: '/wp/v2/users', params: { search: login, context: 'edit' } } );
		for ( const old of stale ) {
			if ( old.username === login ) {
				await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ old.id }`, params: { force: true, reassign: 1 } } );
			}
		}
		const user = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { username: login, email: `${ login }@example.com`, password: 'Sub-pass-123!', roles: [ 'subscriber' ] },
		} );
		const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const anon = await visitor.request.get( OUR_SCREEN as string, { maxRedirects: 0 } );
		expect( anon.status() ).toBe( 302 );
		expect( anon.headers().location ).toContain( 'wp-login.php' );
		await visitor.close();

		const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( '/wp-login.php' );
		await page.fill( '#user_login', login );
		await page.fill( '#user_pass', 'Sub-pass-123!' );
		await page.click( '#wp-submit' );
		const response = await page.goto( OUR_SCREEN as string );
		expect( response?.status() ).toBe( 403 );
		await context.close();
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
	} );

	test( 'shows the amber missing-files line after a file is deleted by hand', async ( { admin, page, request } ) => {
		testsCli( `wp eval-file ${ FIXTURES } small` );
		try {
			const out = testsCli(
				`wp eval '$d = get_posts( array( "post_type" => "perfdocs_doc", "post_status" => "publish", "numberposts" => 1, "orderby" => "ID" ) )[0]; $v = (array) \\Performant\\DocumentLibrary\\Versions::current( $d->ID ); \\Performant\\DocumentLibrary\\Store::delete( $v["stored_name"] ); echo $d->ID . "|" . $d->post_title . "|" . \\Performant\\DocumentLibrary\\Front\\Download::link( $d->ID );'`
			).trim();
			const [ id, title, link ] = out.split( '|' );
			await request.get( link, { maxRedirects: 0 } );
			await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
			const header = page.locator( '.perfdocs-status-amber' );
			await expect( header ).toContainText( 'missing from the documents folder' );
			await expect( header.getByRole( 'link', { name: title } ) ).toHaveAttribute( 'href', new RegExp( `post=${ id }&` ) );
		} finally {
			testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
			testsCli( `wp eval '\\Performant\\DocumentLibrary\\Status::update( array( "missing" => array() ) );'` );
		}
	} );
} );
