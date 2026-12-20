import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import * as fs from 'fs';
import * as os from 'os';
import * as path from 'path';

// SPEC F1: add a document with a file, add a version, make current, remove a file.
function pdf( name: string, extra: string ): string {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'perfdocs-' ) );
	const file = path.join( dir, name );
	fs.writeFileSync( file, `%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n${ extra }` );
	return file;
}

test.describe( 'Document versions', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'add, upload a version, make current, remove a file', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'post-new.php', 'post_type=perfdocs_doc' );
		await page.locator( '#title' ).fill( 'Series A pump datasheet' );
		await page.locator( 'input[name="perfdocs_file"]' ).setInputFiles( pdf( 'AB-1234-datasheet.pdf', 'a' ) );
		await page.locator( 'input[name="perfdocs_label"]' ).fill( 'Rev A' );
		await page.locator( '#publish' ).click();

		const rows = page.locator( '#perfdocs-versions tbody tr' );
		await expect( rows ).toHaveCount( 1 );
		await expect( rows.nth( 0 ) ).toContainText( 'Current' );
		const id = new URL( page.url() ).searchParams.get( 'post' );
		await expect( page.locator( '#perfdocs-link' ) ).toHaveValue( new RegExp( `\\?perfdocs_doc=${ id }$` ) );

		await page.locator( 'input[name="perfdocs_file"]' ).setInputFiles( pdf( 'AB-1234-datasheet-c.pdf', 'c' ) );
		await page.locator( 'input[name="perfdocs_label"]' ).fill( 'Rev C' );
		await page.locator( '#publish' ).click();
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 0 ) ).toContainText( 'Current' );
		await expect( rows.nth( 1 ) ).toContainText( 'Superseded' );

		await rows.nth( 1 ).getByRole( 'button', { name: 'Make current' } ).click();
		await expect( rows.nth( 1 ) ).toContainText( 'Current' );
		await expect( rows.nth( 0 ) ).toContainText( 'Superseded' );

		await rows.nth( 0 ).getByRole( 'button', { name: 'Remove file' } ).click();
		await expect( page.locator( '#perfdocs-versions' ) ).toContainText( "This can't be undone." );
		await page.getByRole( 'link', { name: 'Cancel' } ).click();
		await expect( rows.nth( 0 ) ).toContainText( 'Superseded' );

		await rows.nth( 0 ).getByRole( 'button', { name: 'Remove file' } ).click();
		await page.locator( '#perfdocs-versions' ).getByRole( 'button', { name: 'Remove file' } ).click();
		await expect( rows.nth( 0 ) ).toContainText( 'File removed' );
	} );
} );
