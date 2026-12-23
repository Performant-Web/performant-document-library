import { readFileSync } from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

const FIXTURES = `${ process.cwd() }/tests/phpunit/fixtures`;

// SPEC F3: Add several at once, the form's main flow.
test.describe( 'Add several at once', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( "wp term list perfdocs_category --field=name | grep -qx Pumps || wp term create perfdocs_category Pumps" );
	} );

	test.afterEach( () => {
		testsCli( "wp post delete $(wp post list --post_type=perfdocs_doc --post_status=any --format=ids) --force || true" );
	} );

	test( 'adds one draft per file, in Pumps', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		await page.setInputFiles( 'input[name="perfdocs_files[]"]', [
			{ name: 'pump-a.pdf', mimeType: 'application/pdf', buffer: readFileSync( `${ FIXTURES }/AB-1234-datasheet.pdf` ) },
			{ name: 'valve_b.docx', mimeType: 'application/octet-stream', buffer: readFileSync( `${ FIXTURES }/sample.docx` ) },
		] );
		await page.locator( '#perfdocs-bulk-add li', { hasText: 'Pumps' } ).locator( 'input[name="tax_input[perfdocs_category][]"]' ).check();
		await page.getByRole( 'button', { name: 'Add files' } ).click();
		await expect( page.locator( '[data-perfdocs-notice]' ).first() ).toContainText( '2 added, 0 refused.' );
		await admin.visitAdminPage( 'edit.php', 'post_type=perfdocs_doc&post_status=draft&perfdocs_category=pumps' );
		await expect( page.getByText( 'pump a' ).first() ).toBeVisible();
		await expect( page.getByText( 'valve b' ).first() ).toBeVisible();
		expect( testsCli( 'wp post list --post_type=perfdocs_doc --post_status=draft --perfdocs_category=pumps --format=count' ).trim() ).toBe( '2' );
	} );
} );
