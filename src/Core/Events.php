<?php
/**
 * The event log (CORE C6): failures and events, with ids and our own reason codes only.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Core;

/**
 * Keeps 30 days of entries, at most 1,000, in one option that is not autoloaded.
 *
 * What a context may hold is decided here, not by each caller: a title, a file name, a stored
 * name, a raw database or PHP message or a URL path is replaced with "dropped" (SPEC F6, Must never 1).
 */
final class Events {

	private const OPTION       = 'perfdocs_events';
	private const MAX_AGE      = 2592000; // 30 days, in seconds.
	private const MAX_ENTRIES  = 1000;
	private const DROPPED      = 'dropped';
	private const TEXT_PATTERN = '/^[a-z0-9_.:-]{1,100}$/D';
	private const HEX_RUN      = '/[0-9a-fA-F]{32}/';
	private const KEY_PATTERN  = '/^[a-z_]+$/D';

	/**
	 * Log an event that is not a failure.
	 *
	 * @param string                    $type    What happened, for example "event".
	 * @param array<string, int|string> $context Ids and numbers, and our own reason codes.
	 */
	public static function record( string $type, array $context = array() ): void {
		self::write( $type, '', $context );
	}

	/**
	 * Log a failure under one of our reason codes.
	 *
	 * @param string                    $code    Our reason code, for example "file_missing".
	 * @param array<string, int|string> $context Ids and numbers.
	 */
	public static function failure( string $code, array $context = array() ): void {
		self::write( 'failure', $code, $context );
	}

	/**
	 * The newest entries first.
	 *
	 * @param int $limit How many to return at most.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 20 ): array {
		$entries = array_reverse( self::sorted( self::load() ) );

		return array_slice( $entries, 0, max( 0, $limit ) );
	}

	/**
	 * Remove every entry.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Append one entry, prune the log and save it. A failed save is ignored: logging must never break the request that logs.
	 *
	 * @param string               $type    The entry's type.
	 * @param string               $code    The reason code, or an empty string.
	 * @param array<string, mixed> $context The entry's context, cleaned before it is stored.
	 */
	private static function write( string $type, string $code, array $context ): void {
		$now     = time();
		$entries = self::load();

		$entries[] = array(
			'time'    => $now,
			'type'    => self::text( $type ),
			'code'    => '' === $code ? '' : self::text( $code ),
			'context' => self::clean_context( $context ),
		);
		$entries   = self::prune( $entries, $now );

		if ( ! add_option( self::OPTION, $entries, '', false ) ) {
			update_option( self::OPTION, $entries, false );
		}
	}

	/**
	 * The stored entries, or none when the option holds something else.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function load(): array {
		$entries = get_option( self::OPTION, array() );

		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Drop entries older than 30 days, then the oldest until at most 1,000 remain.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries in the order they were written.
	 * @param int                              $now     The current time, in Unix seconds.
	 * @return array<int, array<string, mixed>>
	 */
	private static function prune( array $entries, int $now ): array {
		$fresh = array_filter(
			$entries,
			static function ( array $entry ) use ( $now ): bool {
				return $now - (int) $entry['time'] <= self::MAX_AGE;
			}
		);

		return array_slice( self::sorted( array_values( $fresh ) ), -self::MAX_ENTRIES );
	}

	/**
	 * Entries oldest first by time; equal times keep the order they were written in.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sorted( array $entries ): array {
		usort(
			$entries,
			static function ( array $a, array $b ): int {
				return (int) $a['time'] <=> (int) $b['time'];
			}
		);

		return $entries;
	}

	/**
	 * Keep only the keys and values that may be stored; a value that may not be stored becomes "dropped".
	 *
	 * @param array<array-key, mixed> $context The caller's context.
	 * @return array<string, int|string>
	 */
	private static function clean_context( array $context ): array {
		$clean = array();
		foreach ( $context as $key => $value ) {
			if ( ! is_string( $key ) || 1 !== preg_match( self::KEY_PATTERN, $key ) ) {
				continue;
			}
			$clean[ $key ] = is_int( $value ) ? $value : self::text( $value );
		}

		return $clean;
	}

	/**
	 * A short, plain string (our codes, ids and host names), or "dropped".
	 *
	 * @param mixed $value The value.
	 * @return string
	 */
	private static function text( $value ): string {
		if ( ! is_string( $value ) || 1 !== preg_match( self::TEXT_PATTERN, $value ) || 1 === preg_match( self::HEX_RUN, $value ) ) {
			return self::DROPPED;
		}

		return $value;
	}
}
