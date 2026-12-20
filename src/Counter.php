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
