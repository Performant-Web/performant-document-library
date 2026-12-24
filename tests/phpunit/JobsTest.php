<?php
/**
 * Covers Core\Jobs: the job runner (CORE C5, SPEC F6).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Core\Jobs;
use WP_UnitTestCase;

/**
 * Batches, lock, scheduling and failure on the WP-Cron path.
 */
class JobsTest extends WP_UnitTestCase {

	const HOOK = 'perfdocs_job_count';

	/**
	 * Calls the test callback has seen.
	 *
	 * @var int
	 */
	public $calls = 0;

	public function set_up() {
		parent::set_up();
		delete_option( 'perfdocs_jobs' );
		delete_option( 'perfdocs_events' );
		Jobs::unschedule( 'count' );
		$this->calls = 0;
	}

	private function state( array $progress, int $lock ): array {
		return array(
			'count' => array(
				'progress' => $progress,
				'lock'     => $lock,
			),
		);
	}

	private function register( ?callable $callback = null ): void {
		Jobs::register(
			'count',
			array(
				'batch'      => 2,
				'time_limit' => 10,
				'callback'   => $callback ?? function ( array $progress, int $batch ): array {
					++$this->calls;
					$next = (int) ( $progress['next'] ?? 0 ) + $batch;
					return array(
						'next' => $next,
						'done' => $next >= 5,
					);
				},
			)
		);
	}

	public function test_a_run_resumes_until_done() {
		$this->register();

		Jobs::run( 'count' );
		$this->assertSame( 2, get_option( 'perfdocs_jobs' )['count']['progress']['next'] );
		$this->assertNotFalse( wp_next_scheduled( self::HOOK, array( 'continue' ) ) );

		Jobs::run( 'count' );
		Jobs::run( 'count' );

		$this->assertSame( 3, $this->calls );
		$this->assertArrayNotHasKey( 'count', get_option( 'perfdocs_jobs' ) );
		wp_clear_scheduled_hook( self::HOOK, array( 'continue' ) );
		Jobs::run( 'count' );
		$this->assertSame( 4, $this->calls, 'A new run starts afresh.' );
	}

	public function test_the_last_batch_queues_no_follow_up() {
		$this->register();
		update_option( 'perfdocs_jobs', $this->state( array( 'next' => 4 ), 0 ), false );

		Jobs::run( 'count' );

		$this->assertFalse( wp_next_scheduled( self::HOOK, array( 'continue' ) ) );
		$this->assertArrayNotHasKey( 'count', get_option( 'perfdocs_jobs' ) );
	}

	public function test_schedule_daily_is_idempotent_and_unschedule_clears_both() {
		$this->register();
		Jobs::schedule_daily( 'count' );
		Jobs::schedule_daily( 'count' );
		wp_schedule_single_event( time(), self::HOOK, array( 'continue' ) );

		$found = 0;
		foreach ( _get_cron_array() as $events ) {
			$found += isset( $events[ self::HOOK ] ) ? count( $events[ self::HOOK ] ) : 0;
		}
		$this->assertSame( 2, $found, 'One daily event and one follow-up.' );
		$this->assertGreaterThan( 0, Jobs::next_run( 'count' ) );

		Jobs::unschedule( 'count' );

		foreach ( _get_cron_array() as $events ) {
			$this->assertArrayNotHasKey( self::HOOK, $events );
		}
		$this->assertSame( 0, Jobs::next_run( 'count' ) );
	}

	public function test_a_fresh_lock_blocks_and_an_old_one_does_not() {
		$this->register();
		update_option( 'perfdocs_jobs', $this->state( array(), time() - 1 ), false );
		Jobs::run( 'count' );
		$this->assertSame( 0, $this->calls );

		update_option( 'perfdocs_jobs', $this->state( array(), time() - 31 ), false );
		Jobs::run( 'count' );
		$this->assertSame( 1, $this->calls );
	}

	public function test_a_throwing_callback_is_logged_and_keeps_progress() {
		$this->register(
			static function () {
				throw new \RuntimeException( '/var/www/secret.pdf' );
			}
		);
		update_option( 'perfdocs_jobs', $this->state( array( 'next' => 2 ), 0 ), false );

		Jobs::run( 'count' );

		$entry = Events::recent( 5 )[0];
		$this->assertSame( 'job_failed', $entry['code'] );
		$this->assertSame( array( 'job' => 'count' ), $entry['context'] );
		$stored = get_option( 'perfdocs_jobs' )['count'];
		$this->assertSame( 0, $stored['lock'] );
		$this->assertSame( array( 'next' => 2 ), $stored['progress'] );
		$this->assertFalse( wp_next_scheduled( self::HOOK, array( 'continue' ) ) );
	}

	public function test_the_option_is_not_autoloaded() {
		$this->register();
		Jobs::run( 'count' );

		$this->assertNotFalse( get_option( 'perfdocs_jobs' ) );
		$this->assertArrayNotHasKey( 'perfdocs_jobs', wp_load_alloptions( true ) );
	}

	/**
	 * WP-Cron refuses a single event that duplicates one due within 10 minutes, so each follow-up
	 * must be queued after wp-cron.php has removed the event that is running.
	 */
	public function test_back_to_back_wp_cron_follow_ups_reach_done() {
		$this->register();

		Jobs::run( 'count' );
		$this->assertSame( 1, $this->follow_ups(), 'One follow-up after the first batch.' );
		$this->fire_wp_cron_follow_up();

		$this->assertSame( 1, $this->follow_ups(), 'One follow-up after the second batch.' );
		$this->fire_wp_cron_follow_up();

		$this->assertSame( 0, $this->follow_ups(), 'No follow-up after the last batch.' );
		$this->assertSame( 3, $this->calls );
		$this->assertArrayNotHasKey( 'count', get_option( 'perfdocs_jobs' ) );
	}

	/**
	 * Count the queued runs of the job's hook. No daily event is scheduled in these tests.
	 */
	private function follow_ups(): int {
		$count = 0;
		foreach ( _get_cron_array() as $events ) {
			$count += isset( $events[ self::HOOK ] ) ? count( $events[ self::HOOK ] ) : 0;
		}
		return $count;
	}

	/**
	 * Run the due follow-up the way wp-cron.php does: unschedule it first, then fire the hook.
	 */
	private function fire_wp_cron_follow_up(): void {
		$timestamp = wp_next_scheduled( self::HOOK, array( 'continue' ) );
		$this->assertNotFalse( $timestamp, 'A follow-up is due.' );
		wp_unschedule_event( $timestamp, self::HOOK, array( 'continue' ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the job's own hook, fired as wp-cron.php does.
		do_action_ref_array( self::HOOK, array( 'continue' ) );
	}

	/**
	 * The Action Scheduler path.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_follow_up_goes_to_action_scheduler_when_loaded() {
		$GLOBALS['perfdocs_as_calls'] = array();
		require_once __DIR__ . '/fixtures/action-scheduler-stubs.php';
		$this->register();

		Jobs::run( 'count' );

		$this->assertSame( array( array( self::HOOK, array( 'continue' ), 'perfdocs' ) ), $GLOBALS['perfdocs_as_calls'] );
		$this->assertFalse( wp_next_scheduled( self::HOOK, array( 'continue' ) ) );
		$this->assertSame( 'action-scheduler', Jobs::runner() );
	}
}
