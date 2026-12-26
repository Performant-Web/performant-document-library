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

// SPEC F11, §10 v0.2, §12 (Must never 7) and §15.3: the zip of four large documents is written by hand as it is
// sent, so a 400 MB total arrives whole under a 64 MB memory limit with the request's peak memory under 8 MB. The
// nightly sends the full 400 MB; a sandbox that can't hold it sets PERFDOCS_LARGE_ZIP_MB to a smaller total, which
// runs the same path at that size (the test never skips).
const ZIP_TOTAL = Number( process.env.PERFDOCS_LARGE_ZIP_MB || 400 ) * 1_048_576;
const ZIP_PEAK = 8_388_608;

/** CRC-32 (the zip's, IEEE 802.3) of a buffer, by table. */
const CRC_TABLE = Array.from( { length: 256 }, ( _, n ) => {
	let c = n;
	for ( let k = 0; k < 8; k++ ) {
		c = c & 1 ? 0xedb88320 ^ ( c >>> 1 ) : c >>> 1;
	}
	return c >>> 0;
} );
function crc32( bytes: Buffer ): number {
	let crc = 0xffffffff;
	for ( let i = 0; i < bytes.length; i++ ) {
		crc = CRC_TABLE[ ( crc ^ bytes[ i ] ) & 0xff ] ^ ( crc >>> 8 );
	}
	return ( crc ^ 0xffffffff ) >>> 0;
}

/** Each stored entry's name, header CRC and the CRC of its bytes, walking the local headers from the start. */
function zipEntries( body: Buffer ): { name: string; crc: number; actual: number }[] {
	const entries: { name: string; crc: number; actual: number }[] = [];
	let at = 0;
	while ( at + 30 <= body.length && body.readUInt32LE( at ) === 0x04034b50 ) {
		const size = body.readUInt32LE( at + 18 );
		const nameLength = body.readUInt16LE( at + 26 );
		const start = at + 30 + nameLength + body.readUInt16LE( at + 28 );
		entries.push( {
			name: body.subarray( at + 30, at + 30 + nameLength ).toString( 'utf8' ),
			crc: body.readUInt32LE( at + 14 ),
			actual: crc32( body.subarray( start, start + size ) ),
		} );
		at = start + size;
	}
	return entries;
}

test.describe( 'The zip of four large documents under a 64 MB memory limit', () => {
	let made: { ids: number[]; crcs: number[] };

	test.beforeAll( async ( { requestUtils } ) => {
		test.setTimeout( 600_000 );
		await setPluginStatus( requestUtils, 'active' );
		made = JSON.parse( testsCli( `wp eval-file ${ FIXTURE } zip ${ Math.floor( ZIP_TOTAL / 4 ) }` ) );
		expect( made.ids ).toHaveLength( 4 );
		lab( 'on' );
		labSet( { memory_limit: '64M' } );
		perfHarness( 'on' );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		testsCli( `wp eval-file ${ FIXTURE } clear` );
		lab( 'off' );
	} );

	test( 'arrives whole with each entry\'s CRC-32, peak memory under 8 MB', async ( { baseURL }, testInfo ) => {
		test.setTimeout( 600_000 );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		try {
			const response = await visitor.get( `/?perfdocs_zip=${ made.ids.join( ',' ) }`, {
				maxRedirects: 0,
				timeout: 600_000,
				headers: { 'X-Perfdocs-Perf': '1' },
			} );
			expect( response.status() ).toBe( 200 );
			expect( response.headers()[ 'x-perfdocs-lab-memory-limit' ], 'the limit in force for this request' ).toBe( '64M' );
			const body = await response.body();
			expect( String( body.length ), 'the bytes received equal Content-Length' ).toBe( response.headers()[ 'content-length' ] );
			expect( body.length ).toBeGreaterThan( ZIP_TOTAL );

			const entries = zipEntries( body );
			expect( entries.map( ( e ) => e.name ) ).toEqual( [ 1, 2, 3, 4 ].map( ( n ) => `large-zip-${ n }.pdf` ) );
			for ( const [ i, entry ] of entries.entries() ) {
				expect( entry.crc, `${ entry.name }: the header's CRC-32 is the file's` ).toBe( made.crcs[ i ] );
				expect( entry.actual, `${ entry.name }: the bytes sent have that CRC-32` ).toBe( made.crcs[ i ] );
			}

			const samples = Object.entries( perfSamples() ).filter( ( [ uri ] ) => uri.includes( 'perfdocs_zip=' ) ).flatMap( ( [ , list ] ) => list );
			expect( samples.length, 'one perf sample for the zip' ).toBe( 1 );
			await testInfo.attach( 'zip-peak-memory.txt', { body: `total ${ ZIP_TOTAL } bytes, peak ${ samples[ 0 ].memory } bytes, ${ samples[ 0 ].ours } queries of ours`, contentType: 'text/plain' } );
			console.log( 'zip of four peak memory', ZIP_TOTAL, samples[ 0 ] );
			expect( samples[ 0 ].memory ).toBeLessThan( ZIP_PEAK );
		} finally {
			await visitor.dispose();
		}
	} );
} );
