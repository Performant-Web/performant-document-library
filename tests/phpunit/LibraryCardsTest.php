<?php
/**
 * Covers Front\LibraryCards (SPEC F7 Grid).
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

/**
 * The grid layout.
 */
class LibraryCardsTest extends WP_UnitTestCase {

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
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	/**
	 * Render a library for raw settings.
	 *
	 * @param array<string, mixed> $raw Settings.
	 * @param array<string, mixed> $get Query string.
	 */
	private function render( array $raw, array $get = array() ): string {
		$settings = Query::settings( $raw );
		return Library::render( $settings, Query::request( $get, $settings ) );
	}

	/**
	 * A category's id by name.
	 *
	 * @param string $name Name.
	 */
	private function cat( string $name ): int {
		return (int) get_term_by( 'name', $name, DocumentType::CATEGORY )->term_id;
	}

	/**
	 * The folder cards as "name|count text".
	 *
	 * @param string $html Library html.
	 * @return string[]
	 */
	private function folders( string $html ): array {
		preg_match_all( '#perfdocs-folder__name">(.*?)</span> <span class="perfdocs-folder__count">(.*?)</span>#', $html, $m );
		return array_map( static fn( $n, $c ) => $n . '|' . $c, $m[1], $m[2] );
	}

	public function test_grid_renders_cards_in_title_order() {
		perfdocs_fixture_small();
		$html = $this->render(
			array(
				'layout'       => 'grid',
				'grid_columns' => '2',
			)
		);
		$this->assertSame( 8, substr_count( $html, '<li class="perfdocs-card">' ) );
		$this->assertStringContainsString( 'perfdocs-cols-2', $html );
		$this->assertStringContainsString( 'Showing 1–8 of 8 documents', $html );
		$this->assertStringNotContainsString( '<table', $html );
		preg_match_all( '#perfdocs-card__title">(.*?)</p>#', $html, $titles );
		$sorted = $titles[1];
		natcasesort( $sorted );
		$this->assertSame( array_values( $sorted ), $titles[1] );
		$this->assertSame( 8, substr_count( $html, 'perfdocs_doc=' ) );
	}

	public function test_columns_are_moved_into_range() {
		perfdocs_fixture_small();
		foreach ( array(
			'9' => 6,
			'0' => 1,
			'x' => 3,
		) as $given => $expected ) {
			$html = $this->render(
				array(
					'layout'       => 'grid',
					'grid_columns' => $given,
				)
			);
			$this->assertStringContainsString( 'perfdocs-cols-' . $expected, $html );
		}
	}

	public function test_card_items_in_the_given_order() {
		perfdocs_fixture_small();
		$html = $this->render(
			array(
				'layout' => 'grid',
				'card'   => 'file,date',
			)
		);
		preg_match_all( '#<p class="perfdocs-card__([a-z]+)"#', $html, $found );
		$this->assertSame( array( 'title', 'file', 'date' ), array_slice( $found[1], 0, 3 ) );
		$this->assertStringNotContainsString( 'perfdocs-card__description', $html );
	}

	public function test_unknown_layout_renders_the_table() {
		perfdocs_fixture_small();
		$html = $this->render( array( 'layout' => 'nope' ) );
		$this->assertStringContainsString( '<table', $html );
		$this->assertStringNotContainsString( 'perfdocs-cards', $html );
	}

	public function test_row_link_filter_changes_the_link() {
		perfdocs_fixture_small();
		add_filter( 'perfdocs_row_link', static fn(): string => '<a href="https://example.test/x">Custom</a>' );
		$html = $this->render( array( 'layout' => 'grid' ) );
		$this->assertSame( 8, substr_count( $html, '>Custom</a></li>' ) );
	}

