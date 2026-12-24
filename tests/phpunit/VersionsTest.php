<?php
/**
 * Covers Versions: the versions table (SPEC §9 Data).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

if ( ! defined( 'PERFDOCS_LAB_MANUAL' ) ) {
	define( 'PERFDOCS_LAB_MANUAL', true );
}
require_once dirname( __DIR__ ) . '/e2e/fixtures/document-library-lab.php';

/**
 * Schema, ordering, numbering, counting and reads that never hide an error.
 */
class VersionsTest extends WP_UnitTestCase {

	/**
	 * The 'query' callbacks this test added, so tear_down() removes only those.
	 *
	 * @var callable[]
	 */
	private array $query_filters = array();

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		// The suite makes tables temporary, which SHOW TABLES cannot see.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		$this->assertTrue( Versions::create_table() );
	}

	public function tear_down() {
		foreach ( $this->query_filters as $callback ) {
			remove_filter( 'query', $callback );
		}
		$this->query_filters = array();
		$this->drop();
		// Put back what set_up() removed, so the suite's later tests see it as it was.
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	/**
	 * Add a 'query' filter and remember it for tear_down().
	 *
	 * @param callable $callback The filter callback.
	 */
	private function add_query_filter( callable $callback ): void {
		$this->query_filters[] = $callback;
		add_filter( 'query', $callback );
	}

	private function drop() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
	}

	private function add( int $doc, int $number, string $state = 'current', array $extra = array() ) {
		return Versions::insert(
			array_merge(
				array(
					'doc_id'      => $doc,
					'number'      => $number,
					'state'       => $state,
					'stored_name' => 'name-' . $doc . '-' . $number,
				),
				$extra
			)
		);
	}

	public function test_table_has_columns_and_indexes_and_create_is_idempotent() {
		global $wpdb;
		$this->assertTrue( Versions::create_table() );
		$table   = Versions::table();
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB
		$this->assertSame(
			array( 'id', 'doc_id', 'number', 'state', 'label', 'version_date', 'note', 'file_name', 'stored_name', 'ext', 'mime', 'size', 'sha256', 'downloads', 'created' ),
			$columns
		);
		$keys = array_unique( $wpdb->get_col( "SHOW INDEX FROM {$table}", 2 ) ); // phpcs:ignore WordPress.DB
		$this->assertEqualsCanonicalizing( array( 'PRIMARY', 'doc_number', 'doc_state', 'stored_name' ), $keys );
		$unique = $wpdb->get_col( "SHOW INDEX FROM {$table} WHERE Key_name = 'doc_number'", 1 ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( '0', '0' ), $unique );
		$this->assertTrue( Versions::exists() );
	}

	public function test_for_document_is_newest_first_and_duplicate_number_fails() {
		foreach ( array( 1, 2, 3 ) as $n ) {
			$this->assertIsInt( $this->add( 5, $n ) );
		}
		$numbers = array_map( 'intval', wp_list_pluck( Versions::for_document( 5 ), 'number' ) );
		$this->assertSame( array( 3, 2, 1 ), $numbers );
		$dup = $this->add( 5, 2 );
		$this->assertWPError( $dup );
		$this->assertSame( 'insert_failed', $dup->get_error_code() );
	}

	public function test_numbers_and_counts() {
		$this->assertSame( 1, Versions::next_number( 9 ) );
		$this->add( 9, 1, 'superseded' );
		$this->add( 9, 2, 'current' );
		$this->add( 9, 3, 'removed' );
		$this->assertSame( 4, Versions::next_number( 9 ) );
		$this->assertSame( 2, Versions::kept_count( 9 ) );
		$this->assertSame( 2, (int) Versions::current( 9 )->number );
	}

	public function test_current_for_is_keyed_by_document() {
		$this->add( 1, 1 );
		$this->add( 2, 1 );
		$this->add( 2, 2, 'superseded' );
		$found = Versions::current_for( array( 1, 2, 3 ) );
		$this->assertSame( array( 1, 2 ), array_keys( $found ) );
		$this->assertSame( array(), Versions::current_for( array() ) );
	}

	public function test_count_download_is_one_query_on_one_row() {
		global $wpdb;
		$a      = $this->add( 4, 1 );
		$b      = $this->add( 4, 2, 'removed' );
		$before = $wpdb->num_queries;
		$this->assertTrue( Versions::count_download( $a ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( '1', (string) Versions::get( $a )->downloads );
		$this->assertSame( '0', (string) Versions::get( $b )->downloads );
		Versions::count_download( $b );
		$this->assertSame( 2, Versions::document_total( 4 ) );
		$this->assertSame( 2, Versions::total_downloads() );
	}

	public function test_state_meta_and_delete() {
		$id = $this->add( 6, 1 );
		$this->assertTrue( Versions::set_state( $id, 'removed', true ) );
		$row = Versions::get( $id );
		$this->assertSame( 'removed', $row->state );
		$this->assertSame( '', $row->stored_name );
		$this->assertWPError( Versions::set_state( $id, 'bogus' ) );
		$this->assertTrue( Versions::update_meta( $id, str_repeat( 'é', 60 ), '2026-01-02', str_repeat( 'n', 300 ) ) );
		$row = Versions::get( $id );
		$this->assertSame( str_repeat( 'é', 40 ), $row->label );
		$this->assertSame( 200, strlen( $row->note ) );
		$this->assertTrue( Versions::delete_for_document( 6 ) );
		$this->assertNull( Versions::get( $id ) );
	}

	public function test_insert_cuts_long_label() {
		$id = $this->add( 7, 1, 'current', array( 'label' => str_repeat( 'x', 60 ) ) );
		$this->assertSame( str_repeat( 'x', 40 ), Versions::get( $id )->label );
	}

	private function assert_all_reads_fail() {
		foreach ( array(
			Versions::for_document( 1 ),
			Versions::get( 1 ),
			Versions::current( 1 ),
			Versions::current_for( array( 1 ) ),
			Versions::next_number( 1 ),
			Versions::kept_count( 1 ),
			Versions::document_total( 1 ),
			Versions::totals_for( array( 1 ) ),
			Versions::total_downloads(),
		) as $result ) {
			$this->assertWPError( $result );
			$this->assertSame( 'read_failed', $result->get_error_code() );
			$this->assertSame( 'read_failed', $result->get_error_message() );
		}
	}

	public function test_reads_fail_loudly_when_the_table_is_gone() {
		$this->drop();
		$this->assert_all_reads_fail();
	}

	public function test_reads_fail_loudly_when_the_select_breaks() {
		$this->add_query_filter(
			static function ( $sql ) {
				return 0 === strpos( ltrim( $sql ), 'SELECT' ) ? 'SELECT broken FROM nowhere_perfdocs' : $sql;
			}
		);
		$this->assert_all_reads_fail();
	}

	private function post( string $status ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'perfdocs_doc',
				'post_status' => $status,
			)
		);
	}

	private function downloads( int $doc, int $n ): void {
		$id = $this->add( $doc, 1 );
		$GLOBALS['wpdb']->update( Versions::table(), array( 'downloads' => $n ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}

	public function test_most_downloaded_ranks_published_only() {
		$docs = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$docs[ $i ] = $this->post( 'publish' );
			$this->downloads( $docs[ $i ], 10 + $i );
		}
		$tie = $this->post( 'publish' );
		$this->downloads( $tie, 21 ); // Ties with $docs[11]'s 21; the lower id wins.
		$draft = $this->post( 'draft' );
		$this->downloads( $draft, 500 );
		$trash = $this->post( 'trash' );
		$this->downloads( $trash, 500 );
		$zero = $this->post( 'publish' );
		$this->downloads( $zero, 0 );
		// Ask for more than the 10 the screen shows: a zero-download row sorts last, so it must fall inside the window to prove it is excluded.
		$rows = Versions::most_downloaded( 50 );
		$this->assertCount( 13, $rows );
		$this->assertCount( 10, Versions::most_downloaded() );
		$this->assertSame( $docs[11], $rows[0]['doc_id'] );
		$this->assertSame( $tie, $rows[1]['doc_id'] );
		$this->assertSame( 21, $rows[1]['total'] );
		$this->assertNotContains( $draft, array_column( $rows, 'doc_id' ) );
		$this->assertNotContains( $trash, array_column( $rows, 'doc_id' ) );
		$this->assertNotContains( $zero, array_column( $rows, 'doc_id' ) );
	}

	public function test_most_downloaded_reports_a_broken_read() {
		$this->add_query_filter(
			static function ( $sql ) {
				return str_contains( $sql, 'HAVING' ) ? 'SELECT * FROM perfdocs_no_such_table' : $sql;
			}
		);
		$this->assertWPError( Versions::most_downloaded() );
	}

	public function test_documents_for_maps_versions_to_documents() {
		$a   = $this->add( 7, 1 );
		$b   = $this->add( 9, 1 );
		$map = Versions::documents_for( array( $a, $b, $a ) );
		$this->assertSame( 7, $map[ $a ] );
		$this->assertSame( 9, $map[ $b ] );
		$this->assertCount( 2, $map );
		$this->assertSame( array(), Versions::documents_for( array() ) );
	}

	public function test_totals_for_sums_every_state_and_gives_zero_for_no_row() {
		$a = $this->add( 11, 1, 'removed' );
		$b = $this->add( 11, 2, 'current' );
		$this->add( 12, 1, 'current' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Versions::table() . ' SET downloads = 4 WHERE id = %d', $a ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Versions::table() . ' SET downloads = 3 WHERE id = %d', $b ) ); // phpcs:ignore WordPress.DB
		$this->assertSame(
			array(
				11 => 7,
				12 => 0,
				13 => 0,
			),
			Versions::totals_for( array( 11, 12, 13 ) )
		);
		$this->assertSame( array(), Versions::totals_for( array() ) );
	}

	public function test_kept_after_skips_removed_pages_by_id_and_fails_on_a_database_error() {
		$a = $this->add( 21, 1, 'superseded' );
		$this->add( 21, 2, 'removed' );
		$c   = $this->add( 21, 3, 'current' );
		$d   = $this->add( 22, 1, 'current' );
		$all = Versions::kept_after( 0 );
		$this->assertSame( array( $a, $c, $d ), array_map( 'intval', wp_list_pluck( $all, 'id' ) ) );
		$page = Versions::kept_after( $a, 1 );
		$this->assertSame( array( $c ), array_map( 'intval', wp_list_pluck( $page, 'id' ) ) );
		$this->assertSame( array(), Versions::kept_after( $d ) );
		perfdocs_lab_hooks( true );
		update_option( 'perfdocs_lab', array( 'fail_query' => 'SELECT' ), false );
		$error = Versions::kept_after( 0 );
		delete_option( 'perfdocs_lab' );
		perfdocs_lab_hooks( false );
		$this->assertWPError( $error );
	}
}
