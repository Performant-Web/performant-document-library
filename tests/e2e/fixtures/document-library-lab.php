<?php
/**
 * Test-only document-library lab (SPEC §12). tests/ never ships (.distignore).
 *
 * tests/e2e/utils/lab.ts copies this file into the tests site's wp-content/mu-plugins and removes it
 * afterwards. Its switches are one option, `perfdocs_lab` (an array, not autoloaded), read on each request:
 *
 * - probe: open | blocked | error | '' — answers a request whose URL path contains
 *   `/performant-document-library/probe-`: 200 with the probe file's own content, 403, or a transport error.
 * - rest_refuse_logged_out: true makes a logged-out request under `/performant-docs/` fail with 403.
 * - fail_query: a substring; a query on the versions table containing it becomes a query on a missing table.
 * - memory_limit: a PHP size such as '64M'; a stable-link or zip request (its query has perfdocs_doc or perfdocs_zip) runs under it. The
 *   request's answer carries X-Perfdocs-Lab-Memory-Limit, the limit in force, so the spec can check it.
 *
 * - zip_max_bytes: an integer; when set, the `perfdocs_zip_max_bytes` filter returns it (the zip's size limit, F11).
 *
 * Helpers for `wp eval` (the privacy and permissions specs): perfdocs_lab_snapshot() and perfdocs_lab_find().
 *
 * Every stored name a new version gets is appended to wp-content/perfdocs-lab-names.txt (a file, so the
 * names are never in the database the privacy test diffs).
 *
 * @package Performant\DocumentLibrary
 */

/**
 * One switch of the lab.
 *
 * @param string $key     Switch name.
 * @param mixed  $default Value when it is not set.
 * @return mixed
 */
function perfdocs_lab_switch( string $key, $default = '' ) {
	$lab = get_option( 'perfdocs_lab', array() );
	return is_array( $lab ) && isset( $lab[ $key ] ) ? $lab[ $key ] : $default;
}

/**
 * Add (or remove) the lab's hooks. PHPUnit's LabTest turns them on only for its own cases
 * (PERFDOCS_LAB_MANUAL), so other tests see no extra queries or requests.
 *
 * @param bool $on Whether the hooks are in.
 */
function perfdocs_lab_hooks( bool $on ): void {
	$fn = $on ? 'add_filter' : 'remove_filter';
	$fn( 'pre_http_request', 'perfdocs_lab_pre_http', 10, 3 );
	$fn( 'rest_authentication_errors', 'perfdocs_lab_rest_auth' );
	$fn( 'rest_pre_dispatch', 'perfdocs_lab_rest_dispatch', 10, 3 );
	$fn( 'query', 'perfdocs_lab_query' );
	$fn( 'perfdocs_version_added', 'perfdocs_lab_note_name', 10, 2 );
	$fn( 'perfdocs_zip_max_bytes', 'perfdocs_lab_zip_max_bytes' );
}

/**
 * The zip's size limit, when the switch sets one.
 *
 * @param mixed $bytes The limit so far.
 * @return mixed
 */
function perfdocs_lab_zip_max_bytes( $bytes ) {
	$limit = (int) perfdocs_lab_switch( 'zip_max_bytes', 0 );
	return $limit > 0 ? $limit : $bytes;
}

/**
 * The folder check's answers.
 *
 * @param mixed  $pre  Earlier answer.
 * @param array  $args Request arguments.
 * @param string $url  Address.
 * @return mixed
 */