	public function test_title_is_escaped() {
		perfdocs_fixture_small();
		$ids = array( (int) $GLOBALS['wpdb']->get_var( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_title = 'Valve manual'" ) ); // phpcs:ignore WordPress.DB
		// Straight to the table: the editor's own filters would strip the tag first.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_title' => '<script>alert(1)</script>' ), array( 'ID' => $ids[0] ) );
		clean_post_cache( $ids[0] );
		$html = $this->render( array( 'layout' => 'grid' ) );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)', $html );
	}

	public function test_a_missing_date_leaves_the_line_out() {
		perfdocs_fixture_small();
		$id = (int) $GLOBALS['wpdb']->get_var( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_title = 'Valve manual'" ); // phpcs:ignore WordPress.DB
		// Straight to the table: the row's date comes from the current version's version_date.
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE ' . Versions::table() . " SET version_date = NULL WHERE doc_id = %d AND state = 'current'", $id ) ); // phpcs:ignore WordPress.DB
		$html  = $this->render(
			array(
				'layout' => 'grid',
				'card'   => 'date',
			)
		);
		$cards = array_slice( explode( '<li class="perfdocs-card">', $html ), 1 );
		$card  = array_values( array_filter( $cards, static fn( $c ) => str_contains( $c, 'Valve manual' ) ) );
		$this->assertCount( 1, $card );
		$this->assertStringNotContainsString( 'perfdocs-card__date', $card[0] );
		$this->assertSame( count( $cards ) - 1, substr_count( $html, 'perfdocs-card__date' ) );
	}

	public function test_a_grid_costs_the_queries_a_table_does() {
		perfdocs_fixture_small();
		global $wpdb;
		$this->render( array( 'layout' => 'table' ) );
		$before = $wpdb->num_queries;
		$this->render( array( 'layout' => 'table' ) );
		$table  = $wpdb->num_queries - $before;
		$before = $wpdb->num_queries;
		$this->render( array( 'layout' => 'grid' ) );
		$this->assertSame( $table, $wpdb->num_queries - $before );
	}

	public function test_folders_top_level_and_counts_by_visitor() {
		perfdocs_fixture_small();
		$html = $this->render( array( 'layout' => 'folders' ) );
		$this->assertSame( array( 'Pumps|5 documents', 'Valves|3 documents' ), $this->folders( $html ) );
		$this->assertStringNotContainsString( 'id="dl_cat"', $html );
		$this->assertStringNotContainsString( 'perfdocs-path', $html );
		$this->assertStringNotContainsString( '<table', $html );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertContains( 'Valves|4 documents', $this->folders( $this->render( array( 'layout' => 'folders' ) ) ) );
	}

	public function test_zip_checkbox_on_each_card_and_none_on_a_folder() {
		perfdocs_fixture_small();
		Library::reset_zip_forms();
		$html = $this->render(
			array(
				'layout' => 'grid',
				'zip'    => '1',
			)
		);
		$this->assertSame( 8, substr_count( $html, 'class="perfdocs-card__select"><input type="checkbox" name="perfdocs_zip[]"' ) );
		$this->assertSame( 8, substr_count( $html, 'form="perfdocs-zip-1"' ) );
		$folders = $this->render(
			array(
				'layout' => 'folders',
				'zip'    => '1',
			)
		);
		$this->assertStringNotContainsString( 'perfdocs-folder"><input', $folders );
		$this->assertSame( 0, preg_match( '#perfdocs-folder">(?:(?!</li>).)*type="checkbox"#', $folders ) );
	}

	/**
	 * Opening a folder costs the listed rows' own reads and nothing for the category clause (#205).
	 *
	 * The top level lists no rows here (every document is in a category), so its count is the page without rows;
	 * inside a folder the page lists rows: found rows, posts, meta, term cache, terms and versions, six reads.
	 */
	public function test_folder_inside_a_category_costs_no_more_queries_than_the_top_level_and_its_rows() {
		perfdocs_fixture_small();
		global $wpdb;
		$settings = Query::settings( array( 'layout' => 'folders' ) );
		$count    = function ( array $get ) use ( $wpdb, $settings ): int {
			wp_cache_flush();
			$request = Query::request( $get, $settings );
			wp_load_alloptions(); // Not ours: the autoloaded options, read once a request.
			$before = $wpdb->num_queries;
			Library::render( $settings, $request );
			return $wpdb->num_queries - $before;
		};
		$top      = $count( array() );
		$folder   = $count( array( 'dl_cat' => (string) $this->cat( 'Pumps' ) ) );
		$this->assertLessThanOrEqual( $top + 6, $folder, "queries at the top: {$top}, inside Pumps: {$folder}" );
	}

	public function test_folder_shows_path_children_and_own_documents() {
		perfdocs_fixture_small();
		$html = $this->render( array( 'layout' => 'folders' ), array( 'dl_cat' => (string) $this->cat( 'Pumps' ) ) );
		$this->assertStringContainsString( 'All documents</a> / <span aria-current="page">Pumps</span>', $html );
		$this->assertSame( array( 'Series A|2 documents' ), $this->folders( $html ) );
		$this->assertSame( 3, substr_count( $html, 'perfdocs_doc=' ) );
		$html = $this->render( array( 'layout' => 'folders' ), array( 'dl_cat' => (string) $this->cat( 'Series A' ) ) );
		$this->assertSame( array(), $this->folders( $html ) );
		$this->assertSame( 2, substr_count( $html, 'perfdocs_doc=' ) );
		$this->assertStringContainsString( '>Pumps</a> / <span aria-current="page">Series A', $html );
	}

	public function test_folders_search_is_flat() {
		perfdocs_fixture_small();
		$html = $this->render( array( 'layout' => 'folders' ), array( 'dl_s' => 'ab-1234' ) );
		$this->assertSame( 1, substr_count( $html, 'perfdocs_doc=' ) );
		$this->assertSame( array(), $this->folders( $html ) );
		$this->assertStringContainsString( '<span aria-current="page">All documents</span>', $html );
	}

	public function test_folders_edge_cases() {
		perfdocs_fixture_small();
		$valves = $this->cat( 'Valves' );
		foreach ( get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => DocumentType::CATEGORY,
						'terms'    => array( $valves ),
					),
				),
			)
		) as $post ) {
			update_post_meta( $post->ID, DocumentType::META_EXPIRES, gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		}
		$html = $this->render( array( 'layout' => 'folders' ) );
		$this->assertSame( array( 'Pumps|5 documents' ), $this->folders( $html ) );
		$html = $this->render( array( 'layout' => 'folders' ), array( 'dl_cat' => (string) $valves ) );
		$this->assertStringContainsString( 'No documents match', $html );

		$html = $this->render(
			array(
				'layout'     => 'folders',
				'categories' => (string) $this->cat( 'Series A' ),
			)
		);
		$this->assertSame( array( 'Series A|2 documents' ), $this->folders( $html ) );
	}
}
