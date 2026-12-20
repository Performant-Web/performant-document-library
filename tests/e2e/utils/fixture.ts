import { testsCli, wpCli } from './debug-log';

/** The small product fixture (SPEC §12), loaded fresh through the plugin's own add-version path. */
export function loadSmallFixture(): void {
	wpCli( 'eval-file wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php small' );
}

export type FixtureDoc = {
	id: number;
	title: string;
	status: string;
	access: string;
	current: { number: number; sha256: string; stored_name: string; file_name: string } | null;
};

/** Every fixture document with its current version row (the row, not the file, is what the spec compares to). */
export function fixtureDocs(): FixtureDoc[] {
	const php =
		"$out = array(); foreach ( get_posts( array( 'post_type' => 'perfdocs_doc', 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) { " +
		"$r = Performant\\DocumentLibrary\\Versions::current( $p->ID ); $r = is_object( $r ) ? (array) $r : null; " +
		"$out[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status, 'access' => Performant\\DocumentLibrary\\DocumentType::access( $p->ID ), " +
		"'current' => $r ? array( 'number' => (int) $r['number'], 'sha256' => $r['sha256'], 'stored_name' => $r['stored_name'], 'file_name' => $r['file_name'] ) : null ); } echo wp_json_encode( $out );";
	return JSON.parse( testsCli( `wp eval '${ php }'` ) ) as FixtureDoc[];
}

export const SUBSCRIBER = { login: 'perfdocs-leak-subscriber', password: 'perfdocs-leak-Subscriber-1!' };

/** A subscriber with a fixed login, deleted first when a run left one behind. */
export function makeSubscriber(): void {
	removeSubscriber();
	wpCli( `user create ${ SUBSCRIBER.login } ${ SUBSCRIBER.login }@example.test --role=subscriber --user_pass='${ SUBSCRIBER.password }'` );
}

export function removeSubscriber(): void {
	wpCli( `user delete ${ SUBSCRIBER.login } --yes` );
}

/** The permalink structure now in force ('' for plain). */
export function getPermalinks(): string {
	return wpCli( 'option get permalink_structure' ).trim();
}

export function setPermalinks( structure: string ): void {
	wpCli( `rewrite structure '${ structure }' --hard` );
}
