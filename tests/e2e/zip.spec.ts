import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import fs from 'fs';
import { testsCli } from './utils/debug-log';
import { fixtureDocs } from './utils/fixture';
import { setPluginStatus } from './utils/main-flow';
import { zipEntryNames } from './utils/zip';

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
		const wanted = await tickedFileNames( page, [ 0, 1 ] );
		const path = await download.path();
		expect( path ).not.toBeNull();
		const body = fs.readFileSync( path as string, 'latin1' );
		expect( zipEntryNames( body ).sort() ).toEqual( wanted.sort() );
	}

	// The current file_name of each ticked document, found by its checkbox's label ("Select <title>").
	async function tickedFileNames( page, indexes: number[] ): Promise< string[] > {
		const boxes = page.locator( 'input[name="perfdocs_zip[]"]' );
		const labels = await Promise.all( indexes.map( ( i ) => boxes.nth( i ).getAttribute( 'aria-label' ) ) );
		const docs = fixtureDocs();
		return labels.map( ( label ) => {
			const doc = docs.find( ( d ) => `Select ${ d.title }` === label );
			expect( doc, `no fixture document for ${ label }` ).toBeDefined();
			return doc?.current?.file_name ?? '';
		} );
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
