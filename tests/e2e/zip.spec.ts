import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC F11, the library's side of the zip: tick two documents, press the button, get documents.zip.
test.use( { storageState: { cookies: [], origins: [] } } );

const FIXTURES = 'wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php';

test.describe( 'Zip download', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval-file ${ FIXTURES } small` );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'Zip library',
				status: 'publish',
				content: '[performant_document_library zip="true"]',
			},
		} );
		url = page.link;
	} );

	test.afterAll( async () => {
		testsCli( `wp eval 'require "${ FIXTURES }"; perfdocs_fixture_clear();'` );
	} );

	async function tickTwoAndDownload( page ) {
		const boxes = page.locator( 'input[name="perfdocs_zip[]"]' );
		await expect( boxes ).toHaveCount( 8 );
		await boxes.nth( 0 ).check();
		await boxes.nth( 1 ).check();
		const [ download ] = await Promise.all( [
			page.waitForEvent( 'download' ),
			page.getByRole( 'button', { name: 'Download selected (.zip)' } ).click(),
		] );
		expect( download.suggestedFilename() ).toBe( 'documents.zip' );
	}

	test( 'the button waits for a tick, then downloads the zip', async ( { page } ) => {
		await page.goto( url );
		const button = page.getByRole( 'button', { name: 'Download selected (.zip)' } );
		await expect( button ).toBeDisabled();
		await tickTwoAndDownload( page );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'the same two ticks give the zip', async ( { page } ) => {
			await page.goto( url );
			await tickTwoAndDownload( page );
		} );
	} );
} );
