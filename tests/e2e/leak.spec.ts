import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest } from '@playwright/test';
import type { Browser, BrowserContext } from '@playwright/test';
import { wpCli } from './utils/debug-log';
import { lab, labStoredNames, recordResponses, type RecordedResponse } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearSmallFixture, fixtureDocs, getPermalinks, loadSmallFixture, makeSubscriber, removeSubscriber, setPermalinks, SUBSCRIBER, type FixtureDoc } from './utils/fixture';

// SPEC Must never 1 and §12: no response of ours shows a stored file's own address. The surfaces that exist
// today are listed here; each later issue that adds one named in Must never 1 (the library page, both REST
// routes, Copy diagnostics, Site Health, our WP-CLI commands) adds it to `paths()`.
function paths( docs: FixtureDoc[], sitemaps: string[] ): string[] {
	const list = [ '/', '/feed/', '/wp-sitemap.xml', ...sitemaps ];
	for ( const doc of docs ) {
		list.push( `/?perfdocs_doc=${ doc.id }`, `/?perfdocs_doc=${ doc.id }&v=1`, `/?perfdocs_doc=${ doc.id }&view=1` );
	}
	return list;
}

function adminPaths( docs: FixtureDoc[] ): string[] {
	return [
		'/wp-admin/upload.php?page=performant-document-library',
		'/wp-admin/edit.php?post_type=perfdocs_doc',
		...docs.map( ( doc ) => `/wp-admin/post.php?post=${ doc.id }&action=edit` ),
	];
}

function fragments( names: string[] ): string[] {
	return names.map( ( name ) => ( name.match( /[0-9a-f]{32}/i ) ?? [ '' ] )[ 0 ].toLowerCase() ).filter( Boolean );
}

function leaks( log: RecordedResponse[], parts: string[] ): string[] {
	const found: string[] = [];
	for ( const response of log ) {
		const text = ( response.body + '\n' + Object.values( response.headers ).join( '\n' ) ).toLowerCase();
		for ( const part of parts ) {
			if ( text.includes( part ) ) {
				found.push( `${ response.url } shows ${ part }` );
			}
		}
		const location = response.headers.location ?? '';
		if ( location.includes( 'wp-content/uploads/' ) ) {
			found.push( `${ response.url } redirects to ${ location }` );
		}
	}
	return found;
}

async function visit( context: BrowserContext, list: string[] ): Promise< RecordedResponse[] > {
	const page = await context.newPage();
	const log = recordResponses( page );
	for ( const path of list ) {
		await page.goto( path, { waitUntil: 'domcontentloaded' } ).catch( () => undefined ); // A download is not a page: its response is recorded anyway.
	}
	await page.close();
	return log;
}

async function sitemaps( baseURL: string ): Promise< string[] > {
	const anonymous = await playwrightRequest.newContext( { baseURL } );
	const index = await ( await anonymous.get( '/wp-sitemap.xml' ) ).text();
	await anonymous.dispose();
	return [ ...index.matchAll( /<loc>([^<]+)<\/loc>/g ) ].map( ( match ) => new URL( match[ 1 ] ).pathname + new URL( match[ 1 ] ).search );
}

async function recordAs( browser: Browser, who: 'visitor' | 'subscriber' | 'administrator', baseURL: string, docs: FixtureDoc[], adminState: string | undefined ): Promise< RecordedResponse[] > {
	const options = { baseURL, storageState: 'administrator' === who ? adminState : undefined };
	const context = await browser.newContext( options );
	if ( 'subscriber' === who ) {
		const page = await context.newPage();
		await submitLoginForm( page, SUBSCRIBER.login, SUBSCRIBER.password );
		await page.close();
	}
	const list = paths( docs, await sitemaps( baseURL ) );
	if ( 'administrator' === who ) {
		list.push( ...adminPaths( docs ) );
	}
	const log = await visit( context, list );
	await context.close();
	return log;
}

test.describe( 'Leak test: no stored name in any response (Must never 1)', () => {
	let permalinks = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		permalinks = getPermalinks();
		lab( 'on' );
		loadSmallFixture();
		makeSubscriber();
	} );

	test.afterAll( () => {
		lab( 'off' );
		removeSubscriber();
		setPermalinks( permalinks );
		clearSmallFixture();
	} );

	test( 'a stored file answers 403 when requested directly', async ( { baseURL } ) => {
		const names = labStoredNames();
		expect( names.length, 'the lab noted the fixture\'s stored names' ).toBeGreaterThan( 0 );
		const anonymous = await playwrightRequest.newContext( { baseURL } );
		for ( const name of names ) {
			const response = await anonymous.get( `/wp-content/uploads/performant-document-library/${ name }`, { failOnStatusCode: false } );
			expect( response.status(), name ).toBe( 403 );
		}
		await anonymous.dispose();
	} );

	for ( const who of [ 'visitor', 'subscriber', 'administrator' ] as const ) {
		test( `shows nothing to a ${ who }`, async ( { baseURL, browser }, testInfo ) => {
			const parts = fragments( labStoredNames() );
			expect( parts.length ).toBeGreaterThan( 0 );
			const adminState = process.env.STORAGE_STATE_PATH;
			const log = await recordAs( browser, who, baseURL!, fixtureDocs(), adminState );
			expect( log.length ).toBeGreaterThan( 10 );
			expect( leaks( log, parts ) ).toEqual( [] );
			testInfo.annotations.push( { type: 'responses', description: String( log.length ) } );
		} );
	}

	test( 'WP-CLI output shows nothing', () => {
		const parts = fragments( labStoredNames() );
		const out = wpCli( 'post list --post_type=perfdocs_doc --post_status=any --fields=ID,post_title,post_excerpt' );
		expect( out ).toContain( 'Series A pump datasheet' );
		expect( leaks( [ { url: 'wp post list', status: 200, headers: {}, body: out } ], parts ) ).toEqual( [] );
	} );
} );
