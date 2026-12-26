<?php
/**
 * Covers Front\Library (SPEC F4 What is printed, The table, states) on the small fixture.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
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
 * The library's markup.
 */
class LibraryTest extends WP_UnitTestCase {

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
		$_SERVER['REQUEST_URI'] = '/';
		parent::tear_down();
	}

	/**
	 * The whole library for raw settings and address values.
	 *
	 * @param array<string, mixed> $raw Settings.
	 * @param array<string, mixed> $get Address values.
	 */
	private function html( array $raw = array(), array $get = array() ): string {
		$settings = Query::settings( $raw );
		return Library::render( $settings, Query::request( $get, $settings ) );
	}

	public function test_zip_checkboxes_and_form() {
		perfdocs_fixture_small();
		Library::reset_zip_forms();
		$html = $this->html( array( 'zip' => '1' ) );
		$this->assertSame( 8, preg_match_all( '#<input type="checkbox" name="perfdocs_zip\[\]" value="\d+" form="perfdocs-zip-1" aria-label="Select [^"]+">#', $html ) );
		$this->assertSame( 1, substr_count( $html, '<form class="perfdocs-zip" id="perfdocs-zip-1" method="get" action="' . esc_url( home_url( '/' ) ) . '">' ) );
		$this->assertStringContainsString( '<button type="submit" title="Tick at least one document.">Download selected (.zip)</button>', $html );
		$this->assertGreaterThan( strpos( $html, 'perfdocs-results' ), strpos( $html, 'id="perfdocs-zip-1"' ) );
		$this->assertStringContainsString( '&quot;zip_form&quot;:1', $html );
		$this->assertStringContainsString( 'id="perfdocs-zip-2"', $this->html( array( 'zip' => '1' ) ) );
	}

	public function test_zip_off_renders_no_zip_markup() {
		perfdocs_fixture_small();
		Library::reset_zip_forms();
		$html = $this->html( array( 'zip' => '0' ) );
		$this->assertSame( $this->html(), $html );
		$this->assertStringNotContainsString( 'perfdocs_zip', $html );
		$this->assertStringNotContainsString( 'perfdocs-zip', $html );
	}

	public function test_default_library() {
		perfdocs_fixture_small();
		$html = $this->html();
		foreach ( array( 'dl_s', 'dl_cat', 'dl_type', 'dl_sort', 'Search documents', 'All categories', 'All types', 'Sort by', 'type="submit"' ) as $needle ) {
			$this->assertStringContainsString( $needle, $html );
		}
		$this->assertStringContainsString( 'Showing 1–8 of 8 documents', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertSame( 8, substr_count( $html, '<tr><td' ) );
		$this->assertStringContainsString( 'Page 1 of 1', $html );
		$this->assertStringNotContainsString( 'Previous', $html );
		$this->assertStringNotContainsString( '>Next<', $html );
		foreach ( array( 'Valve dealer sheet', 'Draft one', 'Draft two', 'Trashed one' ) as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $html );
		}
		$this->assertLessThan( strpos( $html, 'Series A pump datasheet' ), strpos( $html, 'Pump installation manual' ) );
		$this->assertDoesNotMatchRegularExpression( '/[0-9a-f]{32}/', $html );
	}

	public function test_per_page_select() {
		perfdocs_fixture_large( 60 );
		$html = $this->html(
			array(
				'per_page'        => '25',
				'per_page_choice' => '1',
			),
			array( 'dl_per' => '50' )
		);
		$this->assertStringContainsString( '>Documents per page</label>', $html );
		$this->assertStringContainsString( '<option value="50" selected=\'selected\'>50</option>', $html );
		$this->assertStringContainsString( 'Showing 1–50 of 60 documents', $html );
		$this->assertStringNotContainsString( 'dl_per', $this->html( array( 'per_page' => '25' ), array( 'dl_per' => '50' ) ) );
	}

	public function test_columns_and_file_cell() {
		perfdocs_fixture_small();
		$html = $this->html( array( 'columns' => 'file,date' ) );
		preg_match( '#<thead>(.*?)</thead>#s', $html, $head );
		preg_match_all( '#<th[^>]*>(?:<span[^>]*>)?([^<]+)#', $head[1], $names );
		$this->assertSame( array( 'Title', 'File', 'Date', 'Download' ), $names[1] );
		$this->assertMatchesRegularExpression( '#data-label="File">PDF, [0-9.]+ [A-Z]*B</td>#', $html );
	}

	public function test_empty_cells_have_nothing_inside() {
		$ids = perfdocs_fixture_small();
		wp_set_object_terms( $ids['valves_manual'], array(), DocumentType::CATEGORY );
		wp_set_object_terms( $ids['valves_manual'], array(), DocumentType::TYPE );
		clean_post_cache( $ids['valves_manual'] );
		$html = $this->html( array( 'columns' => 'category,type' ) );
		$this->assertSame( 1, preg_match( '#<tr><td data-label="Title">Valve manual.*?</tr>#s', $html, $row ) );
		$this->assertStringContainsString( '<td data-label="Categories"></td>', $row[0] );
		$this->assertStringContainsString( '<td data-label="Type"></td>', $row[0] );
		$this->assertSame( 1, preg_match( '#<tr><td data-label="Title">Valve drawing.*?</tr>#s', $html, $full ) );
		$this->assertStringContainsString( '<td data-label="Categories">Valves</td>', $full[0] );
		$this->assertStringContainsString( '<td data-label="Type">Spec sheet</td>', $full[0] );
	}

	public function test_open_in_browser() {
		perfdocs_fixture_small();
		$html = $this->html( array( 'open_in_browser' => '1' ) );
		$this->assertMatchesRegularExpression( '#view=1"[^>]*aria-label="Open Valve manual \(PDF, [^"]+\)">Open</a>#', $html );
		$this->assertMatchesRegularExpression( '#href="[^"]*(?<!view=1)" aria-label="Download Pump installation manual[^>]*>Download</a>#', $html );
	}

	public function test_filters() {
		perfdocs_fixture_small();
		$seen = array();
		add_filter(
			'perfdocs_row_link',
			static function ( $html, $row ) use ( &$seen ) {
				$seen = $row;
				return '<span>x</span>';
			},
			10,
			2
		);
		$html = $this->html();
		$this->assertStringContainsString( '<span>x</span>', $html );
		$this->assertStringNotContainsString( 'aria-label="Download', $html );
		$this->assertSame( array( 'id', 'title', 'ext', 'size', 'link' ), array_keys( $seen ) );
		remove_all_filters( 'perfdocs_row_link' );

		add_filter(
			'perfdocs_labels',
			static function ( $labels ) {
				$labels['download'] = 'Get';
				return $labels;
			}
		);
		$html = $this->html();
		$this->assertSame( 8, substr_count( $html, '>Get</a>' ) );
		$this->assertStringNotContainsString( '>Download</a>', $html );
	}

	public function test_states() {
		perfdocs_fixture_small();
		$_SERVER['REQUEST_URI'] = '/docs/?page_id=7&dl_s=zzzz';
		$html                   = $this->html( array(), array( 'dl_s' => 'zzzz' ) );
		$this->assertStringContainsString( 'No documents match', $html );
		$this->assertStringContainsString( '<form', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*/docs/\?page_id=7">Clear</a>#', $html );
		$this->assertStringNotContainsString( 'dl_s=', $html );
		$this->assertStringContainsString( 'name="page_id" value="7"', $html );

		$empty = self::factory()->term->create( array( 'taxonomy' => DocumentType::CATEGORY ) );
		$html  = $this->html( array( 'categories' => (string) $empty ) );
		$this->assertStringContainsString( 'No documents are available yet.', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}

	public function test_clear_keeps_page_on_plain_permalinks() {
		perfdocs_fixture_small();
		$_SERVER['REQUEST_URI'] = '/?page_id=7&dl_s=zzzz&dl_cat=3';
		$html                   = $this->html(
			array(),
			array(
				'dl_s'   => 'zzzz',
				'dl_cat' => '3',
			)
		);
		$this->assertStringContainsString( '<a href="' . esc_url( home_url( '/?page_id=7' ) ) . '">Clear</a>', $html );
	}

	public function test_clear_without_query_ends_at_page() {
		perfdocs_fixture_small();
		$_SERVER['REQUEST_URI'] = '/library/?dl_s=zzzz';
		$html                   = $this->html( array(), array( 'dl_s' => 'zzzz' ) );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*/library/">Clear</a>#', $html );
	}

	public function test_labels_filter_removing_a_key_uses_default() {
		perfdocs_fixture_small();
		add_filter(
			'perfdocs_labels',
			static function ( $labels ) {
				unset( $labels['col_file'], $labels['download_aria'] );
				return $labels;
			}
		);
		$html = $this->html( array( 'columns' => 'file' ) );
		$this->assertStringContainsString( '<th scope="col">File</th>', $html );
		$this->assertMatchesRegularExpression( '#aria-label="Download Pump installation manual#', $html );
	}

	public function test_escaping() {
		perfdocs_fixture_small();
		kses_remove_filters();
		$id = perfdocs_fixture_document( '<script>alert(1)</script>', 'publish', 'public', '2026-02-01' );
		perfdocs_fixture_version( $id, dirname( __DIR__ ) . '/fixtures/documents/files/valve-manual.pdf', 'a.pdf', '2026-02-01' );
		kses_init_filters();
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;</td>', $html );
		$this->assertStringContainsString( 'aria-label="Download &lt;script&gt;', $html );
	}

	public function test_search_and_filters_off() {
		perfdocs_fixture_small();
		$html = $this->html(
			array(
				'search'  => '0',
				'filters' => '0',
			)
		);
		$this->assertStringNotContainsString( 'name="dl_s"', $html );
		$this->assertStringNotContainsString( 'name="dl_cat"', $html );
		$this->assertStringNotContainsString( 'name="dl_type"', $html );
	}

	public function test_pages_and_css_size() {
		perfdocs_fixture_large( 30 );
		$html = $this->html( array( 'per_page' => '10' ), array( 'dl_page' => '2' ) );
		$this->assertStringContainsString( 'Showing 11–20 of 30 documents', $html );
		$this->assertStringContainsString( 'Page 2 of 3', $html );
		$this->assertStringContainsString( 'Previous', $html );
		$this->assertStringContainsString( '>Next<', $html );
		$this->assertStringContainsString( 'dl_page=3', $html );
		$css = file_get_contents( dirname( __DIR__, 2 ) . '/assets/library.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 3072, strlen( (string) gzencode( (string) $css, 9 ) ) );
	}
}
