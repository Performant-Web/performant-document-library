import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { clearSmallFixture, fixtureDocs, getPermalinks, loadSmallFixture, setPermalinks } from './utils/fixture';

// SPEC F2, pain P4: the link keeps working when the permalink setting changes.
test.describe( 'The stable link and permalinks', () => {
	let found = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		loadSmallFixture();
		found = getPermalinks();
	} );

	test.afterAll( () => {
		setPermalinks( found );
		clearSmallFixture();
	} );

	test( 'answers 200 under pretty and plain permalinks', async ( { request } ) => {
		const doc = fixtureDocs().find( ( d ) => 'publish' === d.status && 'public' === d.access )!;
		const link = `/?perfdocs_doc=${ doc.id }`;
		for ( const structure of [ '/%postname%/', '' ] ) {
			setPermalinks( structure );
			const response = await request.get( link, { failOnStatusCode: false } );
			expect( response.status(), `structure "${ structure }"` ).toBe( 200 );
		}
	} );
} );
