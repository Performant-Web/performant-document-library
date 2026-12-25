<?php
/**
 * Whether a download is counted, and the count (SPEC F2 Counting).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * Nothing about the visitor is kept: the user agent is read and thrown away (Must never 3).
 */
class Counter {

	const ROBOT_WORDS = array( 'bot', 'crawl', 'spider', 'slurp' );

	/**
	 * Whether this request counts as a download.
	 *
	 * @param string $method     Request method.
	 * @param bool   $is_manager Whether the requester is a manager.
	 * @param string $user_agent The User-Agent header.
	 * @param int    $doc_id     Document ID.
	 * @param int    $version_id Version ID.
	 */
	public static function should_count( string $method, bool $is_manager, string $user_agent, int $doc_id, int $version_id ): bool {
		if ( 'HEAD' === strtoupper( $method ) || $is_manager || '' === trim( $user_agent ) ) {
			return false;
		}
		foreach ( self::ROBOT_WORDS as $word ) {
			if ( false !== stripos( $user_agent, $word ) ) {
				return false;
			}
		}
		return (bool) apply_filters( 'perfdocs_count_download', true, $doc_id, $version_id );
	}

	/**
	 * Whether a range request is the start of a download: no range, or one that starts at byte 0 (F12).
	 *
	 * @param array<int,int>|null $range [start, end], or null for the whole file.
	 * @param int                 $size  The file's size.
	 */
	public static function range_counts( ?array $range, int $size ): bool {
		unset( $size ); // Part of the rule's signature; a suffix reaching byte 0 is already [0, end].
		return null === $range || ( isset( $range[0] ) && 0 === $range[0] );
	}

	/**
	 * Count one download: one UPDATE, then the action.
	 *
	 * @param int $doc_id     Document ID.
	 * @param int $version_id Version ID.
	 */
	public static function count( int $doc_id, int $version_id ): void {
		Versions::count_download( $version_id );

		/**
		 * Fires right after a download was counted, before the file is sent.
		 *
		 * @param int $doc_id     Document ID.
		 * @param int $version_id Version ID.
		 */
		do_action( 'perfdocs_downloaded', $doc_id, $version_id );
	}
}
