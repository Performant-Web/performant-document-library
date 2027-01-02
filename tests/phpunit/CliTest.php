<?php
/**
 * Covers WP-CLI's list, add and add-version (SPEC F6) through their run_*() methods.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB -- the tests work on real files and tables on purpose.

use Performant\DocumentLibrary\Cli;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';
if ( ! defined( 'PERFDOCS_LAB_MANUAL' ) ) {
	define( 'PERFDOCS_LAB_MANUAL', true );
}
require_once dirname( __DIR__ ) . '/e2e/fixtures/document-library-lab.php';

/**
 * WP-CLI isn't loaded under PHPUnit; the adapter only prints what these return.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * A temp folder for named files.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * The commands.
	 *
	 * @var Cli
	 */
	private Cli $cli;

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		Versions::create_table();
		perfdocs_fixture_clear();
		$this->cli = new Cli();
		$this->dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-cli-' . wp_generate_password( 6, false );
		mkdir( $this->dir );
		$files = dirname( __DIR__ ) . '/fixtures/documents/files/';
		copy( $files . 'AB-1234-datasheet.pdf', $this->dir . '/a.pdf' );
		copy( $files . 'draft-1.pdf', $this->dir . '/b.pdf' );
		copy( $files . 'datasheet-v1.pdf', $this->dir . '/c.pdf' );
		file_put_contents( $this->dir . '/evil.php', '<?php echo 1;' );
	}

	public function tear_down() {
		perfdocs_fixture_clear();
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $this->dir );
		remove_all_filters( 'perfdocs_max_documents' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		parent::tear_down();
	}

	private function count_docs(): int {
		return DocumentType::count_documents();
	}

	public function test_list_returns_every_untrashed_document_in_id_order() {
		$ids    = perfdocs_fixture_small();
		$result = $this->cli->run_list( array(), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertCount( 11, $result['items'] );
		$listed = array_column( $result['items'], 'id' );
		$sorted = $listed;
		sort( $sorted );
		$this->assertSame( $sorted, $listed );
		$this->assertNotContains( $ids['trashed_1'], $listed );
		$this->assertSame( Cli::COLUMNS, array_keys( $result['items'][0] ) );

		$sheet = $result['items'][ array_search( $ids['series_a_datasheet'], $listed, true ) ];
		$this->assertSame( 3, $sheet['version'] );
		$this->assertSame( 'AB-1234-datasheet.pdf', $sheet['file'] );
		$totals = Versions::totals_for( array( $ids['series_a_datasheet'] ) );
		$this->assertSame( $totals[ $ids['series_a_datasheet'] ], $sheet['downloads'] );
		$this->assertSame( filesize( dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf' ), $sheet['size'] );
	}

	public function test_list_filters_and_refuses_unknown_values() {
		perfdocs_fixture_small();
		$this->assertCount( 2, $this->cli->run_list( array(), array( 'status' => 'draft' ) )['items'] );
		$this->assertCount( 1, $this->cli->run_list( array(), array( 'access' => 'members' ) )['items'] );
		$this->assertSame( 2, $this->cli->run_list( array(), array( 'format' => 'xml' ) )['code'] );
		$this->assertSame( 2, $this->cli->run_list( array(), array( 'status' => 'trash' ) )['code'] );
		$this->assertSame( 2, $this->cli->run_list( array(), array( 'access' => 'nobody' ) )['code'] );
	}

	public function test_expiry_sets_clears_and_refuses() {
		$id = self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
		$this->assertSame( 0, $this->cli->run_expiry( array( (string) $id ), array( 'date' => '2027-01-31' ) )['code'] );
		$this->assertSame( '2027-01-31', get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
		$this->assertSame( 2, $this->cli->run_expiry( array( (string) $id ), array( 'date' => '2027-13-01' ) )['code'] );
		$this->assertSame( 2, $this->cli->run_expiry( array( (string) $id ), array() )['code'] );
		$both = $this->cli->run_expiry(
			array( (string) $id ),
			array(
				'date'  => '2027-02-01',
				'clear' => true,
			)
		);
		$this->assertSame( 2, $both['code'] );
		$this->assertSame( 2, $this->cli->run_expiry( array( '999999' ), array( 'date' => '2027-01-31' ) )['code'] );
		$this->assertSame( '2027-01-31', get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
		$this->assertSame( 0, $this->cli->run_expiry( array( (string) $id ), array( 'clear' => true ) )['code'] );
		$this->assertSame( '', (string) get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
	}

	public function test_add_with_expires_stores_it_and_list_shows_it() {
		$this->assertSame( 2, $this->cli->run_add( array( $this->dir . '/a.pdf' ), array( 'expires' => '2027-02-30' ) )['code'] );
		$this->assertSame( 0, $this->count_docs() );
		$this->assertSame( 0, $this->cli->run_add( array( $this->dir . '/a.pdf' ), array( 'expires' => '2027-01-31' ) )['code'] );
		$items = $this->cli->run_list( array(), array() )['items'];
		$this->assertSame( '2027-01-31', $items[0]['expires'] );
		$this->assertSame( 'expires', array_key_last( $items[0] ) );
	}

	public function test_list_with_no_documents_is_empty_and_succeeds() {
		$result = $this->cli->run_list( array(), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array(), $result['items'] );
	}

	public function test_list_says_when_the_table_cannot_be_read() {
		perfdocs_fixture_small();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		$result = $this->cli->run_list( array(), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( array(), $result['items'] );
		$this->assertSame( array( "The plugin's table can't be read." ), $result['lines'] );
	}

	public function test_add_with_a_title_and_two_files_adds_nothing() {
		$result = $this->cli->run_add( array( $this->dir . '/a.pdf', $this->dir . '/b.pdf' ), array( 'title' => 'X' ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( 0, $this->count_docs() );
	}

	public function test_add_with_a_missing_path_or_unknown_category_adds_nothing() {
		$this->assertSame( 2, $this->cli->run_add( array( $this->dir . '/a.pdf', $this->dir . '/missing.pdf' ), array() )['code'] );
		$result = $this->cli->run_add( array( $this->dir . '/a.pdf' ), array( 'category' => 'nope' ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( 'Unknown category: nope' ), $result['lines'] );
		$this->assertSame( 0, $this->count_docs() );
	}

	public function test_add_adds_the_good_file_and_refuses_the_bad_one() {
		$result = $this->cli->run_add( array( $this->dir . '/a.pdf', $this->dir . '/evil.php' ), array() );
		$this->assertSame( 1, $result['code'] );
		$docs = get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'any',
			)
		);
		$this->assertCount( 1, $docs );
		$this->assertSame( 'a', $docs[0]->post_title );
		$this->assertSame( 'draft', $docs[0]->post_status );
		$this->assertSame( 'Added ' . $docs[0]->ID . ': a', $result['lines'][0] );
		$this->assertSame( 'Refused ' . $this->dir . "/evil.php: This file type isn't allowed: .php", $result['lines'][1] );
		$this->assertSame( '1 added, 1 refused.', $result['lines'][2] );
	}

	public function test_add_publish_with_terms_and_access() {
		$term   = self::factory()->term->create(
			array(
				'taxonomy' => DocumentType::CATEGORY,
				'slug'     => 'cli-pumps',
			)
		);
		$result = $this->cli->run_add(
			array( $this->dir . '/a.pdf' ),
			array(
				'publish'  => true,
				'category' => 'cli-pumps',
				'access'   => 'members',
				'title'    => 'Pump sheet',
			)
		);
		$this->assertSame( 0, $result['code'] );
		$id = (int) get_posts(
			array(
				'post_type' => DocumentType::POST_TYPE,
				'fields'    => 'ids',
			)
		)[0];
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'Pump sheet', get_the_title( $id ) );
		$this->assertSame( 'members', DocumentType::access( $id ) );
		$this->assertSame( array( $term ), wp_get_object_terms( $id, DocumentType::CATEGORY, array( 'fields' => 'ids' ) ) );
		$current = (array) Versions::current( $id );
		$this->assertSame( 1, (int) $current['number'] );
		$this->assertSame( '1', $current['label'] );
	}

	public function test_add_at_the_cap_refuses_with_the_cap_message() {
		perfdocs_fixture_small();
		$count = $this->count_docs();
		add_filter( 'perfdocs_max_documents', static fn() => $count );
		$result = $this->cli->run_add( array( $this->dir . '/a.pdf' ), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'documents is the limit', $result['lines'][0] );
		$this->assertSame( $count, $this->count_docs() );
	}

	public function test_add_version_checks_the_date_then_adds_the_next_number() {
		$ids  = perfdocs_fixture_small();
		$doc  = $ids['series_a_datasheet'];
		$args = array( (string) $doc, $this->dir . '/c.pdf' );
		$this->assertSame(
			2,
			$this->cli->run_add_version(
				$args,
				array(
					'label' => 'Rev C',
					'date'  => '2026-02-30',
				)
			)['code']
		);
		$result = $this->cli->run_add_version(
			$args,
			array(
				'label' => 'Rev C',
				'date'  => '2026-02-28',
			)
		);
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'Added version 4 to ' . $doc . '.' ), $result['lines'] );
		$current = (array) Versions::current( $doc );
		$this->assertSame( 4, (int) $current['number'] );
		$this->assertSame( 'Rev C', $current['label'] );
		$this->assertSame( '2026-02-28', $current['version_date'] );

		$again = $this->cli->run_add_version( $args, array() );
		$this->assertSame( 1, $again['code'] );
		$this->assertSame( array( 'This file is identical to the current version.' ), $again['lines'] );
	}

	public function test_add_version_refuses_a_trashed_or_unknown_document() {
		$ids    = perfdocs_fixture_small();
		$result = $this->cli->run_add_version( array( (string) $ids['trashed_1'], $this->dir . '/c.pdf' ), array() );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( 'Document ' . $ids['trashed_1'] . ' is in the trash. Restore it first.' ), $result['lines'] );
		$post = self::factory()->post->create();
		$this->assertSame( 2, $this->cli->run_add_version( array( (string) $post, $this->dir . '/c.pdf' ), array() )['code'] );
	}

	public function test_no_output_holds_a_stored_name() {
		$ids    = perfdocs_fixture_small();
		$output = wp_json_encode(
			array(
				$this->cli->run_list( array(), array() ),
				$this->cli->run_add( array( $this->dir . '/b.pdf', $this->dir . '/evil.php' ), array() ),
				$this->cli->run_add_version( array( (string) $ids['draft_1'], $this->dir . '/c.pdf' ), array() ),
			)
		);
		$names  = $GLOBALS['wpdb']->get_col( 'SELECT stored_name FROM ' . Versions::table() . " WHERE stored_name <> ''" );
		$this->assertNotEmpty( $names );
		foreach ( $names as $name ) {
			$hex = (string) preg_replace( '/[^0-9a-f]/i', '', (string) $name );
			$this->assertGreaterThanOrEqual( 32, strlen( $hex ) );
			$this->assertStringNotContainsString( (string) $name, (string) $output );
			$this->assertStringNotContainsString( $hex, (string) preg_replace( '/[^0-9a-f]/i', '', (string) $output ) );
		}
	}

	/**
	 * The kept version rows, by id.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function kept(): array {
		return array_map( static fn( $row ) => (array) $row, (array) Versions::kept_after( 0, 500 ) );
	}

	public function test_verify_passes_on_the_untouched_fixture() {
		perfdocs_fixture_small();
		$result = $this->cli->run_verify( array(), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array(), $result['items'] );
		$this->assertStringContainsString( 'kept files checked, 0 missing, 0 changed.', $result['lines'][0] );
	}

	public function test_verify_reports_missing_and_changed_and_lists_only_missing() {
		perfdocs_fixture_small();
		$kept = $this->kept();
		unlink( (string) Store::path( (string) $kept[0]['stored_name'] ) );
		file_put_contents( (string) Store::path( (string) $kept[1]['stored_name'] ), 'other bytes' );
		$result = $this->cli->run_verify( array(), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertCount( 2, $result['items'] );
		$this->assertSame(
			array(
				'id'       => (int) $kept[0]['id'],
				'document' => (int) $kept[0]['doc_id'],
				'number'   => (int) $kept[0]['number'],
				'problem'  => 'missing',
			),
			$result['items'][0]
		);
		$this->assertSame( 'changed', $result['items'][1]['problem'] );
		$this->assertSame( array( (int) $kept[0]['id'] ), Status::missing() );
		$this->assertStringContainsString( '1 missing, 1 changed.', $result['lines'][0] );
	}

	public function test_verify_keeps_the_fifty_lowest_missing_ids() {
		perfdocs_fixture_large( 30 );
		$kept = $this->kept();
		$this->assertCount( 90, $kept );
		foreach ( array_slice( $kept, 0, 60 ) as $row ) {
			unlink( (string) Store::path( (string) $row['stored_name'] ) );
		}
		$result = $this->cli->run_verify( array(), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertCount( 60, $result['items'] );
		$this->assertSame( array_map( 'intval', array_column( array_slice( $kept, 0, 50 ), 'id' ) ), Status::missing() );
	}

	public function test_verify_on_a_failed_read_leaves_the_list_alone() {
		perfdocs_fixture_small();
		Status::replace_missing( array( 7, 8 ) );
		perfdocs_lab_hooks( true );
		update_option( 'perfdocs_lab', array( 'fail_query' => "state IN ('current','superseded')" ), false );
		$result = $this->cli->run_verify( array(), array() );
		delete_option( 'perfdocs_lab' );
		perfdocs_lab_hooks( false );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( "The plugin's table can't be read.", $result['lines'][0] );
		$this->assertSame( array( 7, 8 ), Status::missing() );
	}

	public function test_verify_refuses_an_unknown_format() {
		$this->assertSame( 2, $this->cli->run_verify( array(), array( 'format' => 'xml' ) )['code'] );
	}

	public function test_verify_output_holds_no_stored_name_or_file_name() {
		perfdocs_fixture_small();
		$kept = $this->kept();
		unlink( (string) Store::path( (string) $kept[0]['stored_name'] ) );
		$result = $this->cli->run_verify( array(), array() );
		$text   = wp_json_encode( $result );
		foreach ( $kept as $row ) {
			$this->assertStringNotContainsString( (string) $row['stored_name'], (string) $text );
			$this->assertStringNotContainsString( (string) $row['file_name'], (string) $text );
		}
		$this->assertSame( 0, preg_match( '/[0-9a-f]{32}/', (string) $text ) );
	}

	/**
	 * The URLs the folder check asked.
	 *
	 * @var array<int,string>
	 */
	private array $requests = array();

	/**
	 * Answer the folder check's request, replacing any earlier answer.
	 *
	 * @param callable $answer Gets the URL, returns what the request gets.
	 */
	private function answer_requests( callable $answer ): void {
		$this->requests = array();
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				unset( $pre, $args );
				$this->requests[] = $url;
				return $answer( $url );
			},
			10,
			3
		);
	}

	private function reply( int $code, ?string $body ): callable {
		return static fn( string $url ) => array(
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'body'     => $body ?? (string) file_get_contents( Store::dir() . '/' . basename( $url ) ),
			'headers'  => array(),
			'cookies'  => array(),
		);
	}

	public function test_protection_blocked_open_and_unknown() {
		$this->answer_requests( $this->reply( 403, 'no' ) );
		$result = $this->cli->run_protection( array(), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( 'blocked', end( $result['lines'] ) );
		$this->assertCount( 1, $this->requests );

		$this->answer_requests( $this->reply( 200, null ) );
		$result = $this->cli->run_protection( array(), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( 'open', end( $result['lines'] ) );
		$this->assertCount( 1, $this->requests );

		$this->answer_requests( static fn() => new \WP_Error( 'http_request_failed', 'Operation timed out' ) );
		$result = $this->cli->run_protection( array(), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'unknown', end( $result['lines'] ) );
		$this->assertStringContainsString( 'http_request_failed: Operation timed out', $result['lines'][0] );
		$this->assertCount( 1, $this->requests );
		remove_all_filters( 'pre_http_request' );
	}

	public function test_add_with_roles_needs_real_roles() {
		$file = $this->dir . '/a.pdf';
		$none = array( 'access' => 'roles' );
		$nope = array(
			'access' => 'roles',
			'role'   => 'nope',
		);
		$both = array(
			'access' => 'public',
			'role'   => 'editor',
		);
		$ok   = array(
			'access' => 'roles',
			'role'   => 'editor',
		);
		$this->assertSame( 2, $this->cli->run_add( array( $file ), $none )['code'] );
		$this->assertSame( 2, $this->cli->run_add( array( $file ), $nope )['code'] );
		$this->assertSame( 2, $this->cli->run_add( array( $file ), $both )['code'] );
		$this->assertSame( 0, $this->count_docs() );
		$result = $this->cli->run_add( array( $file ), $ok );
		$this->assertSame( 0, $result['code'], implode( '|', $result['lines'] ) );
		$this->cli->run_add( array( $this->dir . '/b.pdf' ), array() );
		$items = $this->cli->run_list( array(), array( 'access' => 'roles' ) )['items'];
		$this->assertCount( 1, $items );
		$this->assertSame( 'roles', $items[0]['access'] );
		$this->assertSame( array( 'editor' ), get_post_meta( $items[0]['id'], DocumentType::META_ROLE, false ) );
	}

	private function csv( string $body ): string {
		file_put_contents( $this->dir . '/rows.csv', $body );
		return $this->dir . '/rows.csv';
	}

	public function test_import_adds_two_and_refuses_the_php_row() {
		wp_insert_term( 'Pumps', DocumentType::CATEGORY );
		wp_insert_term( 'Manual', DocumentType::TYPE );
		file_put_contents( $this->dir . '/notes.php', '<?php echo 1;' );
		$csv    = $this->csv( "file,title,description,categories,types,access,expires\na.pdf,Pump,About,pumps,manual,members,\nb.pdf,Other,,,,,2027-01-31\nnotes.php,N,,,,,\n" );
		$result = $this->cli->run_import( array( $csv ), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertContains( "Line 4: This file type isn't allowed: .php", $result['lines'] );
		$this->assertSame( 2, $this->count_docs() );
		$post = get_posts( array( 'post_type' => DocumentType::POST_TYPE, 'post_status' => 'draft', 'title' => 'Pump' ) )[0]; // phpcs:ignore
		$this->assertSame( 'members', get_post_meta( $post->ID, DocumentType::META_ACCESS, true ) );
		$this->assertSame( 'current', Versions::current( $post->ID )->state );
	}

	public function test_import_dry_run_adds_nothing_and_lists() {
		$csv    = $this->csv( "file,title\na.pdf,One\nb.pdf,Two\n" );
		$result = $this->cli->run_import( array( $csv ), array( 'dry-run' => true ) );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( 0, $this->count_docs() );
		$this->assertSame( 'would add: One (a.pdf)', $result['lines'][0] );
		$this->assertSame( 'would add: Two (b.pdf)', $result['lines'][1] );
	}

	public function test_import_refuses_501_rows_or_no_file_column_whole() {
		$csv = "file\n" . str_repeat( "a.pdf\n", 501 );
		$this->assertSame( 2, $this->cli->run_import( array( $this->csv( $csv ) ), array() )['code'] );
		$this->assertSame( 2, $this->cli->run_import( array( $this->csv( "title\nA\n" ) ), array() )['code'] );
		$this->assertSame( 2, $this->cli->run_import( array( $this->dir . '/none.csv' ), array() )['code'] );
		$this->assertSame( 0, $this->count_docs() );
	}

	public function test_import_memory_does_not_grow_with_rows() {
		$small = "file\n" . str_repeat( "a.pdf\n", 50 );
		$big   = "file\n" . str_repeat( "a.pdf\n", 500 );
		$peaks = array();
		foreach ( array( $small, $big ) as $body ) {
			// memory_reset_peak_usage() is PHP 8.2+; on 8.0 and 8.1 the peak only rises, so the second run's rise over the first is what is compared.
			if ( function_exists( 'memory_reset_peak_usage' ) ) {
				memory_reset_peak_usage();
			}
			$base = memory_get_peak_usage();
			$this->cli->run_import( array( $this->csv( $body ) ), array( 'dry-run' => true ) );
			$peaks[] = memory_get_peak_usage() - $base;
		}
		$this->assertLessThan( 2 * MB_IN_BYTES, $peaks[1] - $peaks[0] );
	}

	public function test_import_media_copies_an_attachment_and_refuses_a_post() {
		$file = wp_upload_dir()['path'] . '/cli-media.pdf';
		wp_mkdir_p( dirname( $file ) );
		copy( dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', $file );
		$att  = self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_mime_type' => 'application/pdf',
			)
		);
		$term = term_exists( 'pumps', DocumentType::CATEGORY );
		$term = $term ? (int) $term['term_id'] : (int) wp_insert_term( 'Pumps', DocumentType::CATEGORY )['term_id'];
		$cli  = new Cli();
		$ok   = $cli->run_import_media(
			array( (string) $att ),
			array(
				'category' => 'pumps',
				'publish'  => true,
			)
		);
		$this->assertSame( 0, $ok['code'] );
		$posts = get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		);
		$this->assertCount( 1, $posts );
		$this->assertSame( array( $term ), wp_get_object_terms( $posts[0]->ID, DocumentType::CATEGORY, array( 'fields' => 'ids' ) ) );
		$bad = $cli->run_import_media( array( (string) self::factory()->post->create() ), array() );
		$this->assertSame( 2, $bad['code'] );
		wp_delete_post( $att, true );
	}
}
