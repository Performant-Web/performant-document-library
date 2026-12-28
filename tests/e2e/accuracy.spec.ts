import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// QUALITY §9 accuracy: the screen and WP-CLI make claims about the site (counts, statuses, limits). This builds
// one known state through WP-CLI and the public download link, then compares what the screen says with
// WP-CLI and core. Documents are matched by title, never by position. The "50 or more" cap stays in PHPUnit.
const DIR = 'wp-content/perfdocs-accuracy';
const PLUGIN_DIR = 'wp-content/plugins/performant-document-library/tests/e2e/fixtures';
const MU = 'wp-content/mu-plugins/perfdocs-accuracy-limit.php';

const ENDED = '2020-01-01';

type Row = { id: string; title: string; status: string; downloads: number; expires: string; access: string };
type Problem = { id: number; document: number; number: number; problem: string };

/** WP-CLI in the site's container, stdout and stderr together; a non-zero exit (a refusal) is not an error here. */
const wp = ( args: string ): string => testsCli( `wp ${ args } 2>&1 || true` );
const json = < T >( args: string ): T => JSON.parse( wp( `${ args } --format=json` ).trim() ) as T;

function reset(): void {
	testsCli( `wp post delete $(wp post list --post_type=perfdocs_doc --post_status=publish,draft,pending,future,private,trash --format=ids) --force >/dev/null 2>&1 || true; rm -rf ${ DIR } ${ MU }; wp option delete perfdocs_accuracy_limit >/dev/null 2>&1 || true` );
	wp( 'eval \'\\Performant\\DocumentLibrary\\Status::replace_missing( array() );\'' );
}

/** Add one document from a new file, through the CLI; returns its ID, or 0 if it was refused. */
function add( title: string, extra = '' ): number {
	testsCli( `printf '%s' '${ title }' > ${ DIR }/${ title.replace( / /g, '-' ) }.txt` );
	const out = wp( `performant-docs add ${ DIR }/${ title.replace( / /g, '-' ) }.txt --title='${ title }' ${ extra }` );
	const match = out.match( /Added (\d+):/ );
	return match ? Number( match[ 1 ] ) : 0;
}

