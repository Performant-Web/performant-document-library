import type { APIRequestContext, Page } from '@playwright/test';
import { testsCli, wpCli } from './debug-log';

/**
 * The document-library lab (SPEC §12, tests/e2e/fixtures/document-library-lab.php): `on` copies it into the
 * tests site's mu-plugins with no switches set and no names file, `off` removes all of it.
 */
export function lab( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-document-library/tests/e2e/fixtures/document-library-lab.php wp-content/mu-plugins/perfdocs-lab.php && rm -f wp-content/perfdocs-lab-names.txt'
			: 'rm -f wp-content/mu-plugins/perfdocs-lab.php wp-content/perfdocs-lab-names.txt'
	);
	if ( action === 'off' ) {
		wpCli( 'option delete perfdocs_lab' );
	}
}

export type LabSwitches = {
	probe?: 'open' | 'blocked' | 'error' | '';
	rest_refuse_logged_out?: boolean;
	fail_query?: string;
	memory_limit?: string;
	zip_max_bytes?: number;
};

/** Set the lab's switches (all of them: a key left out is off). */
export function labSet( switches: LabSwitches ): void {
	// The JSON comes from our own constants; single quotes are doubled for the shell.
	const json = JSON.stringify( switches ).replace( /'/g, "'\\''" );
	wpCli( `option update perfdocs_lab '${ json }' --format=json` );
}

/** Every stored name created since the lab went on, one per line in the file. */
export function labStoredNames(): string[] {
	return testsCli( 'cat wp-content/perfdocs-lab-names.txt 2>/dev/null || true' )
		.split( '\n' )
		.filter( ( line ) => line.trim() );
}

/** Set a document's end date to today plus `days` in the site's time zone (negative for the past) through WP-CLI. */
export function labSetEndDate( id: number, days: number ): void {
	wpCli( `eval 'update_post_meta( ${ Math.trunc( id ) }, "_perfdocs_expires", wp_date( "Y-m-d", strtotime( wp_date( "Y-m-d" ) . " ${ days >= 0 ? '+' : '-' }${ Math.abs( Math.trunc( days ) ) } days" ) ) );'` );
}

export type RecordedResponse = { url: string; status: number; headers: Record< string, string >; body: string };

/**
 * Keep each response of a page (or of an API request context) in memory: status, headers and body
 * (text bodies as text, binary bodies as latin1). The response log of the leak test (Must never 1).
 * F2 closes every output buffer before streaming, so this is recorded on the client side.
 */
export function recordResponses( target: Page | APIRequestContext ): RecordedResponse[] {
	const log: RecordedResponse[] = [];
	const keep = async ( response: { url(): string; status(): number; headers(): Record< string, string >; body(): Promise< Buffer > } ) => {
		const headers = response.headers();
		let body = '';
		try {
			const buffer = await response.body();
			const type = headers[ 'content-type' ] ?? '';
			body = /^text\/|json|xml|javascript/.test( type ) ? buffer.toString( 'utf8' ) : buffer.toString( 'latin1' );
		} catch {
			// A redirect or an aborted request has no body.
		}
		log.push( { url: response.url(), status: response.status(), headers, body } );
	};
	// An APIRequestContext is an event emitter too, but only a page emits 'response' events; it is the one with no fetch().
	if ( ! ( 'fetch' in target ) ) {
		( target as Page ).on( 'response', keep );
	} else {
		const context = target as APIRequestContext;
		for ( const method of [ 'get', 'post', 'head', 'put', 'delete', 'patch', 'fetch' ] as const ) {
			const original = context[ method ].bind( context );
			( context as unknown as Record< string, unknown > )[ method ] = async ( ...args: Parameters< typeof original > ) => {
				const response = await original( ...args );
				await keep( response );
				return response;
			};
		}
	}
	return log;
}

export type LabSnapshot = {
	tables: Record< string, number >;
	options: Record< string, string >;
	versions: Array< Record< string, string > >;
};

/** The lab's database snapshot (row counts, our options, the version rows). */
export function labSnapshot(): LabSnapshot {
	return JSON.parse( testsCli( `wp eval 'echo wp_json_encode( perfdocs_lab_snapshot() );'` ) ) as LabSnapshot;
}

/** Where the needles are stored in options, postmeta, usermeta or our table; empty when nowhere. */
export function labFind( needles: string[] ): string[] {
	const encoded = Buffer.from( JSON.stringify( needles ) ).toString( 'base64' );
	return JSON.parse( testsCli( `wp eval 'echo wp_json_encode( perfdocs_lab_find( json_decode( base64_decode( "${ encoded }" ), true ) ) );'` ) ) as string[];
}
