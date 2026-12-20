<?php
/**
 * Covers Core\Events: the event log (CORE C6, SPEC §9 and F6).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Core\Events;
use WP_UnitTestCase;

/**
 * Entries are kept in one option, newest first on read, pruned on write.
 */
class EventsTest extends WP_UnitTestCase {

	const OPTION = 'perfdocs_events';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
	}

	public function test_failure_is_recent_first_with_its_code_and_context() {
		$context = array(
			'document' => 12,
			'version'  => 3,
		);
		Events::failure( 'file_missing', $context );

		$first = Events::recent( 20 )[0];
		$this->assertSame( 'failure', $first['type'] );
		$this->assertSame( 'file_missing', $first['code'] );
		$this->assertSame( $context, $first['context'] );
	}

	public function test_entries_are_newest_first_by_time() {
		$now = time();
		update_option(
			self::OPTION,
			array(
				$this->entry( $now - 100, 'a' ),
				$this->entry( $now - 50, 'b' ),
				$this->entry( $now - 75, 'c' ),
			),
			false
		);

		Events::failure( 'x' );

		$this->assertSame( array( 'x', 'b', 'c', 'a' ), array_column( Events::recent( 20 ), 'code' ) );
	}

	public function test_an_entry_31_days_old_is_gone_after_the_next_write_and_29_days_old_stays() {
		$now = time();
		update_option(
			self::OPTION,
			array(
				$this->entry( $now - 31 * DAY_IN_SECONDS, 'too_old' ),
				$this->entry( $now - 29 * DAY_IN_SECONDS, 'kept' ),
			),
			false
		);

		Events::failure( 'insert_failed' );

		$codes = array_column( Events::recent( 20 ), 'code' );
		$this->assertNotContains( 'too_old', $codes );
		$this->assertContains( 'kept', $codes );
	}

	public function test_after_1005_writes_exactly_the_newest_1000_remain() {
		for ( $i = 0; $i < 1005; $i++ ) {
			Events::record( 'event', array( 'n' => $i ) );
		}

		$numbers = array_map(
			static function ( array $entry ): int {
				return $entry['context']['n'];
			},
			Events::recent( 2000 )
		);
		$this->assertSame( range( 1004, 5 ), $numbers );
	}

	public function test_a_context_value_that_is_free_text_or_a_name_or_a_path_is_dropped() {
		Events::failure(
			'move_failed',
			array(
				'name'   => 'Series A pump',
				'file'   => '0123456789abcdef0123456789abcdef.bin',
				'path'   => '/var/www/x',
				'raw'    => "Table 'x' doesn't exist",
				'host'   => 'example.com',
				'reason' => 'table_missing',
				'count'  => 42,
			)
		);

		$this->assertSame(
			array(
				'name'   => 'dropped',
				'file'   => 'dropped',
				'path'   => 'dropped',
				'raw'    => 'dropped',
				'host'   => 'example.com',
				'reason' => 'table_missing',
				'count'  => 42,
			),
			Events::recent( 1 )[0]['context']
		);
	}

	public function test_a_raw_message_given_as_the_code_is_stored_as_dropped() {
		Events::failure( "Table 'x' doesn't exist" );

		$this->assertSame( 'dropped', Events::recent( 1 )[0]['code'] );
	}

	public function test_the_option_is_not_autoloaded() {
		Events::failure( 'file_missing' );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the autoload flag, which the options API does not expose.
		$autoload = $wpdb->get_var(
			$wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", self::OPTION )
		);
		// WordPress 6.6+ stores 'off' for a non-autoloaded option; older versions store 'no'.
		$this->assertContains( $autoload, array( 'off', 'no' ) );
		$this->assertArrayNotHasKey( self::OPTION, wp_load_alloptions() );
	}

	public function test_clear_removes_every_entry() {
		Events::failure( 'file_missing' );
		Events::clear();

		$this->assertSame( array(), Events::recent( 20 ) );
	}

	/**
	 * A stored entry with the given time and code, as Events writes them.
	 *
	 * @param int    $time Unix seconds.
	 * @param string $code The reason code.
	 * @return array
	 */
	private function entry( int $time, string $code ): array {
		return array(
			'time'    => $time,
			'type'    => 'failure',
			'code'    => $code,
			'context' => array(),
		);
	}
}
