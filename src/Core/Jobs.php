<?php
/**
 * The job runner (CORE C5): batched, resumable, time-limited background jobs.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Core;

/**
 * The daily trigger is always one WP-Cron event, so it survives the removal of Action Scheduler's
 * host plugin. The follow-up batches of an unfinished run go to Action Scheduler when it is loaded
 * and to WP-Cron single events otherwise. State is one option that is not autoloaded.
 */
final class Jobs {

	private const OPTION   = 'perfdocs_jobs';
	private const GROUP    = 'perfdocs';
	private const CONTINUE = 'continue';

	/**
	 * The registered jobs, by name.
	 *
	 * @var array<string, array{batch:int, time_limit:int, callback:callable}>
	 */
	private static array $jobs = array();

	/**
	 * Register a job. No query is made and no option is read.
	 *
	 * @param string               $name Job name, for example "cleanup".
	 * @param array<string, mixed> $args batch (int), time_limit (seconds) and callback (callable).
	 */
	public static function register( string $name, array $args ): void {
		self::$jobs[ $name ] = array(
			'batch'      => max( 1, (int) ( $args['batch'] ?? 1 ) ),
			'time_limit' => max( 1, (int) ( $args['time_limit'] ?? 20 ) ),
			'callback'   => $args['callback'],
		);

		add_action(
			self::hook( $name ),
			static function () use ( $name ): void {
				self::run( $name );
			}
		);
	}

	/**
	 * The action hook a job runs on.
	 *
	 * @param string $name Job name.
	 */
	public static function hook( string $name ): string {
		return 'perfdocs_job_' . $name;
	}

	/**
	 * Schedule the daily event once; safe to call any number of times.
	 *
	 * @param string $name Job name.
	 */
	public static function schedule_daily( string $name ): void {
		$hook = self::hook( $name );
		if ( false === wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
		}
	}

	/**
	 * Remove every scheduled run of a job and its saved progress.
	 *
	 * @param string $name Job name.
	 */
	public static function unschedule( string $name ): void {
		$hook = self::hook( $name );
		wp_clear_scheduled_hook( $hook );
		wp_clear_scheduled_hook( $hook, array( self::CONTINUE ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), self::GROUP );
			as_unschedule_all_actions( $hook, array( self::CONTINUE ), self::GROUP );
		}

		$state = self::state();
		unset( $state[ $name ] );
		self::save( $state );
	}

	/**
	 * Run one batch of a job.
	 *
	 * @param string $name Job name.
	 */
	public static function run( string $name ): void {
		if ( ! isset( self::$jobs[ $name ] ) ) {
			return;
		}
		$job   = self::$jobs[ $name ];
		$state = self::state();
		$entry = $state[ $name ] ?? array();
		$lock  = (int) ( $entry['lock'] ?? 0 );

		// A run blocked by the lock queues no follow-up: the next daily event resumes the job.
		if ( time() - $lock < 3 * $job['time_limit'] ) {
			return;
		}

		$progress = is_array( $entry['progress'] ?? null ) ? $entry['progress'] : array();
		$this_run = array(
			'progress' => $progress,
			'lock'     => time(),
		);
		self::store( $name, $this_run );

		$failed = false;
		$result = array();
		try {
			$result = (array) call_user_func( $job['callback'], $progress, $job['batch'], microtime( true ) + $job['time_limit'] );
		} catch ( \Throwable $e ) {
			$failed = true;
			Events::failure( 'job_failed', array( 'job' => $name ) );
		} finally {
			self::finish( $name, $progress, $result, $failed );
		}

		if ( ! $failed && empty( $result['done'] ) ) {
			self::queue_follow_up( self::hook( $name ) );
		}
	}

	/**
	 * Which runner takes the follow-up batches: "action-scheduler" or "wp-cron".
	 */
	public static function runner(): string {
		return function_exists( 'as_enqueue_async_action' ) ? 'action-scheduler' : 'wp-cron';
	}

	/**
	 * When the daily event next runs, or 0 when none is scheduled.
	 *
	 * @param string $name Job name.
	 */
	public static function next_run( string $name ): int {
		return (int) wp_next_scheduled( self::hook( $name ) );
	}

	/**
	 * Release the lock and keep or drop the progress.
	 *
	 * @param string               $name     Job name.
	 * @param array<string, mixed> $progress Progress before the batch.
	 * @param array<string, mixed> $result   What the callback returned.
	 * @param bool                 $failed   Whether the callback threw.
	 */
	private static function finish( string $name, array $progress, array $result, bool $failed ): void {
		if ( ! $failed && ! empty( $result['done'] ) ) {
			$state = self::state();
			unset( $state[ $name ] );
			self::save( $state );
			return;
		}

		self::store(
			$name,
			array(
				'progress' => $failed ? $progress : $result,
				'lock'     => 0,
			)
		);
	}

	/**
	 * Queue the next batch.
	 *
	 * @param string $hook The job's hook.
	 */
	private static function queue_follow_up( string $hook ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $hook, array( self::CONTINUE ), self::GROUP );
			return;
		}
		wp_schedule_single_event( time(), $hook, array( self::CONTINUE ) );
	}

	/**
	 * Save one job's entry.
	 *
	 * @param string               $name  Job name.
	 * @param array<string, mixed> $entry Its progress and lock.
	 */
	private static function store( string $name, array $entry ): void {
		$state          = self::state();
		$state[ $name ] = $entry;
		self::save( $state );
	}

	/**
	 * Save the whole state, not autoloaded.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * The stored state.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function state(): array {
		$state = get_option( self::OPTION, array() );

		return is_array( $state ) ? $state : array();
	}
}
