<?php
/**
 * Covers uninstall (SPEC §14, Must never 4): everything goes unless "Keep data", per site; a failed read deletes nothing.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.WP.AlternativeFunctions -- the tests read the database and files directly on purpose.

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Core\Jobs;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Lifecycle;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * Lifecycle::uninstall() on the small fixture, plus a stranger's file, a notice and the scheduled job.
 */
class UninstallTest extends WP_UnitTestCase {

	const OPTIONS = array( 'perfdocs_db_version', 'perfdocs_state', 'perfdocs_keep_data', 'perfdocs_events', 'perfdocs_jobs' );

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_actions( 'switch_blog' );
		DocumentType::register();
		Versions::create_table();
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		Store::remove_all();
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		parent::tear_down();
	}

	/**
	 * The fixture on the current site, with everything uninstall must find.
	 */
	private function build(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		Lifecycle::set_up_site();
		$ids = perfdocs_fixture_small();
		// The v0.2 meta, on documents that have it.
		update_post_meta( $ids['valves_manual'], DocumentType::META_ROLE, 'editor' );
		update_post_meta( $ids['valves_manual'], DocumentType::META_ACCESS, 'roles' );
		update_post_meta( $ids['valves_spec_a'], DocumentType::META_EXPIRES, '2030-01-31' );
		\Performant\DocumentLibrary\ExtraDetails::write(
			$ids['valves_spec_b'],
			array(
				array(
					'name'  => 'Part number',
					'value' => 'AB-1234',
				),
			)
		);
		wp_insert_post(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'auto-draft',
				'post_title'  => 'Auto draft',
			)
		);
		file_put_contents( Store::dir() . '/notes.txt', 'someone else' );
		set_transient( 'perfdocs_notice_1', array( 'added' ), HOUR_IN_SECONDS );
		update_option( 'perfdocs_jobs', array( 'cleanup' => array() ), false );
		Events::record( 'test' );
		Jobs::schedule_daily( 'cleanup' );
	}

	/**
	 * Documents, rows, terms, files (name => SHA-256) and options, read straight from the database and disk.
	 *
	 * @return array<string, mixed>
	 */
	private function snapshot(): array {
		global $wpdb;
		$files = array();
		foreach ( (array) glob( Store::dir() . '/*' ) as $path ) {
			$files[ basename( (string) $path ) ] = hash_file( 'sha256', (string) $path );
		}
		$table   = Versions::table();
		$present = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		$options = array();
		foreach ( self::OPTIONS as $option ) {
			$options[ $option ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $option ) );
		}
		return array(
			'posts'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", DocumentType::POST_TYPE ) ),
			'meta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_perfdocs\\_%'" ),
			'terms'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy IN (%s, %s)", DocumentType::CATEGORY, DocumentType::TYPE ) ),
			'table'   => $present,
			'rows'    => $present ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) : 0,
			'folder'  => is_dir( Store::dir() ),
			'files'   => $files,
			'options' => $options,
			'notices' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%perfdocs\\_notice\\_%'" ),
		);
	}

	/**
	 * Assert the current site holds nothing of ours.
	 */
	private function assert_emptied(): void {
		$after = $this->snapshot();
		$this->assertSame( 0, $after['posts'], 'no document of any status' );
		$this->assertSame( 0, $after['meta'], 'no _perfdocs_ meta' );
		$this->assertSame( 0, $after['terms'], 'no term of either taxonomy' );
		$this->assertFalse( $after['table'], 'no versions table' );
		$this->assertFalse( $after['folder'], 'no store folder, notes.txt included' );
		$this->assertSame( array_fill_keys( self::OPTIONS, 0 ), $after['options'] );
		$this->assertSame( 0, $after['notices'], 'no perfdocs_notice_ transient' );
		$this->assertSame( 0, Jobs::next_run( 'cleanup' ) );
		global $wpdb;
		$this->assertSame( array(), $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%perfdocs%'" ), 'no option with our prefix' );
	}

	private function meta_count( string $key ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ) );
	}

	public function test_uninstall_deletes_everything() {
		$this->build();
		$before = $this->snapshot();
		$this->assertSame( 13, $before['posts'] );
		foreach ( array( DocumentType::META_ROLE, DocumentType::META_EXPIRES, DocumentType::META_EXTRA ) as $key ) {
			$this->assertSame( 1, $this->meta_count( $key ), $key . ' is in place before uninstall' );
		}
		$this->assertArrayHasKey( 'notes.txt', $before['files'] );
		$this->assertSame( 2, $before['notices'], 'the notice and its timeout' );
		$this->assertGreaterThan( 0, Jobs::next_run( 'cleanup' ) );

		Lifecycle::uninstall();

		$this->assert_emptied();
	}

	public function test_keep_data_keeps_the_library() {
		$this->build();
		update_option( 'perfdocs_keep_data', '1', false );
		$before = $this->snapshot();

		Lifecycle::uninstall();

		$after = $this->snapshot();
		$this->assertSame( $before['posts'], $after['posts'] );
		$this->assertGreaterThanOrEqual( 12, $after['posts'] );
		$this->assertSame( $before['meta'], $after['meta'] );
		foreach ( array( DocumentType::META_ROLE, DocumentType::META_EXPIRES, DocumentType::META_EXTRA ) as $key ) {
			$this->assertSame( 1, $this->meta_count( $key ), $key . ' is kept with Keep data' );
		}
		$this->assertSame( $before['terms'], $after['terms'] );
		$this->assertTrue( $after['table'] );
		$this->assertSame( $before['rows'], $after['rows'] );
		$this->assertSame( $before['files'], $after['files'], 'every file, SHA-256 unchanged' );
		$this->assertSame( 1, $after['options']['perfdocs_events'] );
		$this->assertSame( 1, $after['options']['perfdocs_db_version'] );
		$this->assertSame( 1, $after['options']['perfdocs_keep_data'] );
		$this->assertSame( 0, $after['options']['perfdocs_state'] );
		$this->assertSame( 0, $after['notices'] );
		$this->assertSame( 0, Jobs::next_run( 'cleanup' ) );
	}

	public function test_failed_keep_data_read_deletes_nothing() {
		$this->build();
		Events::clear();
		$before = $this->snapshot();
		add_filter(
			'query',
			static function ( $sql ) {
				return false !== strpos( $sql, 'SELECT option_value' ) && false !== strpos( $sql, "'perfdocs_keep_data'" )
					? 'SELECT option_value FROM no_such_table_perfdocs'
					: $sql;
			}
		);

		Lifecycle::uninstall();
		remove_all_filters( 'query' );

		$after = $this->snapshot();
		foreach ( array( 'posts', 'meta', 'terms', 'table', 'rows', 'folder', 'files', 'notices' ) as $key ) {
			$this->assertSame( $before[ $key ], $after[ $key ], $key . ' unchanged' );
		}
		$this->assertSame( 1, $after['options']['perfdocs_state'] );
		$this->assertGreaterThan( 0, Jobs::next_run( 'cleanup' ) );
		$failures = array_values(
			array_filter(
				Events::recent(),
				static function ( array $entry ): bool {
					return 'uninstall_read_failed' === ( $entry['code'] ?? '' );
				}
			)
		);
		$this->assertCount( 1, $failures );
		$this->assertSame( 'failure', $failures[0]['type'] );
	}

	/**
	 * Each site honours its own "Keep data"; sites are walked in blog_id order.
	 *
	 * @group ms-required
	 */
	public function test_each_site_honours_its_own_keep_data() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$emptied = self::factory()->blog->create();
		$kept    = self::factory()->blog->create();
		foreach ( array( $emptied, $kept ) as $site ) {
			switch_to_blog( $site );
			$this->build();
			restore_current_blog();
		}
		switch_to_blog( $kept );
		update_option( 'perfdocs_keep_data', '1', false );
		$before = $this->snapshot();
		restore_current_blog();

		$walked = array();
		add_action(
			'switch_blog',
			static function ( $new_blog, $prev_blog, $context = 'switch' ) use ( &$walked ) {
				if ( 'switch' === $context ) {
					$walked[] = (int) $new_blog;
				}
			},
			10,
			3
		);
		Lifecycle::uninstall();
		remove_all_actions( 'switch_blog' );

		$sorted = $walked;
		sort( $sorted );
		$this->assertSame( $sorted, $walked, 'sites walked in blog_id order' );
		$this->assertContains( $emptied, $walked );
		$this->assertContains( $kept, $walked );

		switch_to_blog( $emptied );
		$this->assert_emptied();
		restore_current_blog();

		switch_to_blog( $kept );
		$after = $this->snapshot();
		$this->assertSame( $before['posts'], $after['posts'] );
		$this->assertTrue( $after['table'] );
		$this->assertSame( $before['rows'], $after['rows'] );
		$this->assertSame( $before['files'], $after['files'] );
		$this->tear_down_site();
		restore_current_blog();
	}

	/**
	 * Clear the kept site, as tear_down() does for the main one.
	 */
	private function tear_down_site(): void {
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		Store::remove_all();
	}
}
