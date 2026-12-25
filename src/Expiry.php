<?php
/**
 * The end date of a document: the one rule (SPEC F13, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * A document with an end date is available through that day, in the site's time zone; after it,
 * visitors no longer get it. Nothing is deleted or changed on expiry.
 */
class Expiry {

	/**
	 * Keep a real YYYY-MM-DD date, else an empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function clean( $value ): string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return '';
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
	}

	/**
	 * Today's date in the site's time zone.
	 */
	public static function today(): string {
		return (string) wp_date( 'Y-m-d' );
	}

	/**
	 * The stored end date, or an empty string for none.
	 *
	 * @param int $doc_id Document ID.
	 */
	public static function date( int $doc_id ): string {
		return self::clean( get_post_meta( $doc_id, DocumentType::META_EXPIRES, true ) );
	}

	/**
	 * Whether the end date is before today. The end date itself is still available.
	 *
	 * @param int $doc_id Document ID.
	 */
	public static function is_expired( int $doc_id ): bool {
		$date = self::date( $doc_id );
		return '' !== $date && $date < self::today();
	}

	/**
	 * The meta_query clause that leaves out expired documents.
	 *
	 * @return array<int|string, mixed>
	 */
	public static function meta_clause(): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => DocumentType::META_EXPIRES,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => DocumentType::META_EXPIRES,
				'value'   => self::today(),
				'compare' => '>=',
				'type'    => 'DATE',
			),
		);
	}
}
