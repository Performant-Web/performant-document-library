import { createHash } from 'node:crypto';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest } from '@playwright/test';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearSmallFixture, fixtureDocs, loadSmallFixture, makeSubscriber, removeSubscriber, SUBSCRIBER } from './utils/fixture';

// SPEC F2, Must never 2: the stable link in a real browser and web server. PHPUnit's DownloadTest covers every line of the table.
test.describe( 'The stable link', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		loadSmallFixture();
		makeSubscriber();
	} );

	test.afterAll( () => {
		removeSubscriber();
		clearSmallFixture();
	} );

	test( 'serves, redirects and refuses as F2 says', async ( { baseURL, browser } ) => {
		const docs = fixtureDocs();
		const find = ( title: string ) => {
			const doc = docs.find( ( d ) => d.title === title );
			expect( doc, title ).toBeTruthy();
			return doc!;
		};
		const anonymous = await playwrightRequest.newContext( { baseURL, storageState: undefined, maxRedirects: 0 } as never );
		const link = ( id: number, extra = '' ) => `/?perfdocs_doc=${ id }${ extra }`;

		const open = find( 'Pump service manual' );
		const served = await anonymous.get( link( open.id ) );
		expect( served.status() ).toBe( 200 );
		expect( served.headers()[ 'content-disposition' ] ).toMatch( /^attachment/ );
		expect( served.headers()[ 'x-content-type-options' ] ).toBe( 'nosniff' );
		expect( createHash( 'sha256' ).update( await served.body() ).digest( 'hex' ) ).toBe( open.current!.sha256 );

		const members = find( 'Valve dealer sheet' );
		const redirect = await anonymous.get( link( members.id ) );
		expect( redirect.status() ).toBe( 302 );
		const location = new URL( redirect.headers().location, baseURL );
		expect( location.pathname ).toContain( 'wp-login.php' );
		expect( location.searchParams.get( 'redirect_to' ) ).toContain( link( members.id ) );

		for ( const title of [ 'Draft one', 'Trashed one' ] ) {
			const refused = await anonymous.get( link( find( title ).id ) );
			expect( refused.status(), title ).toBe( 404 );
			expect( await refused.text() ).toContain( 'This document is not available.' );
			expect( refused.headers()[ 'cache-control' ] ).toBe( 'private, no-cache' );
		}
		expect( ( await anonymous.get( link( open.id, '&v=1' ) ) ).status() ).toBe( 404 );
		await anonymous.dispose();

		const context = await browser.newContext( { storageState: undefined } );
		const page = await context.newPage();
		await submitLoginForm( page, SUBSCRIBER.login, SUBSCRIBER.password );
		const member = await context.request.get( link( members.id ) );
		expect( member.status() ).toBe( 200 );
		expect( member.headers()[ 'x-robots-tag' ] ).toBe( 'noindex' );
		await context.close();
	} );
} );
