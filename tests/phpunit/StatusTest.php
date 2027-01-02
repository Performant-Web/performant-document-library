<?php
/**
 * Covers Status and the screen's cost (SPEC F6).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Admin\Screen;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * The header's lines and the missing list.
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		$this->assertTrue( Versions::create_table() );
		delete_option( Status::OPTION );
		// DROP/CREATE TABLE commits the suite's transaction, so earlier tests' documents can remain.
		foreach ( get_posts( array( 'post_type' => DocumentType::POST_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $leftover ) { // phpcs:ignore
			wp_delete_post( $leftover, true );
		}
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		// The DROP below commits the suite's transaction: clear the state first, or a table_error set here outlives the test.
		delete_option( Status::OPTION );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	private function doc( string $status = 'publish', int $downloads = 0 ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
			)
		);
		if ( $downloads > 0 ) {
			$version = Versions::insert(
				array(
					'doc_id'      => $id,
					'number'      => 1,
					'state'       => 'current',
					'stored_name' => 'n' . $id,
				)
			);
			$GLOBALS['wpdb']->update( Versions::table(), array( 'downloads' => $downloads ), array( 'id' => $version ) ); // phpcs:ignore WordPress.DB
		}
		return $id;
	}

	public function unwritable( $dirs ) {
		return array_merge( $dirs, array( 'basedir' => '/proc/nope' ) );
	}

	public function test_table_error_is_red_and_wins_over_the_store() {
		Status::update( array( 'table_error' => 'Boom <b>' ) );
		add_filter( 'upload_dir', array( $this, 'unwritable' ) );
		$header = Status::header();
		remove_filter( 'upload_dir', array( $this, 'unwritable' ) );
		$this->assertSame( 'red', $header['colour'] );
		$this->assertSame( "The plugin's table could not be created: Boom <b>", $header['text'] );
	}

	public function test_unwritable_store_is_red() {
		add_filter( 'upload_dir', array( $this, 'unwritable' ) );
		$header = Status::header();
		remove_filter( 'upload_dir', array( $this, 'unwritable' ) );
		$this->assertSame( 'red', $header['colour'] );
		$this->assertStringContainsString( "can't be written", $header['text'] );
	}

	public function test_counts_are_the_screens_numbers() {
		$this->doc( 'publish' );
		$members = $this->doc( 'publish' );
		update_post_meta( $members, DocumentType::META_ACCESS, 'members' );
		$unset = $this->doc( 'publish' );
		delete_post_meta( $unset, DocumentType::META_ACCESS );
		foreach ( array( 'draft', 'pending', 'private', 'trash' ) as $status ) {
			$this->doc( $status );
		}
		$this->assertSame(
			array(
				'published' => 3,
				'drafts'    => 3,
				'members'   => 2,
				'expired'   => 0,
			),
			Status::counts()
		);
	}

	public function test_only_a_draft_is_green_with_zeros() {
		$this->doc( 'draft' );
		$this->assertSame(
			array(
				'colour' => 'green',
				'text'   => '0 documents published. 0 downloads counted.',
			),
			Status::header()
		);
	}

	public function test_published_documents_and_downloads() {
		$this->doc( 'publish', 3 );
		$this->doc( 'publish', 4 );
		$this->assertSame( '2 documents published. 7 downloads counted.', Status::header()['text'] );
	}

	public function test_only_a_trashed_document_is_grey() {
		$this->doc( 'trash' );
		$header = Status::header();
		$this->assertSame( 'grey', $header['colour'] );
		$this->assertSame( 'No documents yet. Add one, or add several files at once.', $header['text'] );
	}

	public function test_unreadable_table_leaves_out_downloads() {
		$this->doc( 'publish' );
		$GLOBALS['wpdb']->query( 'DROP TABLE ' . Versions::table() ); // phpcs:ignore WordPress.DB
		$header = Status::header();
		$this->assertSame( 'green', $header['colour'] );
		$this->assertSame( '1 document published.', $header['text'] );
	}

	public function test_missing_list_adds_once_and_stops_at_fifty() {
		$this->assertTrue( Status::add_missing( 1 ) );
		$this->assertFalse( Status::add_missing( 1 ) );
		$this->assertSame( '1', Status::missing_count_label() );
		for ( $i = 2; $i <= 50; $i++ ) {
			$this->assertTrue( Status::add_missing( $i ) );
		}
		$this->assertFalse( Status::add_missing( 51 ) );
		$this->assertSame( '50 or more', Status::missing_count_label() );
		Status::remove_missing( array( 1, 2 ) );
		$this->assertCount( 48, Status::missing() );
	}

	public function test_damaged_state_reads_as_defaults() {
		update_option( Status::OPTION, 'garbage' );
		$this->assertSame( \Performant\DocumentLibrary\Lifecycle::default_state(), Status::state() );
	}

	private function version_of( int $doc ): int {
		return (int) Versions::insert(
			array(
				'doc_id'      => $doc,
				'number'      => 1,
				'state'       => 'current',
				'stored_name' => 'm' . $doc,
			)
		);
	}

	/**
	 * A held clean-up reads as amber with its reason.
	 *
	 * @dataProvider held_reasons
	 * @param string $code   The reason code.
	 * @param string $reason The reason text.
	 */
	public function test_held_cleanup_is_amber_with_the_reason( string $code, string $reason ) {
		Status::update( array( 'cleanup_held' => array( 'reason' => $code, 'time' => 1700000000 ) ) ); // phpcs:ignore
		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$date = wp_date( get_option( 'date_format' ), 1700000000 );
		$this->assertSame( "The daily clean-up deleted nothing on $date: $reason. No file will be deleted until the table can be read and matches the documents again. Restore the plugin's table from a backup, or ask your host.", $header['text'] );
	}

	public function held_reasons(): array {
		return array(
			array( 'table_missing', "the plugin's table is missing" ),
			array( 'read_failed', "the plugin's table could not be read" ),
			array( 'table_untrusted', "the plugin's table has no current version for a document that had one" ),
			array( 'nonsense', "the plugin's table could not be read" ),
		);
	}

	public function test_missing_files_line_links_each_document_once() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$a = $this->doc();
		$b = $this->doc();
		Status::add_missing( $this->version_of( $a ) );
		Status::add_missing( $this->version_of( $b ) );
		$extra = (int) Versions::insert( array( 'doc_id' => $a, 'number' => 2, 'state' => 'removed', 'stored_name' => 'x' . $a ) ); // phpcs:ignore
		Status::add_missing( $extra );
		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertStringStartsWith( '3 files are missing from the documents folder.', $header['text'] );
		$this->assertCount( 2, $header['links'] );
		$this->assertStringContainsString( 'post=' . $a, $header['links'][0]['url'] );
	}

	public function test_fifty_missing_reads_fifty_or_more() {
		for ( $i = 1; $i <= 50; $i++ ) {
			Status::add_missing( $i );
		}
		$this->assertStringStartsWith( '50 or more files are missing', Status::header()['text'] );
	}

	public function test_cap_line() {
		$this->doc();
		// A closure, not a helper method: the filter is removed in finally, so a failing assertion cannot leak it into later tests.
		$one = static fn() => 1;
		add_filter( 'perfdocs_max_documents', $one );
		try {
			$header = Status::header();
		} finally {
			remove_filter( 'perfdocs_max_documents', $one );
		}
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertStringContainsString( '1 document is the limit. Trashed documents count until the trash is emptied.', $header['text'] );
		$this->assertStringContainsString( 'perfdocs_max_documents', $header['text'] );
	}

	public function test_held_beats_missing_and_red_beats_held() {
		Status::add_missing( 1 );
		Status::update( array( 'cleanup_held' => array( 'reason' => 'read_failed', 'time' => 1700000000 ) ) ); // phpcs:ignore
		$this->assertStringStartsWith( 'The daily clean-up', Status::header()['text'] );
		Status::update( array( 'table_error' => 'x' ) );
		$this->assertSame( 'red', Status::header()['colour'] );
	}

	public function test_screen_without_downloads_and_members_count() {
		$this->doc( 'draft' );
		$pub = $this->doc();
		delete_post_meta( $pub, '_perfdocs_access' );
		ob_start();
		Screen::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'No downloads counted yet.', $html );
		$this->assertStringContainsString( '1 published, 1 draft, 1 for logged-in users only.', $html );
		$this->assertStringContainsString( 'taxonomy=perfdocs_type', $html );
	}

	public function test_screen_with_many_documents_stays_within_budget() {
		global $wpdb;
		$ids = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$ids[] = $this->doc( 'publish', $i + 1 );
		}
		for ( $i = 0; $i < 10; $i++ ) {
			Status::add_missing( $this->version_of( $this->doc() ) );
		}
		wp_cache_flush();
		list( $ours, $html ) = $this->render_counting_ours();
		$this->assertLessThanOrEqual( 14, $ours );
		$this->assertStringContainsString( 'Counts are requests for a file', $html );
	}

	public function test_screen_costs_twelve_queries_or_fewer() {
		global $wpdb;
		$this->doc( 'publish', 2 );
		// An expired document, so the expired COUNT runs and its cost is inside the measured twelve.
		$expired = $this->doc( 'publish' );
		update_post_meta( $expired, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		list( $ours, $html ) = $this->render_counting_ours();
		$this->assertLessThanOrEqual( 12, $ours );
		$this->assertStringContainsString( 'Add document', $html );
	}

	/**
	 * Every query run during the render: SPEC §10 counts the term queries our call causes.
	 */
	private function render_counting_ours(): array {
		$ours   = 0;
		$filter = static function ( $sql ) use ( &$ours ) {
			++$ours;
			return $sql;
		};
		add_filter( 'query', $filter );
		ob_start();
		Screen::render();
		$html = ob_get_clean();
		remove_filter( 'query', $filter );
		return array( $ours, $html );
	}

	public function test_term_queries_do_not_grow_with_the_terms() {
		$this->doc( 'publish', 2 );
		wp_insert_term( 'Pumps', 'perfdocs_category' );
		wp_insert_term( 'Manual', 'perfdocs_type' );
		wp_cache_flush();
		list( $few ) = $this->render_counting_ours();
		for ( $i = 0; $i < 10; $i++ ) {
			wp_insert_term( "Cat $i", 'perfdocs_category' );
			wp_insert_term( "Type $i", 'perfdocs_type' );
		}
		wp_cache_flush();
		list( $many ) = $this->render_counting_ours();
		$this->assertSame( $few, $many );
	}

	public function test_counts_expired_only_for_published_documents() {
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		foreach ( array( 'publish', 'draft' ) as $status ) {
			$id = $this->doc( $status );
			update_post_meta( $id, DocumentType::META_EXPIRES, $yesterday );
		}
		$today = $this->doc( 'publish' );
		update_post_meta( $today, DocumentType::META_EXPIRES, Expiry::today() );
		$this->assertSame( 1, Status::counts()['expired'] );
	}
}
