<?php
/**
 * Test-only (tests/e2e/large-file.spec.ts, SPEC §10 and §15.2): make or delete the 128 MB document of the
 * large-file test. Run with `wp eval-file <this file> make` or `... clear`; `make` prints the document's ID
 * as JSON, `clear` deletes it (and its file) permanently.
 *
 * The file is written in 64 KB chunks of a fixed pattern, so it is deterministic and never all in memory.
 * It is added through the fixture helper, which goes through Documents::add_version(), the product's path.
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- the fixture writes a real file on purpose.

require_once __DIR__ . '/../../fixtures/documents/load.php';

use Performant\DocumentLibrary\DocumentType;

const PERFDOCS_LARGE_TITLE = 'Large file test';
const PERFDOCS_LARGE_SIZE  = 134217728; // 128 MiB.

$perfdocs_action = $args[0] ?? '';

if ( 'clear' === $perfdocs_action ) {
	foreach ( get_posts( array( 'post_type' => DocumentType::POST_TYPE, 'title' => PERFDOCS_LARGE_TITLE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $perfdocs_id ) {
		wp_delete_post( (int) $perfdocs_id, true );
	}
	return;
}

if ( 'make' === $perfdocs_action ) {
	$perfdocs_dir  = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-large-file-' . wp_generate_password( 8, false );
	$perfdocs_path = $perfdocs_dir . '/large-file.pdf';
	mkdir( $perfdocs_dir );
	$perfdocs_pattern = str_repeat( '0123456789abcdef', 4096 ); // 64 KB.
	$perfdocs_handle  = fopen( $perfdocs_path, 'wb' );
	$perfdocs_written = 0;
	while ( $perfdocs_written < PERFDOCS_LARGE_SIZE ) {
		$perfdocs_chunk = $perfdocs_written === 0 ? "%PDF-1.4\n" . substr( $perfdocs_pattern, 9 ) : $perfdocs_pattern;
		fwrite( $perfdocs_handle, $perfdocs_chunk );
		$perfdocs_written += strlen( $perfdocs_chunk );
	}
	fclose( $perfdocs_handle );

	$perfdocs_doc = perfdocs_fixture_document( PERFDOCS_LARGE_TITLE, 'publish', 'public', '2026-01-01' );
	perfdocs_fixture_version( $perfdocs_doc, $perfdocs_path, 'large-file.pdf', '2026-01-01' );
	unlink( $perfdocs_path );
	rmdir( $perfdocs_dir );

	echo wp_json_encode( array( 'id' => $perfdocs_doc ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
