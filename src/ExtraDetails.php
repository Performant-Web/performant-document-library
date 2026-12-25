<?php
/**
 * Extra details: up to five name and value pairs on a document (SPEC F14).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * Plain text only; the pairs are never used as a path, header or link (Must never 1, 3).
 */
class ExtraDetails {

	const MAX_ROWS = 5;

	const NAME_MAX = 40;

	const VALUE_MAX = 200;

	/**
	 * Clean rows: strip tags, trim, cut, drop empty and repeated names, keep five.
	 *
	 * @param array<mixed> $rows Rows of name and value.
	 * @return array<int, array{name: string, value: string}>
	 */
	public static function clean( array $rows ): array {
		$kept = array();
		$seen = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name  = self::text( $row['name'] ?? '', self::NAME_MAX );
			$value = self::text( $row['value'] ?? '', self::VALUE_MAX );
			$key   = mb_strtolower( $name );
			if ( '' === $name || '' === $value || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$kept[]       = array(
				'name'  => $name,
				'value' => $value,
			);
			if ( count( $kept ) >= self::MAX_ROWS ) {
				break;
			}
		}
		return $kept;
	}

	/**
	 * One text, cleaned and cut.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Most characters.
	 */
	private static function text( $value, int $max ): string {
		$value = is_string( $value ) ? $value : '';
		return mb_substr( trim( wp_strip_all_tags( $value ) ), 0, $max );
	}

	/**
	 * The stored form: JSON, or an empty string for none.
	 *
	 * @param array<int, array{name: string, value: string}> $rows Clean rows.
	 */
	public static function encode( array $rows ): string {
		return $rows ? (string) wp_json_encode( array_values( $rows ), JSON_UNESCAPED_UNICODE ) : '';
	}

	/**
	 * The pairs of a document, cleaned again on the way out.
	 *
	 * @param int $doc_id Document ID.
	 * @return array<int, array{name: string, value: string}>
	 */
	public static function read( int $doc_id ): array {
		$raw     = get_post_meta( $doc_id, DocumentType::META_EXTRA, true );
		$decoded = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $decoded ) ? self::clean( $decoded ) : array();
	}

	/**
	 * Store the pairs (or delete them) and rewrite the search text.
	 *
	 * @param int          $doc_id Document ID.
	 * @param array<mixed> $rows   Rows of name and value.
	 */
	public static function write( int $doc_id, array $rows ): void {
		$encoded = self::encode( self::clean( $rows ) );
		if ( '' === $encoded ) {
			delete_post_meta( max( 1, $doc_id ), DocumentType::META_EXTRA );
		} else {
			update_post_meta( $doc_id, DocumentType::META_EXTRA, wp_slash( $encoded ) );
		}
		Documents::sync_excerpt( $doc_id );
	}
}
