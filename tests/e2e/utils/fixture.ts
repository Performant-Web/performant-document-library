import { testsCli, wpCli } from './debug-log';

/** The small product fixture (SPEC §12), loaded fresh through the plugin's own add-version path. */
export function loadSmallFixture(): void {
	wpCli( 'eval-file wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php small' );
}

/** Delete every document (and with it the version rows and files), so specs that run later start from an empty library. */
export function clearSmallFixture(): void {
	testsCli( `wp eval 'require "wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php"; perfdocs_fixture_clear();'` );
}

export const SUBSCRIBER = { login: 'perfdocs-leak-subscriber', password: 'perfdocs-leak-Subscriber-1!' };

/** The v0.2 fixture (SPEC §12) on top of the small one: a roles document, two with end dates, attachments, three users. */
export function loadV02Fixture(): void {
	wpCli( 'eval-file wp-content/plugins/performant-document-library/tests/fixtures/documents-v02/load.php v02' );
}

export function clearV02Fixture(): void {
	testsCli( `wp eval 'require "wp-content/plugins/performant-document-library/tests/fixtures/documents-v02/load.php"; perfdocs_fixture_v02_clear();'` );
}

/** The fixed logins of the v0.2 fixture's users. */
export const V02_USERS = {
	subscriber: SUBSCRIBER,
	editor: { login: 'perfdocs-v02-editor', password: 'perfdocs-v02-Editor-1!' },
	administrator: { login: 'perfdocs-v02-administrator', password: 'perfdocs-v02-Admin-1!' },
};

export type FixtureDoc = {
	id: number;
	title: string;
	status: string;
	access: string;
	current: { number: number; sha256: string; stored_name: string; file_name: string } | null;
};

/** Every fixture document with its current version row (the row, not the file, is what the spec compares to). */
export function fixtureDocs(): FixtureDoc[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-document-library/tests/e2e/fixtures/fixture-docs.php' ) ) as FixtureDoc[];
}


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
