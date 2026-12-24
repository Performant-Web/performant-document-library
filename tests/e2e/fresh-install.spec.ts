import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { lab, labSet } from './utils/lab';
import { outboundLogger, outboundRequests, testsCli, wpCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// SPEC P5 and Must never 8 (§12): on a fresh install nothing asks for an account, a key or a card, no notice of
// ours is on the dashboard, and no request leaves on activation, on any screen, on the front end or in a job;
// "Check now" sends exactly one, to the site itself.
const OURS = 'plugins/performant-document-library/';
// Core's own requests (the dashboard's news feed, Browse Happy) are not ours: only calls from our files count.
const fromUs = () => outboundRequests().filter( ( request ) => request.callers.some( ( file ) => file.startsWith( OURS ) ) );
const ASKS = /account|licen|upgrade|pro |credit card/i;

test.describe( 'Fresh install (P5, Must never 8)', () => {
	test.describe.configure( { timeout: 300_000 } );
	let pageId = 0;
	let pagePath = '/';

	test.beforeAll( async ( { requestUtils } ) => {
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Fresh library', status: 'publish', content: '<!-- wp:performant/document-library /-->' },
		} );
		pageId = page.id;
		pagePath = new URL( page.link ).pathname + new URL( page.link ).search;
		lab( 'on' );
		labSet( { probe: 'blocked' } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		lab( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
	} );

	test( 'sends nothing until "Check now", then one request to the site itself', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-document-library --skip-delete' ) ).toContain( 'Success' );
		outboundLogger( 'on' );
		await setPluginStatus( requestUtils, 'active' );

		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '[data-perfdocs-notice]' ), 'no notice of ours on the dashboard' ).toHaveCount( 0 );
		await expect( page.locator( '#wpbody-content .notice:visible', { hasText: /document library|performant/i } ) ).toHaveCount( 0 );

		await page.goto( OUR_SCREEN as string );
		const text = await page.locator( '#wpbody-content' ).innerText();
		expect( text.match( ASKS ), 'our screen asks for nothing' ).toBeNull();
		await page.goto( '/wp-admin/edit.php?post_type=perfdocs_doc' );
		await page.goto( '/wp-admin/post-new.php?post_type=perfdocs_doc' );
		await page.goto( pagePath );
		testsCli( `wp eval 'Performant\\DocumentLibrary\\Core\\Jobs::run( "cleanup" );'` );

		expect( fromUs(), 'no request of ours before "Check now"' ).toEqual( [] );

		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page ).toHaveURL( /page=performant-document-library/ );
		const sent = fromUs();
		expect( sent.length, JSON.stringify( sent.map( ( r ) => r.url ) ) ).toBe( 1 );
		expect( sent[ 0 ].loopback, sent[ 0 ].url ).toBe( true );
		expect( new URL( sent[ 0 ].url ).host ).toBe( new URL( page.url() ).host );
	} );
} );
