<?php
/**
 * Covers Counter (SPEC F2 Counting).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Counter;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Whether to count, and the count.
 */
class CounterTest extends WP_UnitTestCase {

	const BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0';

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	public function test_a_browser_get_counts() {
		$this->assertTrue( Counter::should_count( 'GET', false, self::BROWSER, 1, 1 ) );
	}

	/**
	 * Each of these requests is left out of the count.
	 *
	 * @dataProvider not_counted
	 *
	 * @param string $method  Request method.
	 * @param bool   $manager Whether a manager asks.
	 * @param string $agent   User agent.
	 */
	public function test_these_do_not_count( string $method, bool $manager, string $agent ) {
		$this->assertFalse( Counter::should_count( $method, $manager, $agent, 1, 1 ) );
	}

	public function not_counted(): array {
		return array(
			'head'      => array( 'HEAD', false, self::BROWSER ),
			'manager'   => array( 'GET', true, self::BROWSER ),
			'empty'     => array( 'GET', false, '' ),
			'googlebot' => array( 'GET', false, 'Mozilla/5.0 (compatible; Googlebot/2.1)' ),
			'slurp'     => array( 'GET', false, 'Slurp' ),
			'crawler'   => array( 'GET', false, 'My CRAWLer' ),
			'spider'    => array( 'GET', false, 'SpiderMan' ),
		);
	}

	public function test_the_filter_can_stop_counting() {
		add_filter( 'perfdocs_count_download', '__return_false' );
		$this->assertFalse( Counter::should_count( 'GET', false, self::BROWSER, 1, 1 ) );
	}

	public function test_count_is_one_update_and_only_downloads_change() {
		$a = Versions::insert( array( 'doc_id' => 7, 'number' => 1, 'state' => 'current' ) ); // phpcs:ignore
		$b = Versions::insert( array( 'doc_id' => 7, 'number' => 2, 'state' => 'superseded' ) ); // phpcs:ignore
		$fired = 0;
		add_action(
			'perfdocs_downloaded',
			function () use ( &$fired ) {
				++$fired;
			}
		);
		$before  = (array) Versions::get( $a );
		$options = $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options}" ); // phpcs:ignore WordPress.DB
		$queries = $GLOBALS['wpdb']->num_queries;
		Counter::count( 7, $a );
		$this->assertSame( $queries + 1, $GLOBALS['wpdb']->num_queries );
		$this->assertSame( 1, $fired );
		for ( $i = 0; $i < 4; $i++ ) {
			Counter::count( 7, $a );
		}
		$after = (array) Versions::get( $a );
		$this->assertSame( 5, (int) $after['downloads'] );
		unset( $before['downloads'], $after['downloads'] );
		$this->assertSame( $before, $after );
		$this->assertSame( 0, (int) ( (array) Versions::get( $b ) )['downloads'] );
		$this->assertSame( $options, $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options}" ) ); // phpcs:ignore WordPress.DB
	}

	public function test_a_range_counts_only_from_byte_zero() {
		$this->assertTrue( Counter::range_counts( null, 1000 ) );
		$this->assertTrue( Counter::range_counts( array( 0, 99 ), 1000 ) );
		$this->assertFalse( Counter::range_counts( array( 500, 999 ), 1000 ) );
	}
}
