<?php
/**
 * Covers Status and the screen's cost (SPEC F6).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Admin\Screen;
use Performant\DocumentLibrary\DocumentType;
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

	public function test_screen_costs_twelve_queries_or_fewer() {
		global $wpdb;
		$this->doc( 'publish', 2 );
		$before = $wpdb->num_queries;
		ob_start();
		Screen::render();
		$html = ob_get_clean();
		$this->assertLessThanOrEqual( 12, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'Add document', $html );
	}
}
