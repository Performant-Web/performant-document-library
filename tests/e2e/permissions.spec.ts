import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';
import { lab, labSnapshot } from './utils/lab';
import { setPluginStatus, OUR_SCREEN } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearSmallFixture, fixtureDocs, loadSmallFixture, makeSubscriber, removeSubscriber, SUBSCRIBER } from './utils/fixture';

// SPEC F6 (Must never 3, 8's neighbours): a subscriber and a logged-out request are refused by our screen, by every
// admin-post.php action of SPEC §9, and by GET /status; nothing changes. An action not on main yet goes in FIXME with its issue.
const ACTIONS = [ 'perfdocs_bulk_add', 'perfdocs_make_current', 'perfdocs_remove_version', 'perfdocs_check_protection', 'perfdocs_keep_data', 'perfdocs_import_media' ];
const FIXME: Record< string, string > = {};

test.describe( 'Permissions (F6)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		loadSmallFixture();
		makeSubscriber();
	} );

	test.afterAll( () => {
		removeSubscriber();
		clearSmallFixture();
		lab( 'off' );
	} );

	async function sendActions( api: APIRequestContext, doc: number, version: number ): Promise< void > {
		for ( const action of ACTIONS ) {
			if ( FIXME[ action ] ) {
				continue;
			}
			const response = await api.post( '/wp-admin/admin-post.php', {
				form: { action, document: String( doc ), post_ID: String( doc ), version: String( version ), perfdocs_current_id: String( version ), confirm: '1', perfdocs_keep_data: '1', _wpnonce: 'a1b2c3d4e5' },
				maxRedirects: 0,
				failOnStatusCode: false,
			} );
			expect( response.status(), `${ action } is refused` ).toBe( 403 );
		}
	}

	for ( const who of [ 'subscriber', 'logged out' ] as const ) {
		test( `refuses a ${ who } everywhere and changes nothing`, async ( { browser, baseURL } ) => {
			const doc = fixtureDocs().find( ( d ) => d.current );
			expect( doc ).toBeTruthy();
			const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			if ( 'subscriber' === who ) {
				const page = await context.newPage();
				await submitLoginForm( page, SUBSCRIBER.login, SUBSCRIBER.password );
				await page.close();
			}
			const before = labSnapshot();

			const screen = await context.request.get( OUR_SCREEN as string, { maxRedirects: 0, failOnStatusCode: false } );
			if ( 'subscriber' === who ) {
				expect( screen.status(), 'our screen' ).toBe( 403 );
			} else {
				expect( screen.status(), 'our screen' ).toBe( 302 );
				expect( screen.headers().location ).toContain( 'wp-login.php' );
			}

			await sendActions( context.request, doc!.id, 1 );

			// A logged-in REST request needs core's nonce, or core treats it as logged out.
			const nonce = 'subscriber' === who ? await ( await context.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() : '';
			const status = await context.request.get( '/wp-json/performant-docs/v1/status', { failOnStatusCode: false, headers: nonce ? { 'X-WP-Nonce': nonce } : {} } );
			expect( status.status(), 'GET /status' ).toBe( 'subscriber' === who ? 403 : 401 );

			expect( labSnapshot(), 'nothing changed' ).toEqual( before );
			await context.close();
		} );
	}
} );
