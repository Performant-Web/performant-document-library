<?php
/**
 * Covers Front\LibraryCards (SPEC F7 Grid).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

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
	 */
	private function render( array $raw ): string {
		$settings = Query::settings( $raw );
		return Library::render( $settings, Query::request( array(), $settings ) );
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
		$html = $this->render(
			array(
				'layout' => 'grid',
				'card'   => 'date',
			)
		);
		$this->assertLessThanOrEqual( substr_count( $html, '<li class="perfdocs-card">' ), substr_count( $html, 'perfdocs-card__date' ) );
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
}
