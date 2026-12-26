/** Reads a zip's entry names (SPEC F11). Shared by the zip and leak specs. */

// The entry names of a zip, read from its central directory (the body is latin1, one character per byte).
export function zipEntryNames( body: string ): string[] {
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
