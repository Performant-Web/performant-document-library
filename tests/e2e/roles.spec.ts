import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { lab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearSmallFixture, clearV02Fixture, fixtureDocs, loadSmallFixture, loadV02Fixture, V02_USERS } from './utils/fixture';

// SPEC F9 criteria 1 and 2 (Must never 2): a document for chosen roles reaches only those roles (and administrators),
// and is not even listed for anyone else.
const ROLES_TITLE = 'Valve editors sheet';

test.describe( 'Access by role (F9)', () => {
	let library = '';
	let pageId = 0;
	let rolesDoc = 0;
	let openDoc = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		loadSmallFixture();
		loadV02Fixture();
		const docs = fixtureDocs();
		rolesDoc = docs.find( ( doc ) => ROLES_TITLE === doc.title )!.id;
		openDoc = docs.find( ( doc ) => 'Pump service manual' === doc.title )!.id;
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Roles library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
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

	async function as( browser: Browser, baseURL: string | undefined, who: keyof typeof V02_USERS | 'logged out' ): Promise< Page > {
		const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		if ( 'logged out' !== who ) {
			await submitLoginForm( page, V02_USERS[ who ].login, V02_USERS[ who ].password );
		}
		return page;
	}

	async function count( page: Page ): Promise< string > {
		await page.goto( library );
		return ( await page.locator( '.perfdocs-count' ).textContent() ) ?? '';
	}

	test( 'logged out: sent to the login address and not listed', async ( { browser, baseURL } ) => {
		const page = await as( browser, baseURL, 'logged out' );
		const response = await page.request.get( `/?perfdocs_doc=${ rolesDoc }`, { maxRedirects: 0, failOnStatusCode: false } );
		expect( response.status() ).toBe( 302 );
		expect( response.headers().location ).toContain( 'wp-login.php' );
		await page.goto( library );
		await expect( page.locator( '.perfdocs-count' ) ).toBeVisible();
		await expect( page.getByText( ROLES_TITLE ) ).toHaveCount( 0 );
		await page.context().close();
	} );

	test( 'subscriber: not available and not listed', async ( { browser, baseURL } ) => {
		const page = await as( browser, baseURL, 'subscriber' );
		const response = await page.request.get( `/?perfdocs_doc=${ rolesDoc }`, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 404 );
		expect( await response.text() ).toContain( 'This document is not available.' );
		await page.goto( library );
		await expect( page.locator( '.perfdocs-count' ) ).toBeVisible();
		await expect( page.getByText( ROLES_TITLE ) ).toHaveCount( 0 );
		await page.context().close();
	} );

	test( 'editor: served with noindex and listed', async ( { browser, baseURL } ) => {
		const page = await as( browser, baseURL, 'editor' );
		const response = await page.request.get( `/?perfdocs_doc=${ rolesDoc }`, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
		await page.goto( library );
		await expect( page.getByText( ROLES_TITLE ) ).toBeVisible();
		await page.context().close();
	} );

	test( 'administrator: served, listed, and the count is the editor\'s', async ( { browser, baseURL } ) => {
		const editor = await as( browser, baseURL, 'editor' );
		const editorCount = await count( editor );
		await editor.context().close();

		const page = await as( browser, baseURL, 'administrator' );
		const response = await page.request.get( `/?perfdocs_doc=${ rolesDoc }`, { failOnStatusCode: false } );
		expect( response.status() ).toBe( 200 );
		await page.goto( library );
		await expect( page.getByText( ROLES_TITLE ) ).toBeVisible();
		expect( await count( page ) ).toBe( editorCount );
		await page.context().close();
	} );

	test( 'the editor screen: Chosen roles, Editor ticked, and the list says so', async ( { browser, baseURL } ) => {
		const page = await as( browser, baseURL, 'administrator' );
		await page.goto( `/wp-admin/post.php?post=${ openDoc }&action=edit` );
		await page.getByLabel( 'Chosen roles' ).check();
		await page.getByLabel( 'Editor', { exact: true } ).check();
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'domcontentloaded' } ), page.locator( '#publish' ).click() ] );
		await page.goto( '/wp-admin/edit.php?post_type=perfdocs_doc' );
		await expect( page.locator( `#post-${ openDoc } .column-perfdocs_access` ) ).toHaveText( 'Roles: Editor' );
		await page.context().close();
	} );
} );
