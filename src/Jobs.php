<?php
/**
 * The clean-up job's definition on the job runner (SPEC F6 Background work).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Error;

/**
 * Deletes unnamed, old files in the store, and only when the table can be trusted.
 * No stored name is printed or logged: events hold the job, a count and a reason code.
 */
class Jobs {

	const BATCH = 500;

	/**
	 * Register the job.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	/**
	 * Register the cleanup job with the runner.
	 */
	public static function register(): void {
		Core\Jobs::register(
			'cleanup',
			array(
				'batch'      => self::BATCH,
				'time_limit' => 20,
				'callback'   => array( self::class, 'cleanup_batch' ),
			)
		);
	}

	/**
	 * One batch of the clean-up.
	 *
	 * @param array<string, mixed> $progress Cursor and removed count so far.
	 * @param int                  $batch    Files per batch.
	 * @param float                $deadline microtime() to stop at.
	 * @return array<string, mixed>
	 */
	public static function cleanup_batch( array $progress, int $batch, float $deadline ): array {
		Store::ensure();
		$held = self::held_reason();
		if ( null !== $held ) {
			return self::hold( $held );
		}

		$cursor  = (string) ( $progress['cursor'] ?? '' );
		$removed = (int) ( $progress['removed'] ?? 0 );
		$names   = Store::candidates( $cursor, $batch );
		$named   = Versions::named( $names );
		if ( is_wp_error( $named ) ) {
			return self::hold( 'read_failed' );
		}

		$done = count( $names ) < $batch;
		foreach ( $names as $name ) {
			if ( microtime( true ) >= $deadline ) {
				$done = false;
				break;
			}
			$cursor = $name;
			if ( ! in_array( $name, $named, true ) && Store::delete( $name ) ) {
				++$removed;
			}
		}

		if ( ! $done ) {
			return array(
				'cursor'  => $cursor,
				'removed' => $removed,
				'done'    => false,
			);
		}
		Core\Events::record( 'cleanup', array( 'removed' => $removed ) );
		Status::update( array( 'cleanup_held' => array() ) );
		return array( 'done' => true );
	}

	/**
	 * Why the run must stop before deleting anything, or null.
	 */
	private static function held_reason(): ?string {
		if ( ! Versions::exists() ) {
			return 'table_missing';
		}
		$untrusted = Versions::untrusted_document();
		if ( $untrusted instanceof WP_Error ) {
			return 'read_failed';
		}
		return $untrusted > 0 ? 'table_untrusted' : null;
	}

	/**
	 * Stop at once: record one failure and the held state; the next daily run tries again.
	 *
	 * @param string $reason Our reason code.
	 * @return array<string, mixed>
	 */
	private static function hold( string $reason ): array {
		Core\Events::failure( $reason, array( 'job' => 'cleanup' ) );
		Status::update(
			array(
				'cleanup_held' => array(
					'reason' => $reason,
					'time'   => time(),
				),
			)
		);
		return array( 'done' => true );
	}
}
