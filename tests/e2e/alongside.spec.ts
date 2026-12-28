import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from './utils/debug-log';
import { clearSmallFixture, fixtureDocs, loadSmallFixture } from './utils/fixture';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// QUALITY §1 and §6, SPEC §11: the conflict test. The factory conflict set (Classic Editor, Elementor, Yoast SEO
// and LiteSpeed Cache, as broken-link-checker's bin/dev names it) activated alongside, one at a time: no fatal
// error or warning of ours, no JavaScript error, and our output unchanged (the library lists, a download answers
// 200 and counts once). Then SPEC §11's case: LiteSpeed Cache with page caching on. bin/dev installs the four,
// inactive; each test activates its plugin and deactivates it afterwards.
const SCREEN = OUR_SCREEN as string;
const VISITOR_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AlongsideCheck';
const LITESPEED_FIXTURE = 'wp-content/plugins/performant-document-library/tests/e2e/fixtures/litespeed-server.php';
const LITESPEED_PLUGIN = 'wp-content/mu-plugins/perfdocs-litespeed-server.php';
const CONFLICT_SET = [ 'classic-editor', 'elementor', 'wordpress-seo', 'litespeed-cache' ];

/** The downloads counted for a document, all versions. */
function downloads( docId: number ): number {
	return Number( wpCli( `eval 'global $wpdb; $t = \\Performant\\DocumentLibrary\\Versions::table(); echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(downloads) FROM $t WHERE doc_id = %d", ${ docId } ) );'` ).trim() );
}

/** Collect the page's uncaught JavaScript errors. */
function pageErrors( page: Page ): string[] {
	const errors: string[] = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	return errors;
}

test.describe( 'Alongside the conflict set', () => {
	let plugin = '';
	let libraryUrl = '';
	let libraryId = 0;
	let openId = 0;
	let membersId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		for ( const slug of CONFLICT_SET ) {
			wpCli( `plugin deactivate ${ slug }` );
		}
		loadSmallFixture();
		const docs = fixtureDocs();
		openId = docs.find( ( doc ) => 'Pump service manual' === doc.title )!.id;
		membersId = docs.find( ( doc ) => 'Valve dealer sheet' === doc.title )!.id;
		const created = await requestUtils.rest< { id: number; link: string } >( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Alongside library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
		} );
		libraryUrl = created.link;
		libraryId = created.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ libraryId }`, params: { force: true } } );
		clearSmallFixture();
	} );

	test.beforeEach( () => {
		clearDebugLog();
	} );

	test.afterEach( () => {
		testsCli( `rm -f ${ LITESPEED_PLUGIN }` );
		if ( plugin ) {
			wpCli( `plugin deactivate ${ plugin }` );
		}
		expect( ourLogLines( readDebugLog() ), `debug.log lines of ours with ${ plugin } active` ).toEqual( [] );
	} );

	/** Activate a conflict-set plugin for this test (bin/dev installed it), past its one-time welcome redirects. */
	function activate( slug: string ): void {
		plugin = slug;
		expect( wpCli( `plugin activate ${ slug }` ), `${ slug } is installed (bin/dev installs it)` ).toMatch( /Success|already active/ );
		wpCli( 'transient delete elementor_activation_redirect' );
	}

	/** Our screen, a library page and one download: no JavaScript error, and our output as without the plugin. */
	async function ourFlow( page: Page, browser: Browser ): Promise< void > {
		const adminErrors = pageErrors( page );
		await page.goto( '/wp-admin/' );
		const screen = await page.goto( SCREEN );
		expect( screen?.status(), 'our screen loads' ).toBe( 200 );
		expect( page.url() ).toContain( 'page=performant-document-library' );
		await expect( page.getByRole( 'heading', { name: 'Document Library', level: 1 } ) ).toBeVisible();
		await page.waitForLoadState( 'load' );
		expect( adminErrors, `JavaScript errors on our screen with ${ plugin }` ).toEqual( [] );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] }, userAgent: VISITOR_AGENT } );
		const visitorPage = await visitor.newPage();
		const visitorErrors = pageErrors( visitorPage );
		expect( ( await visitorPage.goto( libraryUrl ) )?.status() ).toBe( 200 );
		// Once, not twice: no double processing of our block.
		await expect( visitorPage.locator( '.perfdocs-library' ) ).toHaveCount( 1 );
		await expect( visitorPage.locator( '.perfdocs-count' ) ).toHaveText( 'Showing 1–8 of 8 documents' );
		await visitorPage.waitForLoadState( 'load' );
		expect( visitorErrors, `JavaScript errors on the library page with ${ plugin }` ).toEqual( [] );

		const before = downloads( openId );
		const served = await visitor.request.get( `/?perfdocs_doc=${ openId }`, { maxRedirects: 0 } );
		expect( served.status(), 'the download answers' ).toBe( 200 );
		expect( served.headers()[ 'content-disposition' ] ).toMatch( /^attachment/ );
		expect( downloads( openId ), 'the download counts once' ).toBe( before + 1 );
		await visitor.close();
	}

	for ( const slug of [ 'classic-editor', 'elementor', 'wordpress-seo' ] ) {
		test( `${ slug }: our screen, the library and a download are unchanged`, async ( { page, browser } ) => {
			test.setTimeout( 120_000 );
			activate( slug );
			await ourFlow( page, browser );
		} );
	}

	test( 'litespeed-cache with page caching on: the library page is cached, the stable link never is', async ( { page, browser, baseURL } ) => {
		test.setTimeout( 120_000 );
		// This stack is Apache, where LiteSpeed Cache leaves its page cache off; the fixture makes it act as on a
		// LiteSpeed server, where the X-LiteSpeed-Cache-Control header it sends is what the server's cache obeys.
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ LITESPEED_FIXTURE } ${ LITESPEED_PLUGIN }` );
		activate( 'litespeed-cache' );
		wpCli( 'option update litespeed.conf.cache 1' );
		// A site that forces public caching on every URL with perfdocs_doc in it: only DONOTCACHEPAGE keeps the link out.
		wpCli( 'option update litespeed.conf.cache-force_pub_uri \'["perfdocs_doc"]\' --format=json' );
		try {
			await ourFlow( page, browser );

			const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] }, userAgent: VISITOR_AGENT } );
			const cached = await visitor.request.get( libraryUrl );
			expect( cached.status() ).toBe( 200 );
			expect( cached.headers()[ 'x-litespeed-cache-control' ], 'a library page is cached for visitors' ).toMatch( /^public/ );
			const body = await cached.text();
			expect( body, 'the cached copy is the logged-out list' ).toContain( 'Showing 1–8 of 8 documents' );
			expect( body ).not.toContain( 'Valve dealer sheet' );

			for ( const id of [ openId, membersId ] ) {
				const before = downloads( id );
				for ( let i = 0; i < 2; i++ ) {
					const link = await visitor.request.get( `/?perfdocs_doc=${ id }`, { maxRedirects: 0 } );
					expect( link.status() ).toBe( id === openId ? 200 : 302 );
					expect( link.headers()[ 'cache-control' ] ).toBe( 'private, no-cache' );
					expect( link.headers()[ 'x-litespeed-cache-control' ], 'the stable link is never cached (DONOTCACHEPAGE)' ).toBe( 'no-cache' );
				}
				// Each request reached the counter: none was answered from a cache.
				expect( downloads( id ) ).toBe( before + ( id === openId ? 2 : 0 ) );
			}
			await visitor.close();
		} finally {
			wpCli( 'option update litespeed.conf.cache-force_pub_uri \'[]\' --format=json' );
			wpCli( 'option update litespeed.conf.cache 0' );
		}
	} );
} );
