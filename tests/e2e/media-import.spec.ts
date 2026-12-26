import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// An attachment whose file is a tiny PDF in the uploads folder, made inside the site's own shell.
const MAKE_ATTACHMENT = 'echo -n "%PDF-1.4 media" > /tmp/e2e-media.pdf; wp media import /tmp/e2e-media.pdf --title="__TITLE__" --porcelain';

function documentIds(): string[] {
	return testsCli( 'wp post list --post_type=perfdocs_doc --post_status=any --format=ids' ).trim().split( /\s+/ ).filter( Boolean );
}

// SPEC F15: the Media Library half, the main flow.
test.describe( 'Import from the Media Library', () => {
	let baseline = new Set< string >();
	let attachments: string[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		baseline = new Set( documentIds() );
		attachments = [ 'Media import one', 'Media import two' ].map( ( title ) =>
			testsCli( MAKE_ATTACHMENT.replace( '__TITLE__', title ) ).trim()
		);
	} );

	test.afterAll( () => {
		const created = documentIds().filter( ( id ) => ! baseline.has( id ) );
		if ( created.length > 0 ) {
			testsCli( `wp post delete ${ created.join( ' ' ) } --force` );
		}
		testsCli( `wp post delete ${ attachments.join( ' ' ) } --force` );
	} );

	test( 'an administrator copies two files', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		await page.getByLabel( /Media import one/ ).check();
		await page.getByLabel( /Media import two/ ).check();
		await page.getByRole( 'button', { name: 'Copy to the library' } ).click();
		await expect( page.locator( '[data-perfdocs-notice]' ).first() ).toContainText( '2 added, 0 refused.' );
		expect( documentIds().filter( ( id ) => ! baseline.has( id ) ) ).toHaveLength( 2 );
	} );
} );
