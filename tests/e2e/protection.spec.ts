import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, labSet } from './utils/lab';

// SPEC F6: Folder protection, the section's main flow, with the lab answering the probe.
test.describe( 'Folder protection', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
	} );

	test.afterAll( () => {
		lab( 'off' );
	} );

	test( 'shows the three results of Check now', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		const section = page.locator( '.perfdocs-protection' );

		labSet( { probe: 'open' } );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( section ).toContainText( 'would hand over a file from the documents folder' );
		await expect( section.locator( 'pre' ) ).toContainText( 'performant-document-library/' );
		await expect( section ).toContainText( 'Checked' );

		labSet( { probe: 'blocked' } );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( section ).toContainText( 'refuses direct requests to the documents folder' );

		labSet( { probe: 'error' } );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( section ).toContainText( 'Operation timed out' );
	} );
} );
