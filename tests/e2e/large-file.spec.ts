import { createHash } from 'node:crypto';
import { request as playwrightRequest } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, testsCli } from './utils/debug-log';
import { fixtureDocs } from './utils/fixture';
import { lab, labSet } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// SPEC F2, §10, §12, §15.2 and Must never 7: a 128 MB file is streamed, never read into memory. Served through
// the real web server with PHP's memory limit at 64 MB (the lab's memory_limit switch), it must arrive whole and
// unchanged, and the request's peak memory must stay under the limit.
const FIXTURE = 'wp-content/plugins/performant-document-library/tests/e2e/fixtures/large-file.php';
const SIZE = 134_217_728;
const LIMIT = 67_108_864;

test.describe( 'A 128 MB file under a 64 MB memory limit', () => {
	let docId: number;
	let sha256: string;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		docId = ( JSON.parse( testsCli( `wp eval-file ${ FIXTURE } make` ) ) as { id: number } ).id;
		const doc = fixtureDocs().find( ( d ) => d.id === docId );
		sha256 = doc?.current?.sha256 ?? '';
		expect( sha256, 'the large file has a current version row' ).toMatch( /^[0-9a-f]{64}$/ );
		lab( 'on' );
		labSet( { memory_limit: '64M' } );
		perfHarness( 'on' );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		testsCli( `wp eval-file ${ FIXTURE } clear` );
		lab( 'off' );
	} );

	test( 'arrives whole, with the row\'s SHA-256, under a 64 MB limit', async ( { baseURL }, testInfo ) => {
		test.setTimeout( 300_000 );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		try {
			const path = `/?perfdocs_doc=${ docId }`;
			const response = await visitor.get( path, { maxRedirects: 0, headers: { 'X-Perfdocs-Perf': '1' } } );
			expect( response.status() ).toBe( 200 );
			expect( response.headers()[ 'content-length' ] ).toBe( String( SIZE ) );
			expect( response.headers()[ 'x-perfdocs-lab-memory-limit' ], 'the limit in force for this request' ).toBe( '64M' );

			const body = await response.body();
			expect( body.length ).toBe( SIZE );
			expect( createHash( 'sha256' ).update( body ).digest( 'hex' ) ).toBe( sha256 );

			const sample = perfSamples()[ path ] ?? [];
			expect( sample.length, 'one perf sample for the download' ).toBe( 1 );
			await testInfo.attach( 'peak-memory.txt', { body: `peak ${ sample[ 0 ].memory } bytes`, contentType: 'text/plain' } );
			console.log( 'large file peak memory', sample[ 0 ].memory );
			expect( sample[ 0 ].memory ).toBeLessThan( LIMIT );
		} finally {
			await visitor.dispose();
		}
	} );

	test( 'a Range from byte 100,000,000 arrives as a 206 with the right bytes', async ( { baseURL } ) => {
		test.setTimeout( 300_000 );
		const start = 100_000_000;
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		try {
			const path = `/?perfdocs_doc=${ docId }&range=1`;
			const response = await visitor.get( path, { maxRedirects: 0, headers: { 'X-Perfdocs-Perf': '1', Range: `bytes=${ start }-` } } );
			expect( response.status() ).toBe( 206 );
			expect( response.headers()[ 'content-range' ] ).toBe( `bytes ${ start }-${ SIZE - 1 }/${ SIZE }` );
			const body = await response.body();
			expect( body.length ).toBe( SIZE - start );
			// Byte i (i >= 9) is "0123456789abcdef"[ i mod 16 ]; the offset is a multiple of 16.
			const hash = createHash( 'sha256' );
			const block = Buffer.from( '0123456789abcdef'.repeat( 4096 ) );
			for ( let left = SIZE - start; left > 0; left -= block.length ) {
				hash.update( left >= block.length ? block : block.subarray( 0, left ) );
			}
			expect( createHash( 'sha256' ).update( body ).digest( 'hex' ) ).toBe( hash.digest( 'hex' ) );
			const sample = perfSamples()[ path ] ?? [];
			expect( sample.length, 'one perf sample for the range download' ).toBe( 1 );
			expect( sample[ 0 ].memory ).toBeLessThan( LIMIT );
		} finally {
			await visitor.dispose();
		}
	} );
} );