test.describe( 'Screen and CLI claims match their source of truth', () => {
	// One state, built once: a failure stops the rest rather than restarting the worker on a second state.
	test.describe.configure( { mode: 'serial' } );
	const ids: Record< string, number > = {};

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		reset();
		testsCli( `mkdir -p ${ DIR } wp-content/mu-plugins && cp ${ PLUGIN_DIR }/accuracy-limit.php ${ MU }` );
		ids.alpha = add( 'Acc Alpha', '--publish --access=members' );
		ids.bravo = add( 'Acc Bravo', `--publish --expires=${ ENDED }` );
		ids.charlie = add( 'Acc Charlie', '--publish' );
		ids.delta = add( 'Acc Delta', '--publish' );
		ids.echo = add( 'Acc Echo', '--publish' );
		ids.foxtrot = add( 'Acc Foxtrot', '--publish' );
		ids.golf = add( 'Acc Golf' ); // a draft
		ids.hotel = add( 'Acc Hotel', '--publish' );
		wp( `post delete ${ ids.hotel }` ); // to the trash
		// A file removed by hand twice, one changed in place.
		for ( const name of [ 'Acc-Charlie', 'Acc-Delta' ] ) {
			const stored = wp( `eval '$v = (array) \\Performant\\DocumentLibrary\\Versions::current( ${ ids[ name.slice( 4 ).toLowerCase() ] } ); echo $v["stored_name"];'` ).trim();
			testsCli( `rm -f "$(wp eval 'echo \\Performant\\DocumentLibrary\\Store::path( "${ stored }" );')"` );
		}
		const alpha = wp( `eval '$v = (array) \\Performant\\DocumentLibrary\\Versions::current( ${ ids.alpha } ); echo \\Performant\\DocumentLibrary\\Store::path( $v["stored_name"] );'` ).trim();
		testsCli( `printf 'changed' >> "${ alpha }"` );
	} );

	test.afterAll( () => {
		reset();
	} );

	test( 'every document was added, and a refused file is counted as refused', () => {
		for ( const [ key, id ] of Object.entries( ids ) ) {
			expect( id, key ).toBeGreaterThan( 0 );
		}
		testsCli( `printf 'x' > ${ DIR }/refused.php; printf 'ok' > ${ DIR }/Acc-Extra.txt` );
		const before = Number( wp( 'post list --post_type=perfdocs_doc --post_status=publish,draft,pending,future,private,trash --format=count' ).trim() );
		const out = wp( `performant-docs add ${ DIR }/refused.php ${ DIR }/Acc-Extra.txt --title=x` );
		expect( out ).toContain( '--title can only be used with one file' );
		const second = wp( `performant-docs add ${ DIR }/refused.php ${ DIR }/Acc-Extra.txt` );
		expect( second ).toContain( '1 added, 1 refused.' );
		const after = Number( wp( 'post list --post_type=perfdocs_doc --post_status=publish,draft,pending,future,private,trash --format=count' ).trim() );
		expect( after - before, 'posts created in the run' ).toBe( 1 );
		wp( `post delete $(wp post list --post_type=perfdocs_doc --post_status=draft --s=Extra --format=ids) --force` );
	} );

	test( 'verify reports the missing and the changed files, and the screen counts the missing', async ( { admin, page } ) => {
		const out = wp( 'performant-docs verify --format=json' );
		const problems = JSON.parse( out.slice( out.indexOf( '[' ), out.lastIndexOf( ']' ) + 1 ) ) as Problem[];
		const byDoc = ( kind: string ) => problems.filter( ( p ) => p.problem === kind ).map( ( p ) => p.document ).sort();
		// Version rows left by documents other specs deleted can also be reported; ours are matched by document.
		const mine = [ ids.alpha, ids.bravo, ids.charlie, ids.delta, ids.echo, ids.foxtrot, ids.golf ];
		expect( byDoc( 'missing' ).filter( ( id ) => mine.includes( id ) ) ).toEqual( [ ids.charlie, ids.delta ].sort() );
		expect( byDoc( 'changed' ).filter( ( id ) => mine.includes( id ) ) ).toEqual( [ ids.alpha ] );
		const total = problems.filter( ( p ) => p.problem === 'missing' ).length;
		expect( out ).toContain( `${ total } missing, ${ problems.length - total } changed.` );

		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		const header = page.locator( '.perfdocs-status-amber' );
		const label = total === 1 ? '1 file is' : `${ total } files are`;
		await expect( header ).toContainText( `${ label } missing from the documents folder` );
		await expect( header.getByRole( 'link', { name: 'Acc Charlie' } ) ).toBeVisible();
		await expect( header.getByRole( 'link', { name: 'Acc Delta' } ) ).toBeVisible();
	} );

	test( 'the Documents line matches core and WP-CLI, expired included', async ( { admin, page } ) => {
		const count = ( status: string ) => Number( wp( `post list --post_type=perfdocs_doc --post_status=${ status } --format=count` ).trim() );
		const published = count( 'publish' );
		const drafts = count( 'draft' );
		const members = Number( wp( 'post list --post_type=perfdocs_doc --post_status=publish --meta_key=_perfdocs_access --meta_value=members --format=count' ).trim() );
		const today = testsCli( 'date +%F' ).trim();
		const rows = json< Row[] >( 'performant-docs list' );
		const expired = rows.filter( ( r ) => r.status === 'publish' && r.expires !== '' && r.expires < today ).length;
		expect( [ published, drafts, members, expired ] ).toEqual( [ 6, 1, 1, 1 ] );
		const noun = ( n: number, one: string, many: string ) => `${ n } ${ n === 1 ? one : many }`;
		const line = `${ published } published, ${ noun( drafts, 'draft', 'drafts' ) }, ${ members } for logged-in users only, ${ expired } expired.`;
		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		await expect( page.getByRole( 'heading', { name: 'Documents', exact: true } ).locator( '+ p' ) ).toHaveText( line );
	} );

	test( 'downloads: none counted yet, then the counter table decides the list', async ( { admin, page, browser, baseURL } ) => {
		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		await expect( page.getByText( 'No downloads counted yet.' ) ).toBeVisible();

		const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] }, userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AccuracyCheck' } );
		const want: Record< string, number > = { echo: 3, foxtrot: 1 };
		for ( const [ key, times ] of Object.entries( want ) ) {
			for ( let i = 0; i < times; i++ ) {
				const response = await visitor.request.get( `/?perfdocs_doc=${ ids[ key ] }` );
				expect( response.status(), `${ key } download` ).toBe( 200 );
			}
		}
		await visitor.close();

		const sums = wp( 'eval \'global $wpdb; $t = \\Performant\\DocumentLibrary\\Versions::table(); foreach ( $wpdb->get_results( "SELECT doc_id, SUM(downloads) AS n FROM $t GROUP BY doc_id HAVING n > 0" ) as $r ) { echo $r->doc_id . ":" . $r->n . "\\n"; }\'' )
			.trim().split( '\n' ).sort();
		expect( sums ).toEqual( [ `${ ids.echo }:3`, `${ ids.foxtrot }:1` ].sort() );
		// The CLI list says the same, by title.
		const listed = Object.fromEntries( json< Row[] >( 'performant-docs list' ).map( ( r ) => [ r.title, r.downloads ] ) );
		expect( [ listed[ 'Acc Echo' ], listed[ 'Acc Foxtrot' ], listed[ 'Acc Alpha' ] ] ).toEqual( [ 3, 1, 0 ] );

		await admin.visitAdminPage( 'upload.php', 'page=performant-document-library' );
		const table = page.locator( '.perfdocs-most-downloaded' );
		await expect( table.locator( 'tbody tr' ) ).toHaveCount( 2 );
		await expect( table.locator( 'tr', { has: page.getByRole( 'link', { name: 'Acc Echo' } ) } ).locator( 'td' ).nth( 1 ) ).toHaveText( '3' );
		await expect( table.locator( 'tr', { has: page.getByRole( 'link', { name: 'Acc Foxtrot' } ) } ).locator( 'td' ).nth( 1 ) ).toHaveText( '1' );
	} );

	test( 'the document limit counts trashed documents', async ( { admin, page } ) => {
		const total = Number( wp( 'post list --post_type=perfdocs_doc --post_status=publish,draft,pending,future,private,trash --format=count' ).trim() );
		expect( total ).toBe( 8 ); // 6 published + 1 draft + 1 trashed
		const trashed = Number( wp( 'post list --post_type=perfdocs_doc --post_status=trash --format=count' ).trim() );
		expect( trashed ).toBe( 1 );

		wp( `option update perfdocs_accuracy_limit ${ total }` );
		expect( wp( 'eval \'echo \\Performant\\DocumentLibrary\\DocumentType::max_documents();\'' ).trim() ).toBe( String( total ) );
		const refused = wp( `performant-docs add ${ DIR }/Acc-Extra.txt` );
		expect( refused ).toContain( `${ total } documents is the limit. Trashed documents count until the trash is emptied.` );
		expect( refused ).toContain( '0 added, 1 refused.' );
		await admin.visitAdminPage( 'post-new.php', 'post_type=perfdocs_doc' );
		await expect( page.locator( '#error-page' ) ).toContainText( `${ total } documents is the limit. Trashed documents count until the trash is emptied.` );

		// Emptying the trash frees one place.
		wp( `post delete ${ ids.hotel } --force` );
		expect( wp( `performant-docs add ${ DIR }/Acc-Extra.txt` ) ).toContain( '1 added, 0 refused.' );
	} );
} );