function perfdocs_lab_pre_http( $pre, $args, $url ) {
	$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
	if ( ! preg_match( '#/performant-document-library/(probe-[0-9a-f]{32}\.txt)$#', $path, $found ) ) {
		return $pre;
	}
	$mode = perfdocs_lab_switch( 'probe' );
	if ( 'error' === $mode ) {
		return new WP_Error( 'http_request_failed', 'Operation timed out' );
	}
	if ( 'open' !== $mode && 'blocked' !== $mode ) {
		return $pre;
	}
	$body = '';
	if ( 'open' === $mode ) {
		$uploads = wp_upload_dir( null, false );
		$file    = $uploads['basedir'] . '/performant-document-library/' . $found[1];
		$body    = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
	return array(
		'headers'  => array(),
		'body'     => $body,
		'response' => array(
			'code'    => 'open' === $mode ? 200 : 403,
			'message' => 'open' === $mode ? 'OK' : 'Forbidden',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

/**
 * Whether a REST route is ours and the switch says to refuse it.
 *
 * @param string $route Route, such as /performant-docs/v1/library.
 */
function perfdocs_lab_refuses( string $route ): bool {
	return (bool) perfdocs_lab_switch( 'rest_refuse_logged_out', false ) && ! is_user_logged_in() && str_contains( $route, '/performant-docs/' );
}

/**
 * The "security plugin" of F4's criterion, as an authentication error.
 *
 * @param mixed $result Earlier result.
 * @return mixed
 */
function perfdocs_lab_rest_auth( $result ) {
	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
	if ( '' === $route ) {
		$route = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
	}
	return perfdocs_lab_refuses( $route ) ? new WP_Error( 'rest_forbidden', 'Refused by the lab.', array( 'status' => 403 ) ) : $result;
}

/**
 * The same refusal at dispatch, because rest_do_request() skips authentication.
 *
 * @param mixed           $result  Earlier result.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function perfdocs_lab_rest_dispatch( $result, $server, $request ) {
	return perfdocs_lab_refuses( $request->get_route() ) ? new WP_Error( 'rest_forbidden', 'Refused by the lab.', array( 'status' => 403 ) ) : $result;
}

/**
 * Lower PHP's memory limit for a stable-link or zip request, when the switch says so. Runs at mu-plugin load, before
 * init, so Front\Download and Front\ZipDownload run under the limit (SPEC §10, §15.2, §15.3). Test-only: tests/ never ships.
 */
function perfdocs_lab_memory_limit(): void {
	if ( ! isset( $_GET['perfdocs_doc'] ) && ! isset( $_GET['perfdocs_zip'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$limit = (string) perfdocs_lab_switch( 'memory_limit' );
	if ( '' !== $limit ) {
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
	}
	header( 'X-Perfdocs-Lab-Memory-Limit: ' . ini_get( 'memory_limit' ) );
}

/**
 * Make a chosen query on the versions table fail.
 *
 * @param string $sql Query.
 */
function perfdocs_lab_query( $sql ) {
	global $wpdb;
	// Reading the option runs a query, which comes back here: do not recurse.
	static $reading = false;
	if ( $reading || ! str_contains( $sql, 'perfdocs_versions' ) ) {
		return $sql;
	}
	$reading = true;
	$needle  = (string) perfdocs_lab_switch( 'fail_query' );
	$reading = false;
	if ( '' !== $needle && str_contains( $sql, $wpdb->prefix . 'perfdocs_versions' ) && str_contains( $sql, $needle ) ) {
		return 'SELECT * FROM perfdocs_lab_no_such_table';
	}
	return $sql;
}

/**
 * Append the new version's stored name to the names file.
 *
 * @param int $doc_id     Document ID.
 * @param int $version_id Version ID.
 */
function perfdocs_lab_note_name( $doc_id, $version_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'perfdocs_versions';
	$name  = $wpdb->get_var( $wpdb->prepare( "SELECT stored_name FROM {$table} WHERE id = %d", $version_id ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( is_string( $name ) && '' !== $name ) {
		file_put_contents( WP_CONTENT_DIR . '/perfdocs-lab-names.txt', $name . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
}

/**
 * The database as the privacy and permissions specs compare it: every table's row count, the value of every
 * option whose name starts `perfdocs_` (except the lab's own switches), and every version row.
 *
 * @return array<string, mixed>
 */
function perfdocs_lab_snapshot(): array {
	global $wpdb;
	$tables = array();
	foreach ( (array) $wpdb->get_col( 'SHOW TABLES' ) as $table ) { // phpcs:ignore WordPress.DB
		$tables[ $table ] = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB
	}
	$options = array();
	$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( 'perfdocs_' ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB
	foreach ( $rows as $row ) {
		if ( 'perfdocs_lab' !== $row['option_name'] ) {
			$options[ $row['option_name'] ] = $row['option_value'];
		}
	}
	$versions = (array) $wpdb->get_results( 'SELECT * FROM `' . $wpdb->prefix . 'perfdocs_versions` ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB
	return array(
		'tables'   => $tables,
		'options'  => $options,
		'versions' => $versions,
	);
}

/**
 * Where any of the needles is stored: in an option, postmeta, usermeta or our versions table.
 *
 * @param string[] $needles Strings such as a user agent or an IP address.
 * @return string[] One line per place, empty when nothing holds them.
 */
function perfdocs_lab_find( array $needles ): array {
	global $wpdb;
	$found   = array();
	$columns = array(
		$wpdb->options  => array( 'option_name', 'option_value' ),
		$wpdb->postmeta => array( 'meta_key', 'meta_value' ),
		$wpdb->usermeta => array( 'meta_key', 'meta_value' ),
	);
	$versions             = $wpdb->prefix . 'perfdocs_versions';
	$columns[ $versions ] = array( 'label', 'note', 'file_name', 'stored_name', 'ext', 'mime', 'sha256' );
	foreach ( $columns as $table => $names ) {
		foreach ( $names as $column ) {
			foreach ( $needles as $needle ) {
				// Core keeps a login's IP address and user agent in the user's session_tokens; that is not ours.
				$skip  = $wpdb->usermeta === $table ? " AND meta_key <> 'session_tokens'" : '';
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . $table . '` WHERE `' . $column . '` LIKE %s' . $skip, '%' . $wpdb->esc_like( $needle ) . '%' ) ); // phpcs:ignore WordPress.DB
				if ( $count ) {
					$found[] = "{$table}.{$column} holds {$needle} ({$count})";
				}
			}
		}
	}
	return $found;
}

if ( ! defined( 'PERFDOCS_LAB_MANUAL' ) ) {
	perfdocs_lab_hooks( true );
	perfdocs_lab_memory_limit();
}
