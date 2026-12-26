<?php
/**
 * Test-only (tests/e2e/large-file.spec.ts, SPEC §10, §15.2 and §15.3): make or delete the large documents of the
 * large-file test. Run with `wp eval-file <this file> make`, `... zip <bytes each>` or `... clear`.
 *
 * - make: the 128 MB document; prints { "id": <ID> }.
 * - zip:  four documents of <bytes each> (100 MB each in the nightly, 400 MB in all); prints
 *         { "ids": [ … ], "crcs": [ … ] }, each file's CRC-32 as an unsigned integer, in the same order.
 * - clear: deletes all of them (and their files) permanently.
 *
 * Each file is written in 64 KB chunks of a fixed pattern, so it is deterministic and never all in memory; the
 * zip's four start with different first lines, so a swapped entry shows. Each is added through the fixture
 * helper, which goes through Documents::add_version(), the product's path.
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- the fixture writes real files on purpose.

require_once __DIR__ . '/../../fixtures/documents/load.php';

use Performant\DocumentLibrary\DocumentType;

const PERFDOCS_LARGE_TITLE     = 'Large file test';
const PERFDOCS_LARGE_ZIP_TITLE = 'Large zip test';
const PERFDOCS_LARGE_SIZE      = 134217728; // 128 MiB.

/**
 * Write a patterned file of $size bytes starting with $head, 64 KB at a time.
 *
 * @param string $path Where.
 * @param int    $size Its size in bytes.
 * @param string $head Its first bytes (shorter than 64 KB).
 */
function perfdocs_large_write( string $path, int $size, string $head ): void {
	$pattern = str_repeat( '0123456789abcdef', 4096 ); // 64 KB.
	$handle  = fopen( $path, 'wb' );
	$written = 0;
	while ( $written < $size ) {
		$chunk    = 0 === $written ? $head . substr( $pattern, strlen( $head ) ) : $pattern;
		$chunk    = substr( $chunk, 0, $size - $written );
		$written += strlen( $chunk );
		fwrite( $handle, $chunk );
	}
	fclose( $handle );
}

/**
 * A published public document whose one version is a patterned file of $size bytes.
 *
 * @param string $title Its title.
 * @param string $name  Its file name.
 * @param int    $size  Its size in bytes.
 * @param string $head  The file's first bytes.
 * @return array{id: int, crc: int}
 */
function perfdocs_large_document( string $title, string $name, int $size, string $head ): array {
	$dir  = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-large-file-' . wp_generate_password( 8, false );
	$path = $dir . '/' . $name;
	mkdir( $dir );
	perfdocs_large_write( $path, $size, $head );
	$crc = (int) hexdec( (string) hash_file( 'crc32b', $path ) );
	$id  = perfdocs_fixture_document( $title, 'publish', 'public', '2026-01-01' );
	perfdocs_fixture_version( $id, $path, $name, '2026-01-01' );
	unlink( $path );
	rmdir( $dir );
	return array(
		'id'  => $id,
		'crc' => $crc,
	);
}

$perfdocs_action = $args[0] ?? '';

if ( 'clear' === $perfdocs_action ) {
	foreach ( array( PERFDOCS_LARGE_TITLE, PERFDOCS_LARGE_ZIP_TITLE ) as $perfdocs_title ) {
		foreach ( get_posts( array( 'post_type' => DocumentType::POST_TYPE, 'title' => $perfdocs_title, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $perfdocs_id ) {
			wp_delete_post( (int) $perfdocs_id, true );
		}
	}
	return;
}

if ( 'make' === $perfdocs_action ) {
	$perfdocs_doc = perfdocs_large_document( PERFDOCS_LARGE_TITLE, 'large-file.pdf', PERFDOCS_LARGE_SIZE, "%PDF-1.4\n" );
	echo wp_json_encode( array( 'id' => $perfdocs_doc['id'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

if ( 'zip' === $perfdocs_action ) {
	$perfdocs_each = max( 65536, (int) ( $args[1] ?? 104857600 ) );
	$perfdocs_out  = array(
		'ids'  => array(),
		'crcs' => array(),
	);
	for ( $perfdocs_n = 1; $perfdocs_n <= 4; $perfdocs_n++ ) {
		$perfdocs_doc            = perfdocs_large_document( PERFDOCS_LARGE_ZIP_TITLE, 'large-zip-' . $perfdocs_n . '.pdf', $perfdocs_each, "%PDF-1.4\n% part {$perfdocs_n}\n" );
		$perfdocs_out['ids'][]   = $perfdocs_doc['id'];
		$perfdocs_out['crcs'][]  = $perfdocs_doc['crc'];
	}
	echo wp_json_encode( $perfdocs_out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
