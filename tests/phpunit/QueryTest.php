<?php
/**
 * Covers Front\Query (SPEC F4 Which documents, F4 The address, F5's settings) on the product fixture.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Front\Library;
use Performant\DocumentLibrary\Front\Query;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';
if ( ! defined( 'PERFDOCS_LAB_MANUAL' ) ) {
	define( 'PERFDOCS_LAB_MANUAL', true );
}
require_once dirname( __DIR__ ) . '/e2e/fixtures/document-library-lab.php';

/**
 * The documents a visitor gets.
 */
class QueryTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		delete_option( 'perfdocs_lab' );
		perfdocs_lab_hooks( false );
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	/**
	 * Run with raw settings and a raw request.
	 *
	 * @param array<string, mixed> $get Address values.
	 * @param array<string, mixed> $raw Settings.
	 * @return array<string, mixed>
	 */
	private function list_for( array $get = array(), array $raw = array() ): array {
		$settings = Query::settings( $raw );
		return Query::run( $settings, Query::request( $get, $settings ) );
	}

	private function term_id( string $name, string $taxonomy ): int {
		$term = get_term_by( 'name', $name, $taxonomy );
		$this->assertNotFalse( $term );
		return (int) $term->term_id;
	}

	/**
	 * The titles of a run's rows.
	 *
	 * @param array<string, mixed> $result A run's result.
	 * @return string[]
	 */
	private function titles( array $result ): array {
		return array_column( $result['rows'], 'title' );
	}

	public function test_default_listing_logged_out_and_as_subscriber() {
		perfdocs_fixture_small();
		$result = $this->list_for();
		$this->assertSame( 8, $result['total'] );
		$titles = $this->titles( $result );
		$sorted = $titles;
		sort( $sorted, SORT_STRING | SORT_FLAG_CASE );
		$this->assertSame( $sorted, $titles );
		foreach ( array( 'Valve dealer sheet', 'Draft one', 'Draft two', 'Trashed one' ) as $hidden ) {
			$this->assertNotContains( $hidden, $titles );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 9, $this->list_for()['total'] );
	}

	public function test_expired_documents_are_left_out_for_everyone() {
		perfdocs_fixture_small();
		$before = $this->list_for();
		$id     = (int) $before['rows'][0]['id'];
		$title  = $before['rows'][0]['title'];
		update_post_meta( $id, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '-1 day' ) ) );
		$this->assertNotContains( $title, $this->titles( $this->list_for() ) );
		$this->assertSame( $before['total'] - 1, $this->list_for()['total'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNotContains( $title, $this->titles( $this->list_for() ) );
		update_post_meta( $id, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '+1 day' ) ) );
		$this->assertContains( $title, $this->titles( $this->list_for() ) );
	}

	public function test_expired_members_document_is_left_out_for_a_subscriber() {
		perfdocs_fixture_small();
		$expired = perfdocs_fixture_document( 'Expired members sheet', 'publish', 'members', '2026-02-01' );
		perfdocs_fixture_version( $expired, dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', 'expired.pdf', '2026-02-01' );
		update_post_meta( $expired, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '-1 day' ) ) );
		$current = perfdocs_fixture_document( 'Current members sheet', 'publish', 'members', '2026-02-01' );
		perfdocs_fixture_version( $current, dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', 'current.pdf', '2026-02-01' );
		update_post_meta( $current, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '+1 day' ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$titles = $this->titles( $this->list_for() );
		$this->assertNotContains( 'Expired members sheet', $titles );
		$this->assertContains( 'Current members sheet', $titles );
		$this->assertSame( 10, $this->list_for()['total'] );
	}

	public function test_category_and_type_choices() {
		perfdocs_fixture_small();
		$pumps  = $this->term_id( 'Pumps', DocumentType::CATEGORY );
		$manual = $this->term_id( 'Manual', DocumentType::TYPE );
		$this->assertSame( 5, $this->list_for( array( 'dl_cat' => (string) $pumps ) )['total'] );
		$this->assertSame( 2, $this->list_for( array( 'dl_cat' => (string) $this->term_id( 'Series A', DocumentType::CATEGORY ) ) )['total'] );
		$this->assertSame( 3, $this->list_for( array( 'dl_cat' => (string) $this->term_id( 'Valves', DocumentType::CATEGORY ) ) )['total'] );
		$this->assertSame(
			2,
			$this->list_for(
				array(
					'dl_cat'  => (string) $pumps,
					'dl_type' => (string) $manual,
				)
			)['total']
		);
	}

	public function test_search() {
		perfdocs_fixture_small();
		$this->assertSame( array( 'Series A pump datasheet' ), $this->titles( $this->list_for( array( 'dl_s' => 'ab-1234' ) ) ) );
		$this->assertSame( 0, $this->list_for( array( 'dl_s' => 'zzzz' ) )['total'] );
		$this->assertSame( 100, mb_strlen( Query::request( array( 'dl_s' => str_repeat( 'ü', 150 ) ) )['s'] ) );
	}

	public function test_extra_details_column_and_search_text() {
		perfdocs_fixture_small();
		$rows = $this->list_for()['rows'];
		$id   = (int) $rows[0]['id'];
		$bare = $rows[1]['title'];
		$cur  = (array) Versions::current( $id );
		$this->assertSame( trim( $cur['file_name'] . ' ' . $cur['label'] ), get_post( $id )->post_excerpt );
		ExtraDetails::write(
			$id,
			array(
				array(
					'name'  => 'Part number',
					'value' => 'AB-1234',
				),
				array(
					'name'  => 'Pressure',
					'value' => '10 bar',
				),
			)
		);
		$html = \Performant\DocumentLibrary\Front\LibraryTable::render( $this->list_for( array(), array( 'columns' => 'details' ) )['rows'], array( 'details' ), false, \Performant\DocumentLibrary\Front\Library::labels() );
		$this->assertStringContainsString( '<th scope="col">Details</th>', $html );
		$this->assertStringContainsString( 'Part number: AB-1234<br>Pressure: 10 bar</td>', $this->row_titled( $html, get_the_title( $id ) ) );
		$this->assertStringContainsString( '<td data-label="Details"></td>', $this->row_titled( $html, $bare ) );
		$this->assertContains( get_the_title( $id ), $this->titles( $this->list_for( array( 'dl_s' => '10 bar' ) ) ) );
		$this->assertNotContains( get_the_title( $id ), $this->titles( $this->list_for( array( 'dl_s' => 'Pressure' ) ) ) );
		ExtraDetails::write( $id, array() );
		$html = \Performant\DocumentLibrary\Front\LibraryTable::render( $this->list_for()['rows'], array( 'details' ), false, \Performant\DocumentLibrary\Front\Library::labels() );
		$this->assertStringNotContainsString( 'Details', $html );
	}

	/**
	 * The rendered table row whose title cell holds the given title.
	 *
	 * @param string $html  The table.
	 * @param string $title The title, unescaped.
	 */
	private function row_titled( string $html, string $title ): string {
		foreach ( explode( '<tr>', $html ) as $row ) {
			if ( str_contains( $row, '>' . esc_html( $title ) . '<' ) ) {
				return $row;
			}
		}
		return ''; // Not found: the caller's assertion fails on the empty string.
	}

	public function test_sort_and_ignored_values() {
		$ids    = perfdocs_fixture_small();
		$result = $this->list_for( array( 'dl_sort' => 'date' ) );
		$this->assertSame( $ids['valves_spec_b'], $result['rows'][0]['id'] );

		$wp_cat  = self::factory()->category->create();
		$request = Query::request(
			array(
				'dl_sort' => 'bogus',
				'dl_cat'  => (string) $wp_cat,
				'dl_type' => 'abc',
			)
		);
		$this->assertSame( 'title', $request['sort'] );
		$this->assertSame( 0, $request['cat'] );
		$this->assertSame( 0, $request['type'] );
		$this->assertSame( 8, Query::run( Query::settings( array() ), $request )['total'] );
	}

	public function test_block_categories() {
		perfdocs_fixture_small();
		$settings = Query::settings( array( 'categories' => 'valves' ) );
		$result   = Query::run( $settings, Query::request( array() ) );
		$this->assertSame( 3, $result['total'] );
		$this->assertSame( array( 'Valves' ), wp_list_pluck( Query::terms( DocumentType::CATEGORY, $settings ), 'name' ) );

		$pumps = Query::settings( array( 'categories' => 'pumps' ) );
		$this->assertSame( array( 'Pumps', 'Series A' ), wp_list_pluck( Query::terms( DocumentType::CATEGORY, $pumps ), 'name' ) );

		$none = Query::settings( array( 'categories' => 'no-such-slug' ) );
		$this->assertSame( 0, Query::run( $none, Query::request( array() ) )['total'] );
		$this->assertSame( array(), Query::terms( DocumentType::CATEGORY, $none ) );
	}

	public function test_settings_are_clamped() {
		$this->assertSame( 100, Query::settings( array( 'per_page' => '500' ) )['per_page'] );
		$this->assertSame( 10, Query::settings( array( 'per_page' => '5' ) )['per_page'] );
		$this->assertSame( 25, Query::settings( array() )['per_page'] );
		$this->assertSame( array( 'file', 'date' ), Query::settings( array( 'columns' => 'file,date,file,bogus' ) )['columns'] );
		$this->assertSame( Query::DEFAULT_COLUMNS, Query::settings( array() )['columns'] );
		$defaults = Query::settings( array() );
		$this->assertSame( 'title', $defaults['orderby'] );
		$this->assertTrue( $defaults['search'] );
		$this->assertTrue( $defaults['filters'] );
		$this->assertFalse( $defaults['open_in_browser'] );
		$this->assertTrue( Query::settings( array( 'open_in_browser' => 'true' ) )['open_in_browser'] );
		$this->assertFalse( Query::settings( array( 'search' => '0' ) )['search'] );
	}

	public function test_per_page_choices() {
		$this->assertSame( array( 10, 25, 50, 100 ), Query::per_page_choices( 25 ) );
		$this->assertSame( array( 10, 25, 50, 100 ), Query::per_page_choices( 10 ) );
		$this->assertSame( array( 10, 25, 30, 50, 100 ), Query::per_page_choices( 30 ) );
	}

	public function test_visitor_page_size() {
		perfdocs_fixture_large( 60 );
		$on     = array(
			'per_page'        => '25',
			'per_page_choice' => '1',
		);
		$result = $this->list_for( array( 'dl_per' => '50' ), $on );
		$this->assertCount( 50, $result['rows'] );
		$this->assertSame( 60, $result['total'] );
		$this->assertSame( 2, $result['pages'] );
		$this->assertCount( 25, $this->list_for( array( 'dl_per' => '7' ), $on )['rows'] );
		$this->assertCount( 25, $this->list_for( array( 'dl_per' => '50' ), array( 'per_page' => '25' ) )['rows'] );
	}

	public function test_page_beyond_the_last_is_the_last() {
		perfdocs_fixture_large( 30 );
		$result = $this->list_for( array( 'dl_page' => '99' ), array( 'per_page' => '10' ) );
		// 30 rows at 10 a page make 3 pages, so the last page is 3.
		$this->assertSame( 3, $result['page'] );
		$this->assertSame( 3, $result['pages'] );
		$this->assertSame( 30, $result['total'] );
		$this->assertSame( array( 'Large document 0021', 'Large document 0022' ), array_slice( $this->titles( $result ), 0, 2 ) );
	}

	public function test_failed_versions_read_still_lists() {
		perfdocs_fixture_small();
		perfdocs_lab_hooks( true );
		update_option( 'perfdocs_lab', array( 'fail_query' => "state = 'current'" ), false );
		$result = $this->list_for();
		$this->assertSame( 8, $result['total'] );
		foreach ( $result['rows'] as $row ) {
			$this->assertSame( '', $row['version'] );
			$this->assertSame( '', $row['date'] );
			$this->assertSame( '', $row['ext'] );
			$this->assertSame( 0, $row['size'] );
			$this->assertStringContainsString( 'perfdocs_doc=' . $row['id'], $row['link'] );
		}
	}

	public function test_query_budget_and_no_paths() {
		$ids      = perfdocs_fixture_small();
		$settings = Query::settings( array() );
		$request  = Query::request( array() );
		wp_cache_flush();
		global $wpdb;
		$before = $wpdb->num_queries;
		$result = Query::run( $settings, $request );
		Query::terms( DocumentType::CATEGORY, $settings );
		Query::terms( DocumentType::TYPE, $settings );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );

		$row = $result['rows'][0];
		$this->assertSame( array( 'id', 'title', 'description', 'categories', 'types', 'version', 'date', 'ext', 'size', 'details', 'link' ), array_keys( $row ) );
		$this->assertNotSame( '', $row['ext'] );
		$stored = array();
		foreach ( $ids as $id ) {
			foreach ( (array) Versions::for_document( $id ) as $version ) {
				$stored[] = substr( (string) ( (array) $version )['stored_name'], 0, 32 );
			}
		}
		$flat = wp_json_encode( $result );
		foreach ( array_filter( $stored ) as $name ) {
			$this->assertStringNotContainsString( $name, $flat );
		}
		$this->assertStringNotContainsString( 'uploads', $flat );
	}

	public function test_chosen_roles_documents_list_only_for_those_roles() {
		perfdocs_fixture_small();
		$doc = perfdocs_fixture_document( 'Editors only sheet', 'publish', 'roles', '2026-02-01' );
		add_post_meta( $doc, DocumentType::META_ROLE, 'editor' );
		perfdocs_fixture_version( $doc, dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', 'editors.pdf', '2026-02-01' );
		$title = 'Editors only sheet';

		$this->assertNotContains( $title, $this->titles( $this->list_for() ) );
		$this->assertStringNotContainsString( $title, Library::render( Query::settings( array() ), Query::request( array() ) ) );

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$this->assertNotContains( $title, $this->titles( $this->list_for() ) );
		$this->assertSame( 9, $this->list_for()['total'] );
		$this->assertStringNotContainsString( $title, Library::render( Query::settings( array() ), Query::request( array() ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertContains( $title, $this->titles( $this->list_for() ) );
		$this->assertSame( 10, $this->list_for()['total'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertContains( $title, $this->titles( $this->list_for() ) );
	}

	public function test_chosen_roles_add_no_query() {
		perfdocs_fixture_small();
		$settings = Query::settings( array() );
		$request  = Query::request( array() );
		$count    = function ( string $role ) use ( $settings, $request ): int {
			global $wpdb;
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			Query::run( $settings, $request );
			wp_cache_flush();
			$before = $wpdb->num_queries;
			Query::run( $settings, $request );
			return $wpdb->num_queries - $before;
		};
		$this->assertSame( $count( 'subscriber' ), $count( 'editor' ) );
	}

	public function test_folder_counts_cost_two_queries_and_a_folders_page_stays_in_budget() {
		perfdocs_fixture_small();
		global $wpdb;
		$settings = Query::settings( array( 'layout' => 'folders' ) );
		$table    = Query::settings( array( 'layout' => 'table' ) );
		wp_cache_flush();
		wp_load_alloptions(); // Not ours: the autoloaded options, read once a request.
		Query::terms( DocumentType::CATEGORY, $settings ); // The terms are read (and cached) for the folder names first.
		$before = $wpdb->num_queries;
		Query::folder_counts( $settings );
		$this->assertSame( 2, $wpdb->num_queries - $before );

		$count   = static function ( callable $run ) use ( $wpdb ): int {
			wp_cache_flush();
			wp_load_alloptions();
			$before = $wpdb->num_queries;
			$run();
			return $wpdb->num_queries - $before;
		};
		$folders = $count( static fn() => Library::render( $settings, Query::request( array(), $settings ) ) );
		$plain   = $count( static fn() => Library::render( $table, Query::request( array(), $table ) ) );
		$this->assertLessThanOrEqual( 12, $folders );
		$this->assertLessThanOrEqual( $plain + 2, $folders );
	}
}
