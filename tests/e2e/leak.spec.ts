import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest } from '@playwright/test';
import type { Browser, BrowserContext } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';
import { lab, labStoredNames, recordResponses, type RecordedResponse } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { clearV02Fixture, fixtureDocs, getPermalinks, loadSmallFixture, loadV02Fixture, setPermalinks, V02_USERS, type FixtureDoc } from './utils/fixture';

type Who = 'visitor' | 'subscriber' | 'editor' | 'administrator';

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

// The library pages as a visitor sees them (SPEC §12 v0.2): the table page with its search and second page; the grid
// page with the size choice, `dl_per=50` and the view (`dl_doc`, for a listed and a not-listed document); the folders page,
// top level and inside a category.
export type LibraryPages = { table: string; grid: string; folders: string; listed: number; roles: number; notListed: number; category: number };

function libraryPaths( pages: LibraryPages ): string[] {
	const { table, grid, folders } = pages;
	return [
		table,
		`${ table }?dl_s=ab-1234`,
		`${ table }?dl_page=2`,
		grid,
		`${ grid }?dl_per=50`,
		`${ grid }?dl_doc=${ pages.listed }`,
		`${ grid }?dl_doc=${ pages.roles }`,
		`${ grid }?dl_doc=${ pages.notListed }`,
		folders,
		`${ folders }?dl_cat=${ pages.category }`,
	];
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

// The entry names of a zip, read from its central directory (the body is latin1, one character per byte).
function zipEntryNames( body: string ): string[] {
	const end = body.lastIndexOf( 'PK\x05\x06' );
	if ( end < 0 ) {
		return [];
	}
	const u16 = ( at: number ) => body.charCodeAt( at ) | ( body.charCodeAt( at + 1 ) << 8 );
	const u32 = ( at: number ) => ( u16( at ) | ( u16( at + 2 ) << 16 ) ) >>> 0;
	const names: string[] = [];
	let at = u32( end + 16 );
	for ( let n = u16( end + 10 ); n > 0 && body.startsWith( 'PK\x01\x02', at ); n-- ) {
		const length = u16( at + 28 );
		names.push( Buffer.from( body.slice( at + 46, at + 46 + length ), 'latin1' ).toString( 'utf8' ) );
		at += 46 + length + u16( at + 30 ) + u16( at + 32 );
	}
	return names;
}

/** The answers that need more than a page visit: Range requests (206, 416), the zip of two documents and its entry names. */
async function recordSpecial( context: BrowserContext, docs: FixtureDoc[] ): Promise< { log: RecordedResponse[]; zip: RecordedResponse | undefined } > {
	const api = context.request;
	const log = recordResponses( api );
	const title = ( name: string ) => docs.find( ( doc ) => name === doc.title )!;
	await api.get( `/?perfdocs_doc=${ title( 'Pump service manual' ).id }`, { headers: { Range: 'bytes=0-9' }, failOnStatusCode: false } );
	await api.get( `/?perfdocs_doc=${ title( 'Pump service manual' ).id }`, { headers: { Range: 'bytes=999999999-' }, failOnStatusCode: false } );
	await api.get( `/?perfdocs_zip=${ title( 'Pump installation manual' ).id },${ title( 'Pump price list' ).id }`, { failOnStatusCode: false } );
	const zip = log.find( ( response ) => new URL( response.url ).searchParams.has( 'perfdocs_zip' ) );
	if ( zip && 200 === zip.status ) {
		// The entry names, as one more answer for the detector to read.
		log.push( { url: `${ zip.url } (entry names)`, status: 200, headers: {}, body: zipEntryNames( zip.body ).join( '\n' ) } );
	}
	return { log, zip };
}

async function recordAs( browser: Browser, who: Who, baseURL: string, docs: FixtureDoc[], adminState: string | undefined, library: string[] ): Promise< { log: RecordedResponse[]; zip: RecordedResponse | undefined } > {
	const options = { baseURL, storageState: 'administrator' === who ? adminState : undefined };
	const context = await browser.newContext( options );
	if ( 'subscriber' === who || 'editor' === who ) {
		const page = await context.newPage();
		await submitLoginForm( page, V02_USERS[ who ].login, V02_USERS[ who ].password );
		await page.close();
	}
	const list = paths( docs, await sitemaps( baseURL ), library );
	if ( 'administrator' === who ) {
		// Our REST status answers its body only to a request with a REST nonce (src/Rest.php can_manage()).
		const nonce = await ( await context.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		list.push( ...adminPaths( docs ), `/wp-json/performant-docs/v1/status?_wpnonce=${ nonce }` );
	}
	const log = await visit( context, list );
	const special = await recordSpecial( context, docs );
	await context.close();
	return { log: [ ...log, ...special.log ], zip: special.zip };
}

// Our WP-CLI commands over the v0.2 flows: a two-row CSV import, the Media Library import, an end date, a list by access.
function cliOutputs(): Record< string, string > {
	const dir = 'wp-content/perfdocs-leak-csv';
	testsCli( `rm -rf ${ dir } && mkdir -p ${ dir } && cp wp-content/plugins/performant-document-library/tests/fixtures/documents/files/valve-manual.pdf wp-content/plugins/performant-document-library/tests/fixtures/documents/files/draft-1.pdf ${ dir }/ && printf 'file,title\\nvalve-manual.pdf,Leak CSV one\\ndraft-1.pdf,Leak CSV two\\n' > ${ dir }/import.csv` );
	const attachments = wpCli( 'post list --post_type=attachment --post_status=inherit --s=perfdocs-v02-media --field=ID' ).trim().split( /\s+/ ).join( ' ' );
	const docId = fixtureDocs().find( ( doc ) => 'Ended price list' === doc.title )!.id;
	const out = {
		import: wpCli( `performant-docs import ${ dir }/import.csv --publish` ),
		'import-media': wpCli( `performant-docs import-media ${ attachments }` ),
		expiry: wpCli( `performant-docs expiry ${ docId } --date=2099-01-01` ),
		'list --access=roles': wpCli( 'performant-docs list --access=roles --format=json' ),
	};
	testsCli( `rm -rf ${ dir }` );
	return out;
}

test.describe( 'Leak test: no stored name in any response (Must never 1)', () => {
	let permalinks = '';
	let library: string[] = [];
	let pageIds: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		permalinks = getPermalinks();
		lab( 'on' );
		loadSmallFixture();
		loadV02Fixture();
		const docs = fixtureDocs();
		const id = ( title: string ) => docs.find( ( doc ) => title === doc.title )!.id;
		const category = Number( wpCli( 'term list perfdocs_category --name=Valves --field=term_id' ).trim() );
		const make = async ( title: string, attrs: Record< string, unknown > ) => {
			const page = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title, status: 'publish', content: `<!-- wp:performant/document-library ${ JSON.stringify( attrs ) } /-->` },
			} );
			pageIds.push( page.id );
			return new URL( page.link ).pathname;
		};
		library = libraryPaths( {
			table: await make( 'Leak library', {} ),
			grid: await make( 'Leak library grid', { layout: 'grid', per_page_choice: true, detail: true } ),
			folders: await make( 'Leak library folders', { layout: 'folders' } ),
			listed: id( 'Pump service manual' ),
			roles: id( 'Valve editors sheet' ),
			notListed: id( 'Draft one' ),
			category,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of pageIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } );
		}
		lab( 'off' );
		setPermalinks( permalinks );
		clearV02Fixture();
	} );

	test( 'the leak check finds a stored name', () => {
		const parts = fragments( labStoredNames() );
		expect( parts.length ).toBeGreaterThan( 0 );
		const inBody: RecordedResponse = { url: 'synthetic/body', status: 200, headers: {}, body: `<p>${ parts[ 0 ] }</p>` };
		const inRedirect: RecordedResponse = { url: 'synthetic/redirect', status: 302, headers: { location: '/wp-content/uploads/performant-document-library/x.pdf' }, body: '' };
		// Shaped as recordSpecial() records a zip's entry names: a stored name in the entry list must be found.
		const inEntryNames: RecordedResponse = { url: 'synthetic/zip (entry names)', status: 200, headers: {}, body: `${ parts[ 0 ] }.pdf` };
		expect( leaks( [ inBody, inRedirect, inEntryNames ], parts ) ).toEqual( [
			`synthetic/body shows ${ parts[ 0 ] }`,
			'synthetic/redirect redirects to /wp-content/uploads/performant-document-library/x.pdf',
			`synthetic/zip (entry names) shows ${ parts[ 0 ] }`,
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

	for ( const who of [ 'visitor', 'subscriber', 'editor', 'administrator' ] as const ) {
		test( `shows nothing to a ${ who }`, async ( { baseURL, browser }, testInfo ) => {
			const parts = fragments( labStoredNames() );
			expect( parts.length ).toBeGreaterThan( 0 );
			const adminState = process.env.STORAGE_STATE_PATH;
			const { log, zip } = await recordAs( browser, who, baseURL!, fixtureDocs(), adminState, library );
			expect( log.length ).toBeGreaterThan( 10 );
			expect( answer( log, '/wp-json/performant-docs/v1/documents' )?.status, 'the documents answer' ).toBe( 200 );
			if ( 'administrator' === who ) {
				expect( answer( log, '/wp-json/performant-docs/v1/status', true )?.status, 'the status answer, with a nonce' ).toBe( 200 );
				expect( log.find( ( response ) => response.url.includes( 'site-health.php?tab=debug' ) )?.body, 'the Site Health debug tab' ).toContain( 'health-check-accordion-block-performant-document-library' );
			} else {
				expect( answer( log, '/wp-json/performant-docs/v1/status' )?.status, 'the status answer' ).toBe( 401 );
			}
			expect( log.filter( ( response ) => 206 === response.status ).length, 'a Range request answered 206' ).toBeGreaterThan( 0 );
			expect( log.filter( ( response ) => 416 === response.status ).length, 'a Range request answered 416' ).toBeGreaterThan( 0 );
			expect( zip?.status, 'the zip of two documents' ).toBe( 200 );
			expect( log.find( ( response ) => response.url.endsWith( '(entry names)' ) )?.body.split( '\n' ).filter( Boolean ), 'two entries in the zip' ).toHaveLength( 2 );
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

	test( 'the v0.2 WP-CLI commands show nothing', () => {
		const outputs = cliOutputs();
		const parts = fragments( labStoredNames() ); // After the imports: their new stored names count too.
		for ( const [ command, body ] of Object.entries( outputs ) ) {
			expect( body.trim(), `wp performant-docs ${ command } printed something` ).not.toBe( '' );
			expect( leaks( [ { url: `wp performant-docs ${ command }`, status: 200, headers: {}, body } ], parts ), command ).toEqual( [] );
		}
	} );
} );
