<?php
/**
 * Covers the clean-up job (SPEC F6 Background work, Must never 4 and 7).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Core\Jobs as Runner;
use Performant\DocumentLibrary\Jobs;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * Old, unnamed files go; everything else stays; a table that can't be trusted deletes nothing.
 */
class CleanupTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		perfdocs_lab_hooks( true );
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		perfdocs_fixture_clear();
		delete_option( 'perfdocs_jobs' );
		delete_option( 'perfdocs_lab' );
		delete_option( Status::OPTION );
		Events::clear();
		$this->wipe();
		Store::ensure();
		Jobs::register();
	}

	public function tear_down() {
		perfdocs_fixture_clear();
		delete_option( 'perfdocs_lab' );
		$this->wipe();
		Runner::unschedule( 'cleanup' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	private function wipe(): void {
		$dir = Store::dir();
		foreach ( is_dir( $dir ) ? glob( $dir . '/{,.}*', GLOB_BRACE ) : array() as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
	}

	private function old_file( string $name, int $hours = 25 ): string {
		$path = Store::dir() . '/' . $name;
		file_put_contents( $path, 'x' );
		touch( $path, time() - $hours * HOUR_IN_SECONDS );
		return $name;
	}

	private function bin(): string {
		return bin2hex( random_bytes( 16 ) ) . '.bin';
	}

	private function files(): array {
		return array_values( array_diff( scandir( Store::dir() ), array( '.', '..' ) ) );
	}

	public function test_deletes_only_old_unnamed_store_files() {
		$old   = $this->old_file( $this->bin() );
		$new   = $this->old_file( $this->bin(), 1 );
		$notes = $this->old_file( 'notes.txt' );
		$probe = $this->old_file( 'probe-' . bin2hex( random_bytes( 16 ) ) . '.txt' );
		unlink( Store::dir() . '/.htaccess' );

		Runner::run( 'cleanup' );

		$this->assertFileDoesNotExist( Store::dir() . '/' . $old );
		$this->assertFileDoesNotExist( Store::dir() . '/' . $probe );
		$this->assertFileExists( Store::dir() . '/' . $new );
		$this->assertFileExists( Store::dir() . '/' . $notes );
		$this->assertFileExists( Store::dir() . '/.htaccess' );
		$this->assertFileExists( Store::dir() . '/index.php' );
		$this->assertSame( array(), Status::state()['cleanup_held'] );
	}

	public function test_a_file_a_row_names_is_kept() {
		$doc  = self::factory()->post->create( array( 'post_type' => 'perfdocs_doc' ) );
		$name = $this->old_file( $this->bin() );
		Versions::insert(
			array(
				'doc_id'      => $doc,
				'number'      => 1,
				'state'       => 'current',
				'stored_name' => $name,
				'file_name'   => 'a.pdf',
				'ext'         => 'pdf',
				'mime'        => 'application/pdf',
				'size'        => 1,
				'date'        => '2026-01-01',
			)
		);
		Runner::run( 'cleanup' );
		$this->assertFileExists( Store::dir() . '/' . $name );
	}

	/**
	 * The three ways a read can leave the table untrusted.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function held_cases(): array {
		return array(
			'table missing'   => array( 'drop', 'table_missing' ),
			'read failed'     => array( 'fail', 'read_failed' ),
			'table untrusted' => array( 'empty', 'table_untrusted' ),
		);
	}

	/**
	 * A held run deletes nothing and says why.
	 *
	 * @dataProvider held_cases
	 * @param string $how  drop, fail or empty.
	 * @param string $code The reason code expected.
	 */
	public function test_a_table_that_cannot_be_trusted_deletes_nothing( string $how, string $code ) {
		global $wpdb;
		perfdocs_fixture_small();
		$unnamed = array( $this->old_file( $this->bin() ), $this->old_file( $this->bin() ), $this->old_file( $this->bin() ) );
		if ( 'drop' === $how ) {
			$wpdb->query( 'DROP TABLE ' . Versions::table() ); // phpcs:ignore WordPress.DB
		} elseif ( 'empty' === $how ) {
			$wpdb->query( 'DELETE FROM ' . Versions::table() ); // phpcs:ignore WordPress.DB
		} else {
			update_option( 'perfdocs_lab', array( 'fail_query' => 'IN (' ), false );
		}
		$before = $this->files();

		Runner::run( 'cleanup' );

		$this->assertSame( $before, $this->files() );
		$failures = array_filter(
			Events::recent(),
			static function ( $e ) {
				return 'failure' === $e['type'];
			}
		);
		$this->assertCount( 1, $failures );
		$this->assertSame( $code, array_values( $failures )[0]['code'] );
		$this->assertSame( $code, Status::state()['cleanup_held']['reason'] );
		foreach ( $unnamed as $name ) {
			$this->assertFileExists( Store::dir() . '/' . $name );
		}
	}

	public function test_a_run_after_a_hold_clears_it_and_deletes_only_the_unnamed() {
		perfdocs_fixture_small();
		$unnamed = array( $this->old_file( $this->bin() ), $this->old_file( $this->bin() ), $this->old_file( $this->bin() ) );
		$kept    = array_diff( $this->files(), array( 'index.php', '.htaccess' ), $unnamed );
		update_option( 'perfdocs_lab', array( 'fail_query' => 'IN (' ), false );
		Runner::run( 'cleanup' );
		$this->assertNotEmpty( Status::state()['cleanup_held'] );

		delete_option( 'perfdocs_lab' );
		Runner::run( 'cleanup' );

		$this->assertSame( array(), Status::state()['cleanup_held'] );
		foreach ( $unnamed as $name ) {
			$this->assertFileDoesNotExist( Store::dir() . '/' . $name );
		}
		foreach ( $kept as $name ) {
			$this->assertFileExists( Store::dir() . '/' . $name );
		}
	}

	public function test_fixture_files_are_untouched() {
		perfdocs_fixture_small();
		$sums = array();
		foreach ( $this->files() as $name ) {
			$sums[ $name ] = hash_file( 'sha256', Store::dir() . '/' . $name );
			touch( Store::dir() . '/' . $name, time() - 48 * HOUR_IN_SECONDS );
		}
		Runner::run( 'cleanup' );
		foreach ( $sums as $name => $sum ) {
			$this->assertSame( $sum, hash_file( 'sha256', Store::dir() . '/' . $name ) );
		}
	}

	public function test_batches_of_500_finish_over_three_runs() {
		for ( $i = 0; $i < 1200; $i++ ) {
			$this->old_file( sprintf( '%032x.bin', $i ) );
		}
		$count = static function () {
			return count( glob( Store::dir() . '/*.bin' ) );
		};
		Runner::run( 'cleanup' );
		$this->assertSame( 700, $count() );
		$this->assertNotFalse( wp_next_scheduled( 'perfdocs_job_cleanup', array( 'continue' ) ) );
		Runner::run( 'cleanup' );
		Runner::run( 'cleanup' );
		$this->assertSame( 0, $count() );
		$this->assertSame( array(), Status::state()['cleanup_held'] );
	}
}
