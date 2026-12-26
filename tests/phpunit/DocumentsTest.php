<?php
/**
 * Covers Documents: add a version, make current, remove a file, delete (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Each case goes through add_version( …, 'copy' ) with real files.
 */
class DocumentsTest extends WP_UnitTestCase {

	/**
	 * Temp files made by a test.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->reset();
		Versions::create_table();
		Events::clear();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->reset();
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	private function reset() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		foreach ( $this->bins() as $f ) {
			unlink( $f );
		}
	}

	private function doc(): int {
		return self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
	}

	/**
	 * A checked file: the fixture PDF with extra bytes, under a given name.
	 *
	 * @param string $name  File name.
	 * @param string $extra Bytes to add, so the hash differs.
	 */
	private function file( string $name, string $extra = '' ) {
		$dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$path = $dir . '/' . $name;
		file_put_contents( $path, file_get_contents( __DIR__ . '/fixtures/AB-1234-datasheet.pdf' ) . $extra );
		$this->temp[] = $path;
		$file         = Upload::check_local( $path );
		$this->assertIsArray( $file );
		return $file;
	}

	private function add( int $doc, string $extra = '', array $meta = array(), string $name = 'AB-1234-datasheet.pdf' ) {
		return Documents::add_version( $doc, $this->file( $name, $extra ), $meta, 'copy' );
	}

	private function row( int $id ): array {
		return (array) Versions::get( $id );
	}

	private function store_files(): array {
		return $this->bins();
	}

	private function bins(): array {
		$found = glob( Store::dir() . '/*.bin' );
		return false === $found ? array() : $found;
	}

	public function test_first_and_second_version() {
		$doc = $this->doc();
		$v1  = $this->add( $doc, '', array( 'label' => 'Rev A' ) );
		$row = $this->row( $v1 );
		$this->assertSame( 1, (int) $row['number'] );
		$this->assertSame( 'current', $row['state'] );
		$this->assertSame( 'Rev A', $row['label'] );
		$this->assertSame( 'AB-1234-datasheet.pdf', $row['file_name'] );
		$this->assertSame( 'pdf', $row['ext'] );
		$this->assertSame( 64, strlen( $row['sha256'] ) );
		$this->assertCount( 1, $this->store_files() );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}\.bin$/', $row['stored_name'] );
		$this->assertSame( 'AB-1234-datasheet.pdf Rev A', get_post( $doc )->post_excerpt );

		$meta = array(
			'label' => 'Rev C',
			'date'  => '2026-03-04',
		);
		$v2   = $this->add( $doc, ' c', $meta, 'AB-1234-datasheet-c.pdf' );
		$this->assertSame( 2, (int) $this->row( $v2 )['number'] );
		$this->assertSame( 'current', $this->row( $v2 )['state'] );
		$this->assertSame( 'superseded', $this->row( $v1 )['state'] );
		$this->assertCount( 2, $this->store_files() );
		$this->assertSame( 'AB-1234-datasheet-c.pdf Rev C', get_post( $doc )->post_excerpt );
		$this->assertSame( '2026-03-04', get_post_meta( $doc, DocumentType::META_DATE, true ) );

		$this->assertTrue( Documents::make_current( $doc, $v1 ) );
		$this->assertSame( 'current', $this->row( $v1 )['state'] );
		$this->assertSame( 'superseded', $this->row( $v2 )['state'] );
		$this->assertSame( 1, (int) $this->row( $v1 )['number'] );

