<?php
/**
 * Covers the product fixtures (SPEC §12): the small one's 12 documents and the large one's shape.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';
require_once dirname( __DIR__ ) . '/fixtures/documents-v02/load.php';

/**
 * The fixture goes through the product's own add_version().
 */
class FixtureTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
	}

	public function tear_down() {
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	private function count_posts( string $status ): int {
		return count(
			get_posts(
				array(
					'post_type'      => DocumentType::POST_TYPE,
					'post_status'    => $status,
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			)
		);
	}

	/**
	 * Published, public document IDs in a term.
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private function public_in( string $name, string $taxonomy ): array {
		$term = get_term_by( 'name', $name, $taxonomy );
		$this->assertNotFalse( $term );
		$ids = get_objects_in_term( $term->term_id, $taxonomy );
		return array_values(
			array_filter(
				$ids,
				static fn( $id ): bool => 'publish' === get_post_status( (int) $id ) && 'public' === DocumentType::access( (int) $id )
			)
		);
	}

	public function test_small_fixture_counts() {
		$ids = perfdocs_fixture_small();
		$this->assertCount( 12, $ids );
		$this->assertSame( 12, $this->count_posts( 'any' ) + $this->count_posts( 'trash' ) );
		$this->assertSame( 9, $this->count_posts( 'publish' ) );
		$this->assertSame( 2, $this->count_posts( 'draft' ) );
		$this->assertSame( 1, $this->count_posts( 'trash' ) );

		$public = 0;
		foreach ( get_posts(
			array(
				'post_type'      => DocumentType::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		) as $id ) {
			$public += 'public' === DocumentType::access( (int) $id ) ? 1 : 0;
		}
		$this->assertSame( 8, $public );
		$this->assertSame( 'members', DocumentType::access( $ids['members_doc'] ) );
	}

	public function test_small_fixture_categories_and_types() {
		$ids = perfdocs_fixture_small();
		$this->assertCount( 3, $this->public_in( 'Pumps', DocumentType::CATEGORY ) );
		$this->assertCount( 2, $this->public_in( 'Series A', DocumentType::CATEGORY ) );
		$this->assertCount( 3, $this->public_in( 'Valves', DocumentType::CATEGORY ) );
		$this->assertCount( 5, $this->public_in( 'Spec sheet', DocumentType::TYPE ) );
		$manuals = $this->public_in( 'Manual', DocumentType::TYPE );
		$this->assertCount( 3, $manuals );
		$this->assertCount( 2, array_intersect( $manuals, $this->public_in( 'Pumps', DocumentType::CATEGORY ) ) );
		$this->assertCount( 1, array_intersect( $manuals, $this->public_in( 'Valves', DocumentType::CATEGORY ) ) );
		$this->assertContains( $ids['members_doc'], array_map( 'intval', get_objects_in_term( get_term_by( 'name', 'Valves', DocumentType::CATEGORY )->term_id, DocumentType::CATEGORY ) ) );
		$this->assertSame( get_term_by( 'name', 'Pumps', DocumentType::CATEGORY )->term_id, get_term_by( 'name', 'Series A', DocumentType::CATEGORY )->parent );
	}

	public function test_small_fixture_versions_and_hashes() {
		$ids  = perfdocs_fixture_small();
		$rows = Versions::for_document( $ids['series_a_datasheet'] );
		$this->assertIsArray( $rows );
		$this->assertCount( 3, $rows );
		$first = (array) $rows[0];
		$this->assertSame( 3, (int) $first['number'] );
		$this->assertSame( 'current', $first['state'] );
		$this->assertSame( 'AB-1234-datasheet.pdf', $first['file_name'] );

		$names = array();
		foreach ( $ids as $id ) {
			$doc_rows = Versions::for_document( $id );
			$this->assertIsArray( $doc_rows );
			foreach ( $doc_rows as $row ) {
				$row     = (array) $row;
				$names[] = $row['file_name'];
				$this->assertSame( $row['sha256'], hash_file( 'sha256', Store::dir() . '/' . $row['stored_name'] ) );
			}
		}
		$this->assertContains( 'Übersicht – Größen "v2".pdf', $names );
		foreach ( array( 'pdf', 'docx', 'xlsx', 'zip', 'png' ) as $ext ) {
			$this->assertNotEmpty( preg_grep( '/\.' . $ext . '$/', $names ), $ext );
		}
		foreach ( array( 'draft_1', 'draft_2', 'trashed_1' ) as $key ) {
			$this->assertCount( 1, Versions::for_document( $ids[ $key ] ) );
		}
	}

	public function test_dates_are_fixed() {
		$ids = perfdocs_fixture_small();
		$this->assertSame( '2026-01-01', get_post_meta( $ids['series_a_datasheet'], DocumentType::META_DATE, true ) );
		$this->assertSame( '2026-01-09', get_post_meta( $ids['members_doc'], DocumentType::META_DATE, true ) );
	}

	public function test_fixture_files_match_sha256sums() {
		$dir  = dirname( __DIR__ ) . '/fixtures/documents/files';
		$sums = array();
		foreach ( file( $dir . '/SHA256SUMS', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			list( $hash, $name ) = preg_split( '/\s+/', $line, 2 );
			$sums[ $name ]       = $hash;
		}
		$files = array_diff( scandir( $dir ), array( '.', '..', 'SHA256SUMS' ) );
		$this->assertEqualsCanonicalizing( array_keys( $sums ), $files );
		foreach ( $files as $file ) {
			$this->assertSame( $sums[ $file ], hash_file( 'sha256', $dir . '/' . $file ), $file );
		}
	}

	public function test_running_small_twice_keeps_twelve() {
		perfdocs_fixture_small();
		perfdocs_fixture_small();
		$this->assertSame( 12, $this->count_posts( 'any' ) + $this->count_posts( 'trash' ) );
	}

	public function test_v02_fixture_adds_exactly_what_the_spec_lists() {
		perfdocs_fixture_small();
		$ids = perfdocs_fixture_v02();
		$this->assertSame( 15, $this->count_posts( 'any' ) + $this->count_posts( 'trash' ) );

		$this->assertSame( 'roles', DocumentType::access( $ids['roles_doc'] ) );
		$this->assertSame( array( 'editor' ), \Performant\DocumentLibrary\Access::roles( $ids['roles_doc'] ) );
		$this->assertSame( 'publish', get_post_status( $ids['roles_doc'] ) );
		$this->assertContains( $ids['roles_doc'], array_map( 'intval', get_objects_in_term( get_term_by( 'name', 'Valves', DocumentType::CATEGORY )->term_id, DocumentType::CATEGORY ) ) );

		$today = wp_date( 'Y-m-d' );
		$this->assertSame( wp_date( 'Y-m-d', strtotime( $today . ' -1 day' ) ), get_post_meta( $ids['ended_yesterday'], DocumentType::META_EXPIRES, true ) );
		$this->assertSame( 'public', DocumentType::access( $ids['ended_yesterday'] ) );
		$this->assertSame( wp_date( 'Y-m-d', strtotime( $today . ' +1 day' ) ), get_post_meta( $ids['ends_tomorrow'], DocumentType::META_EXPIRES, true ) );
		$this->assertSame(
			array(
				array(
					'name'  => 'Part number',
					'value' => 'AB-1234',
				),
				array(
					'name'  => 'Pressure',
					'value' => '10 bar',
				),
			),
			\Performant\DocumentLibrary\ExtraDetails::read( $ids['ends_tomorrow'] )
		);

		$this->assertSame( 'application/pdf', get_post_mime_type( $ids['attachment_pdf'] ) );
		$this->assertStringEndsWith( '.docx', (string) get_post_meta( $ids['attachment_docx'], '_wp_attached_file', true ) );
		$this->assertStringEndsWith( '.svg', (string) get_post_meta( $ids['attachment_svg'], '_wp_attached_file', true ) );
		$this->assertStringStartsWith( '..', (string) get_post_meta( $ids['attachment_outside'], '_wp_attached_file', true ) );

		foreach ( array( 'subscriber', 'editor', 'administrator' ) as $role ) {
			$user = get_user_by( 'id', $ids[ 'user_' . $role ] );
			$this->assertNotFalse( $user, $role );
			$this->assertSame( array( $role ), $user->roles );
			$this->assertSame( perfdocs_fixture_v02_users()[ $role ][0], $user->user_login );
		}

		perfdocs_fixture_v02_clear();
		$this->assertFalse( get_user_by( 'login', 'perfdocs-v02-editor' ) );
		$this->assertNull( get_post( $ids['attachment_pdf'] ) );
	}

	public function test_large_fixture_shape() {
		perfdocs_fixture_large( 30 );
		$ids = get_posts(
			array(
				'post_type'      => DocumentType::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$this->assertCount( 30, $ids );
		foreach ( $ids as $id ) {
			$rows = Versions::for_document( (int) $id );
			$this->assertIsArray( $rows );
			$this->assertCount( 3, $rows );
			$this->assertSame( 'current', ( (array) $rows[0] )['state'] );
			$this->assertSame( 3, (int) ( (array) $rows[0] )['number'] );
		}
	}
}
