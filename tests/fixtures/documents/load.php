<?php
/**
 * The product fixtures (SPEC §12, §10): the 12 documents of the small one and the large one.
 *
 * Required by PHPUnit tests; in the dev site: `wp eval-file wp-content/plugins/performant-document-library/tests/fixtures/documents/load.php small` (or `large`).
 * Every version goes through Documents::add_version(), the product's own path. tests/ never ships (.distignore).
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- fixtures work on real files on purpose.

use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Upload;

/**
 * Delete every document permanently (and with it the rows and files), whatever its status.
 */
function perfdocs_fixture_clear(): void {
	$ids = get_posts(
		array(
			'post_type'      => DocumentType::POST_TYPE,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}

/**
 * The ID of a term, made when missing.
 *
 * @param string $name     Term name.
 * @param string $taxonomy Taxonomy.
 * @param int    $parent   Parent term ID.
 */
function perfdocs_fixture_term( string $name, string $taxonomy, int $parent = 0 ): int {
	$found = term_exists( $name, $taxonomy, $parent );
	if ( ! $found ) {
		$found = wp_insert_term( $name, $taxonomy, array( 'parent' => $parent ) );
	}
	return is_array( $found ) ? (int) $found['term_id'] : 0;
}

/**
 * Add one version from a file on disk, under the given name.
 *
 * @param int    $doc_id Document ID.
 * @param string $path   File to copy in.
 * @param string $name   The file name the version shows.
 * @param string $date   Y-m-d.
 */
function perfdocs_fixture_version( int $doc_id, string $path, string $name, string $date ): void {
	$file = Upload::check_local( $path );
	if ( is_wp_error( $file ) ) {
		throw new RuntimeException( 'Fixture file refused: ' . $file->get_error_code() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
	$file['file_name'] = $name;
	$file['ext']       = Upload::extension_of( $name );
	$added             = Documents::add_version( $doc_id, $file, array( 'date' => $date ), 'copy' );
	if ( is_wp_error( $added ) ) {
		throw new RuntimeException( 'Fixture version refused: ' . $added->get_error_code() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
}

/**
 * Create one document.
 *
 * @param string $title  Title.
 * @param string $status Post status.
 * @param string $access public or members.
 * @param string $date   The document's date, Y-m-d.
 */
function perfdocs_fixture_document( string $title, string $status, string $access, string $date ): int {
	$id = wp_insert_post(
		array(
			'post_type'   => DocumentType::POST_TYPE,
			'post_title'  => $title,
			'post_status' => 'trash' === $status ? 'publish' : $status,
			'meta_input'  => array( DocumentType::META_ACCESS => $access ),
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		throw new RuntimeException( 'Fixture document not created.' );
	}
	return (int) $id;
}

/**
 * The twelve documents of SPEC §12, in order: each is [ key, title, status, access, category, type, versions ],
 * a version being [ file in files/, name shown ].
 *
 * @return array<int, array<int, mixed>>
 */
function perfdocs_fixture_plan(): array {
	return array(
		array(
			'series_a_datasheet',
			'Series A pump datasheet',
			'publish',
			'public',
			'Series A',
			'Spec sheet',
			array(
				array( 'datasheet-v1.pdf', 'AB-1234-datasheet-v1.pdf' ),
				array( 'datasheet-v2.pdf', 'AB-1234-datasheet-v2.pdf' ),
				array( 'AB-1234-datasheet.pdf', 'AB-1234-datasheet.pdf' ),
			),
		),
		array( 'series_a_curves', 'Series A pump curves', 'publish', 'public', 'Series A', 'Spec sheet', array( array( 'pump-curves.xlsx', 'pump-curves.xlsx' ) ) ),
		array( 'pumps_install', 'Pump installation manual', 'publish', 'public', 'Pumps', 'Manual', array( array( 'install-manual.docx', 'install-manual.docx' ) ) ),
		array( 'pumps_service', 'Pump service manual', 'publish', 'public', 'Pumps', 'Manual', array( array( 'service-manual.pdf', 'Übersicht – Größen "v2".pdf' ) ) ),
		array( 'pumps_prices', 'Pump price list', 'publish', 'public', 'Pumps', 'Spec sheet', array( array( 'price-list.zip', 'price-list.zip' ) ) ),
		array( 'valves_manual', 'Valve manual', 'publish', 'public', 'Valves', 'Manual', array( array( 'valve-manual.pdf', 'valve-manual.pdf' ) ) ),
		array( 'valves_spec_a', 'Valve drawing', 'publish', 'public', 'Valves', 'Spec sheet', array( array( 'valve-spec-a.png', 'valve-spec-a.png' ) ) ),
		array( 'valves_spec_b', 'Valve data sheet', 'publish', 'public', 'Valves', 'Spec sheet', array( array( 'valve-spec-b.pdf', 'valve-spec-b.pdf' ) ) ),
		array( 'members_doc', 'Valve dealer sheet', 'publish', 'members', 'Valves', 'Spec sheet', array( array( 'members-valve-sheet.pdf', 'members-valve-sheet.pdf' ) ) ),
		array( 'draft_1', 'Draft one', 'draft', 'public', '', '', array( array( 'draft-1.pdf', 'draft-1.pdf' ) ) ),
		array( 'draft_2', 'Draft two', 'draft', 'public', '', '', array( array( 'draft-2.pdf', 'draft-2.pdf' ) ) ),
		array( 'trashed_1', 'Trashed one', 'trash', 'public', '', '', array( array( 'trashed.pdf', 'trashed.pdf' ) ) ),
	);
}

/**
 * The small fixture: 12 documents (SPEC §12). Running it again starts from nothing.
 *
 * @return array<string, int> Document IDs by short name.
 */
function perfdocs_fixture_small(): array {
	perfdocs_fixture_clear();
	$pumps  = perfdocs_fixture_term( 'Pumps', DocumentType::CATEGORY );
	$series = perfdocs_fixture_term( 'Series A', DocumentType::CATEGORY, $pumps );
	$valves = perfdocs_fixture_term( 'Valves', DocumentType::CATEGORY );
	$cats   = array(
		'Pumps'    => $pumps,
		'Series A' => $series,
		'Valves'   => $valves,
	);
	$types  = array(
		'Spec sheet' => perfdocs_fixture_term( 'Spec sheet', DocumentType::TYPE ),
		'Manual'     => perfdocs_fixture_term( 'Manual', DocumentType::TYPE ),
	);

	$base = new DateTimeImmutable( '2026-01-01' );
	$ids  = array();
	foreach ( perfdocs_fixture_plan() as $position => $doc ) {
		list( $key, $title, $status, $access, $cat, $type, $versions ) = $doc;
		$date = $base->modify( '+' . $position . ' days' )->format( 'Y-m-d' );
		$id   = perfdocs_fixture_document( $title, $status, $access, $date );
		foreach ( $versions as $version ) {
			perfdocs_fixture_version( $id, __DIR__ . '/files/' . $version[0], $version[1], $date );
		}
		update_post_meta( $id, DocumentType::META_DATE, $date );
		if ( '' !== $cat ) {
			wp_set_object_terms( $id, array( $cats[ $cat ] ), DocumentType::CATEGORY );
			wp_set_object_terms( $id, array( $types[ $type ] ), DocumentType::TYPE );
		}
		if ( 'trash' === $status ) {
			wp_trash_post( $id );
		}
		$ids[ $key ] = $id;
	}
	return $ids;
}

/**
 * The large fixture: published public documents, 3 versions each, split over Pumps and Valves.
 *
 * @param int $count How many documents.
 */
function perfdocs_fixture_large( int $count = 2000 ): void {
	$cats = array(
		perfdocs_fixture_term( 'Pumps', DocumentType::CATEGORY ),
		perfdocs_fixture_term( 'Valves', DocumentType::CATEGORY ),
	);
	$dir  = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-large-' . wp_generate_password( 8, false );
	mkdir( $dir );
	$path = $dir . '/large.txt';
	for ( $n = 1; $n <= $count; $n++ ) {
		$id = perfdocs_fixture_document( sprintf( 'Large document %04d', $n ), 'publish', 'public', '2026-01-01' );
		for ( $v = 1; $v <= 3; $v++ ) {
			file_put_contents( $path, $n . '-' . $v );
			perfdocs_fixture_version( $id, $path, 'large-' . $n . '.txt', '2026-01-01' );
		}
		wp_set_object_terms( $id, array( $cats[ $n % 2 ] ), DocumentType::CATEGORY );
	}
	unlink( $path );
	rmdir( $dir );
}

if ( defined( 'WP_CLI' ) && WP_CLI && isset( $args[0] ) ) {
	if ( 'small' === $args[0] ) {
		perfdocs_fixture_small();
	} elseif ( 'large' === $args[0] ) {
		perfdocs_fixture_large( isset( $args[1] ) ? (int) $args[1] : 2000 );
	}
}
