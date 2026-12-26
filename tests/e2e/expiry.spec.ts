import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { lab, labSetEndDate } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearSmallFixture, clearV02Fixture, fixtureDocs, loadSmallFixture, loadV02Fixture, V02_USERS } from './utils/fixture';

// SPEC F13 criteria 1 and 3: a document past its end date is not served or listed for visitors, still is for the owner,
// and clearing the date brings it back at the same stable link. Dates are set from the load time, never fixed.
test.describe( 'End dates (F13)', () => {
	let library = '';
	let pageId = 0;
	let ended = 0;
	let ending = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		loadSmallFixture();
		loadV02Fixture();
		const docs = fixtureDocs();
		ended = docs.find( ( doc ) => 'Ended price list' === doc.title )!.id;
		ending = docs.find( ( doc ) => 'Ending soon sheet' === doc.title )!.id;
		labSetEndDate( ended, -1 );
		labSetEndDate( ending, 1 );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Expiry library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
		} );
		pageId = page.id;
		library = new URL( page.link ).pathname;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		lab( 'off' );
		clearV02Fixture();
		clearSmallFixture();
	} );

	async function admin( browser: Browser, baseURL: string | undefined ): Promise< Page > {
		const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, V02_USERS.administrator.login, V02_USERS.administrator.password );
		return page;
	}

	test( 'an ended document is gone for visitors, kept for the owner, and back when the date is cleared', async ( { browser, baseURL } ) => {
		const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const link = `/?perfdocs_doc=${ ended }`;

		let response = await visitor.request.get( link, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 404 );
		const visitorPage = await visitor.newPage();
		await visitorPage.goto( library );
		await expect( visitorPage.locator( '.perfdocs-count' ) ).toBeVisible();
		await expect( visitorPage.getByText( 'Ended price list' ) ).toHaveCount( 0 );
		await expect( visitorPage.getByText( 'Ending soon sheet' ) ).toBeVisible();
		response = await visitor.request.get( `/?perfdocs_doc=${ ending }`, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 200 );

		const page = await admin( browser, baseURL );
		response = await page.request.get( link, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 200 );
		await page.goto( '/wp-admin/edit.php?post_type=perfdocs_doc' );
		await expect( page.locator( `#post-${ ended } .column-perfdocs_expires` ) ).toContainText( 'Expired ' );

		await page.goto( `/wp-admin/post.php?post=${ ended }&action=edit` );
		await page.getByLabel( 'Available until' ).fill( '' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'domcontentloaded' } ), page.locator( '#publish' ).click() ] );
		await page.goto( '/wp-admin/edit.php?post_type=perfdocs_doc' );
		await expect( page.locator( `#post-${ ended } .column-perfdocs_expires` ) ).toHaveText( 'No end' );

		await visitorPage.goto( library );
		await expect( visitorPage.getByText( 'Ended price list' ) ).toBeVisible();
		response = await visitor.request.get( link, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 200 );
		await visitor.close();
		await page.context().close();
	} );
} );
