import { readFileSync } from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

const FIXTURES = `${ process.cwd() }/tests/phpunit/fixtures`;

// The shared site holds documents other specs made, so clean-up deletes only what this spec added:
// every document id that is not in the baseline taken before each test.
let baseline = new Set< string >();
let createdTerm = false;
let sentinelId = '';

function documentIds(): string[] {
	return testsCli( 'wp post list --post_type=perfdocs_doc --post_status=any --format=ids' ).trim().split( /\s+/ ).filter( Boolean );
}

// SPEC F3: Add several at once, the form's main flow.
test.describe( 'Add several at once', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		createdTerm = ! testsCli( 'wp term list perfdocs_category --field=name' ).split( '\n' ).includes( 'Pumps' );
		if ( createdTerm ) {
			testsCli( 'wp term create perfdocs_category Pumps' );
		}
		// Made by no test here: it must survive this spec, and afterAll checks that it does.
		sentinelId = testsCli( 'wp post create --post_type=perfdocs_doc --post_status=draft --post_title=perfdocs-sentinel --porcelain' ).trim();
	} );

	test.beforeEach( () => {
		baseline = new Set( documentIds() );
	} );

	test.afterEach( () => {
		const created = documentIds().filter( ( id ) => ! baseline.has( id ) );
		if ( created.length > 0 ) {
			testsCli( `wp post delete ${ created.join( ' ' ) } --force` );
		}
	} );

	test.afterAll( () => {
		try {
			expect( documentIds() ).toContain( sentinelId );
		} finally {
			testsCli( `wp post delete ${ sentinelId } --force` );
			if ( createdTerm ) {
				testsCli( 'wp term delete perfdocs_category $(wp term list perfdocs_category --name=Pumps --field=term_id)' );
			}
		}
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
		// tax_query, not the perfdocs_category query var: the taxonomy has query_var false, so that var is ignored.
		expect( testsCli( `wp eval 'echo count( get_posts( array( "post_type" => "perfdocs_doc", "post_status" => "draft", "numberposts" => -1, "fields" => "ids", "tax_query" => array( array( "taxonomy" => "perfdocs_category", "field" => "slug", "terms" => "pumps" ) ) ) ) );'` ).trim() ).toBe( '2' );
	} );
} );
