import { createRequire } from 'node:module';
import type { Page } from '@playwright/test';

// axe-core comes with the dev tools already in package-lock.json; we inject it and call axe.run(),
// so no new dependency is added (issue #195, lead's decision).
const AXE_PATH = createRequire( __filename ).resolve( 'axe-core' );

export type AxeViolation = { id: string; impact: string | null; help: string; nodes: { target: unknown[] }[] };

/** Serious or critical WCAG 2.2 A and AA violations inside `include`, one line each. */
export async function seriousViolations( page: Page, include: string[] ): Promise< string[] > {
	await page.addScriptTag( { path: AXE_PATH } );
	const violations: AxeViolation[] = await page.evaluate( async ( selectors ) => {
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		const axe = ( window as any ).axe;
		const result = await axe.run(
			{ include: selectors.map( ( s: string ) => [ s ] ) },
			{ runOnly: { type: 'tag', values: [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] } }
		);
		return result.violations;
	}, include );
	return violations
		.filter( ( v ) => v.impact === 'serious' || v.impact === 'critical' )
		.map( ( v ) => `${ v.id } (${ v.impact }): ${ v.help } at ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` );
}
