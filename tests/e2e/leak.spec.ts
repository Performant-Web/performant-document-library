import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest } from '@playwright/test';
import type { Browser, BrowserContext } from '@playwright/test';
import { wpCli } from './utils/debug-log';
import { lab, labStoredNames, recordResponses, type RecordedResponse } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearSmallFixture, fixtureDocs, getPermalinks, loadSmallFixture, makeSubscriber, removeSubscriber, setPermalinks, SUBSCRIBER, type FixtureDoc } from './utils/fixture';

// SPEC Must never 1 and §12: no response of ours shows a stored file's own address. Every surface named in
// Must never 1 is listed here: the library page (with its search and page links), both REST routes, our screen's
// Copy diagnostics, Site Health, and our WP-CLI commands (in the WP-CLI test below).
function paths( docs: FixtureDoc[], sitemaps: string[], library: string[] ): string[] {
	const list = [ '/', '/feed/', '/wp-sitemap.xml', ...sitemaps, ...library ];
	list.push( '/wp-json/performant-docs/v1/documents', '/wp-json/performant-docs/v1/status' );
	list.push( '/wp-admin/upload.php?page=performant-document-library', '/wp-admin/site-health.php?tab=debug' );
	for ( const doc of docs ) {
		list.push( `/?perfdocs_doc=${ doc.id }`, `/?perfdocs_doc=${ doc.id }&v=1`, `/?perfdocs_doc=${ doc.id }&view=1` );
	}
	return list;
}

// The library page as a visitor sees it: its search and its second page, each a page address of its own.
function libraryPaths( pagePath: string ): string[] {
	return [ pagePath, `${ pagePath }?dl_s=ab-1234`, `${ pagePath }?dl_page=2` ];
}

function adminPaths( docs: FixtureDoc[] ): string[] {
	return [
		'/wp-admin/edit.php?post_type=perfdocs_doc',
		...docs.map( ( doc ) => `/wp-admin/post.php?post=${ doc.id }&action=edit` ),
	];
}

// The answer to a request for one exact path (and, with `nonce`, one that carries a REST nonce).
function answer( log: RecordedResponse[], pathname: string, nonce = false ): RecordedResponse | undefined {
	return log.find( ( response ) => {
		const url = new URL( response.url );
		return url.pathname === pathname && ( nonce ? url.searchParams.has( '_wpnonce' ) : '' === url.search );
	} );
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

async function recordAs( browser: Browser, who: 'visitor' | 'subscriber' | 'administrator', baseURL: string, docs: FixtureDoc[], adminState: string | undefined, library: string[] ): Promise< RecordedResponse[] > {
	const options = { baseURL, storageState: 'administrator' === who ? adminState : undefined };
	const context = await browser.newContext( options );
	if ( 'subscriber' === who ) {
		const page = await context.newPage();
		await submitLoginForm( page, SUBSCRIBER.login, SUBSCRIBER.password );
		await page.close();
	}
	const list = paths( docs, await sitemaps( baseURL ), library );
	if ( 'administrator' === who ) {
		// Our REST status answers its body only to a request with a REST nonce (src/Rest.php can_manage()).
		const nonce = await ( await context.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		list.push( ...adminPaths( docs ), `/wp-json/performant-docs/v1/status?_wpnonce=${ nonce }` );
	}
	const log = await visit( context, list );
	await context.close();
	return log;
}

test.describe( 'Leak test: no stored name in any response (Must never 1)', () => {
	let permalinks = '';
	let library: string[] = [];
	let libraryId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		permalinks = getPermalinks();
		lab( 'on' );
		loadSmallFixture();
		makeSubscriber();
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Leak library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
		} );
		libraryId = page.id;
		library = libraryPaths( new URL( page.link ).pathname );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( libraryId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ libraryId }`, params: { force: true } } );
		}
		lab( 'off' );
		removeSubscriber();
		setPermalinks( permalinks );
		clearSmallFixture();
	} );

	test( 'the leak check finds a stored name', () => {
		const parts = fragments( labStoredNames() );
		expect( parts.length ).toBeGreaterThan( 0 );
		const inBody: RecordedResponse = { url: 'synthetic/body', status: 200, headers: {}, body: `<p>${ parts[ 0 ] }</p>` };
		const inRedirect: RecordedResponse = { url: 'synthetic/redirect', status: 302, headers: { location: '/wp-content/uploads/performant-document-library/x.pdf' }, body: '' };
		expect( leaks( [ inBody, inRedirect ], parts ) ).toEqual( [
			`synthetic/body shows ${ parts[ 0 ] }`,
			'synthetic/redirect redirects to /wp-content/uploads/performant-document-library/x.pdf',
		] );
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
			const log = await recordAs( browser, who, baseURL!, fixtureDocs(), adminState, library );
			expect( log.length ).toBeGreaterThan( 10 );
			expect( answer( log, '/wp-json/performant-docs/v1/documents' )?.status, 'the documents answer' ).toBe( 200 );
			if ( 'administrator' === who ) {
				expect( answer( log, '/wp-json/performant-docs/v1/status', true )?.status, 'the status answer, with a nonce' ).toBe( 200 );
				expect( log.find( ( response ) => response.url.includes( 'site-health.php?tab=debug' ) )?.body, 'the Site Health debug tab' ).toContain( 'health-check-accordion-block-performant-document-library' );
			} else {
				expect( answer( log, '/wp-json/performant-docs/v1/status' )?.status, 'the status answer' ).toBe( 401 );
			}
			expect( leaks( log, parts ) ).toEqual( [] );
			testInfo.annotations.push( { type: 'responses', description: String( log.length ) } );
		} );
	}

	test( 'WP-CLI output shows nothing', () => {
		const parts = fragments( labStoredNames() );
		const out = wpCli( 'post list --post_type=perfdocs_doc --post_status=any --fields=ID,post_title,post_excerpt' );
		expect( out ).toContain( 'Series A pump datasheet' );
		expect( leaks( [ { url: 'wp post list', status: 200, headers: {}, body: out } ], parts ) ).toEqual( [] );
		for ( const command of [ 'performant-docs list --format=json', 'performant-docs verify', 'performant-docs protection' ] ) {
			const output = wpCli( command );
			expect( leaks( [ { url: `wp ${ command }`, status: 200, headers: {}, body: output } ], parts ), command ).toEqual( [] );
		}
	} );
} );