		$this->assertTrue( Documents::remove_file( $doc, $v2 ) );
		$gone = $this->row( $v2 );
		$this->assertSame( 'removed', $gone['state'] );
		$this->assertSame( '', $gone['stored_name'] );
		$this->assertCount( 1, $this->store_files() );
	}

	public function test_refusals_change_nothing() {
		$doc   = $this->doc();
		$other = $this->doc();
		$v1    = $this->add( $doc );
		$o1    = $this->add( $other );
		$this->add( $doc, ' b' );
		$cur = (int) Versions::current( $doc )->id;
		foreach ( array( $cur, $o1, 999999 ) as $id ) {
			$this->assertSame( 'cannot_change', Documents::remove_file( $doc, $id )->get_error_code() );
			$this->assertSame( 'cannot_change', Documents::make_current( $doc, $id )->get_error_code() );
		}
		$this->assertSame( 'current', $this->row( $cur )['state'] );
		$this->assertSame( 'current', $this->row( $o1 )['state'] );
		$this->assertCount( 3, $this->store_files() );

		unlink( Store::path( $this->row( $v1 )['stored_name'] ) );
		$this->assertSame( 'file_missing', Documents::make_current( $doc, $v1 )->get_error_code() );
	}

	public function test_remove_file_keeps_downloads() {
		$doc = $this->doc();
		$v1  = $this->add( $doc );
		$this->add( $doc, ' b' );
		Versions::count_download( $v1 );
		Documents::remove_file( $doc, $v1 );
		$this->assertSame( 1, (int) $this->row( $v1 )['downloads'] );
	}

	public function test_caps() {
		$doc = $this->doc();
		for ( $i = 1; $i <= 20; $i++ ) {
			$this->assertIsInt( $this->add( $doc, (string) $i ) );
		}
		$err = $this->add( $doc, 'x' );
		$this->assertSame( 'too_many_kept', $err->get_error_code() );
		$this->assertStringContainsString( '20 files', $err->get_error_message() );
		$first = (int) Versions::for_document( $doc )[19]->id;
		Documents::remove_file( $doc, $first );
		$new = $this->add( $doc, 'x' );
		$this->assertSame( 21, (int) $this->row( $new )['number'] );

		add_filter( 'perfdocs_max_versions', fn() => 500 );
		$this->assertSame( 100, Documents::max_versions() );
	}

	public function test_identical_file() {
		$doc = $this->doc();
		$v1  = $this->add( $doc );
		$this->assertSame( 'identical', $this->add( $doc )->get_error_code() );
		unlink( Store::path( $this->row( $v1 )['stored_name'] ) );
		$v2 = $this->add( $doc );
		$this->assertSame( 2, (int) $this->row( $v2 )['number'] );
	}

	public function test_empty_label_is_the_number_and_hook_fires_once() {
		$doc   = $this->doc();
		$calls = array();
		add_action(
			'perfdocs_version_added',
			function ( $d, $v ) use ( &$calls ) {
				$calls[] = array( $d, $v );
			},
			10,
			2
		);
		$this->add( $doc );
		$this->add( $doc, ' b' );
		$v3 = $this->add( $doc, ' c' );
		$this->assertSame( '3', $this->row( $v3 )['label'] );
		$this->assertCount( 3, $calls );
		$this->assertSame( array( $doc, $v3 ), $calls[2] );
	}

	public function test_delete_removes_files_and_rows_but_trash_does_not() {
		$doc = $this->doc();
		$this->add( $doc );
		$this->add( $doc, ' b' );
		$this->add( $doc, ' c' );
		wp_trash_post( $doc );
		$this->assertCount( 3, $this->store_files() );
		$this->assertCount( 3, Versions::for_document( $doc ) );
		wp_delete_post( $doc, true );
		$this->assertCount( 0, $this->store_files() );
		$this->assertCount( 0, Versions::for_document( $doc ) );
	}

	public function test_delete_with_failed_read_keeps_everything() {
		$doc = $this->doc();
		$this->add( $doc );
		$this->add( $doc, ' b' );
		$this->add( $doc, ' c' );
		add_filter(
			'query',
			function ( $sql ) {
				return str_starts_with( $sql, 'SELECT * FROM ' . Versions::table() ) ? 'SELECT * FROM perfdocs_no_such_table' : $sql;
			}
		);
		wp_delete_post( $doc, true );
		remove_all_filters( 'query' );
		$this->assertNull( get_post( $doc ) );
		$this->assertCount( 3, $this->store_files() );
		$this->assertCount( 3, Versions::for_document( $doc ) );
		$events = array_filter( Events::recent(), fn( $e ) => 'delete_read_failed' === ( $e['code'] ?? '' ) );
		$this->assertCount( 1, $events );
	}

	public function test_insert_failure_stores_nothing_and_leaks_nothing() {
		$doc = $this->doc();
		add_filter(
			'query',
			function ( $sql ) {
				return str_contains( $sql, 'INSERT INTO `' . Versions::table() ) ? 'INSERT INTO perfdocs_no_such_table VALUES (1)' : $sql;
			}
		);
		$err = $this->add( $doc );
		remove_all_filters( 'query' );
		$this->assertSame( 'The version could not be saved (insert_failed).', $err->get_error_message() );
		$this->assertCount( 0, $this->store_files() );
		$this->assertDoesNotMatchRegularExpression( '/[0-9a-f]{32}/', $err->get_error_message() );
		$codes = array_column( Events::recent(), 'code' );
		$this->assertContains( 'insert_failed', $codes );
	}

	public function test_query_budget_and_no_http() {
		global $wpdb;
		$doc = $this->doc();
		$this->add( $doc );
		$file = $this->file( 'AB-1234-datasheet.pdf', ' b' );
		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'HTTP request made' );
			}
		);
		// SPEC §10's budget is for the editor save, where WordPress has already loaded the meta before add_version runs.
		get_post_meta( $doc );
		$before = $wpdb->num_queries;
		$id     = Documents::add_version( $doc, $file, array( 'label' => 'B' ), 'copy' );
		$this->assertIsInt( $id );
		$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $before );
	}
}
