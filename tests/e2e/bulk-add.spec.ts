import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';

// SPEC F3: Add several at once, the form's main flow.
test.describe( 'Add several at once', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'adds one draft per file', async ( { admin, page } ) => {
		const stamp = Date.now();
		const fixtures = 'wp-content/plugins/performant-document-library/tests/phpunit/fixtures';
		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		await page.setInputFiles( 'input[name="perfdocs_files[]"]', [
			{ name: `pump-a-${ stamp }.pdf`, mimeType: 'application/pdf', buffer: require( 'fs' ).readFileSync( `${ process.cwd() }/tests/phpunit/fixtures/AB-1234-datasheet.pdf` ) },
			{ name: `valve_b-${ stamp }.docx`, mimeType: 'application/octet-stream', buffer: require( 'fs' ).readFileSync( `${ process.cwd() }/tests/phpunit/fixtures/sample.docx` ) },
		] );
		const category = page.locator( '#perfdocs-bulk-add input[name="tax_input[perfdocs_category][]"]' ).first();
		if ( await category.count() ) {
			await category.check();
		}
		await page.getByRole( 'button', { name: 'Add files' } ).click();
		await expect( page.locator( '[data-perfdocs-notice]' ).first() ).toContainText( '2 added, 0 refused.' );
		await admin.visitAdminPage( 'edit.php', 'post_type=perfdocs_doc&post_status=draft' );
		await expect( page.getByText( `pump a ${ stamp }` ).first() ).toBeVisible();
		await expect( page.getByText( `valve b ${ stamp }` ).first() ).toBeVisible();
	} );
} );
