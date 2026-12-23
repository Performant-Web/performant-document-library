<?php
/**
 * The versions table: every version of every document and its download count (SPEC §9 Data).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Error;

/**
 * Every read checks the database's error, because get_results() and get_col() return
 * an empty result on a failure and "no row" must never be taken from a failed read
 * (Must never 4). Errors carry a code only: the database's text could hold a stored
 * name (Must never 1). create_table() is the one place that returns the text.
 */
class Versions {

	const STATES = array( 'current', 'superseded', 'removed' );

	/**
	 * The table name, with the site's prefix.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfdocs_versions';
	}

	/**
	 * The CREATE TABLE statement.
	 */
	private static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		return "CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_id BIGINT UNSIGNED NOT NULL,
  number SMALLINT UNSIGNED NOT NULL,
  state VARCHAR(12) NOT NULL,
  label VARCHAR(40) NOT NULL DEFAULT '',
  version_date DATE NULL,
  note VARCHAR(200) NOT NULL DEFAULT '',
  file_name VARCHAR(191) NOT NULL DEFAULT '',
  stored_name CHAR(36) NOT NULL DEFAULT '',
  ext VARCHAR(10) NOT NULL DEFAULT '',
  mime VARCHAR(100) NOT NULL DEFAULT '',
  size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NOT NULL DEFAULT '',
  downloads INT UNSIGNED NOT NULL DEFAULT 0,
  created DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY doc_number (doc_id,number),
  KEY doc_state (doc_id,state),
  KEY stored_name (stored_name)
) {$charset};";
	}

	/**
	 * Create or update the table; true, or the database's own error text (SPEC F6's red line).
	 *
	 * @return true|string
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::schema() );
		if ( self::exists() ) {
			return true;
		}
		$wpdb->last_error = '';
		$wpdb->query( self::schema() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- no input.
		if ( self::failed() ) {
			return self::error_text();
		}
		$made = self::exists();
		return $made ? true : 'The versions table could not be created.';
	}

	/**
	 * Whether the last query failed. A method, so static analysis cannot assume the error stayed empty.
	 */
	private static function failed(): bool {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * The database's own text for the last failure; only create_table() hands it out.
	 */
	private static function error_text(): string {
		global $wpdb;
		return (string) $wpdb->last_error;
	}

	/**
	 * Whether the table is there.
	 *
	 * @phpstan-impure
	 */
	public static function exists(): bool {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return self::table() === $found;
	}

	/**
	 * Run a prepared SELECT for rows.
	 *
	 * @param string $sql Prepared SQL.
	 * @return object[]|WP_Error
	 */
	private static function rows( string $sql ) {
		global $wpdb;
		$wpdb->last_error = '';
		$rows             = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared by the caller.
		if ( self::failed() || ! is_array( $rows ) ) {
			return new WP_Error( 'read_failed', 'read_failed' );
		}
		return $rows;
	}

	/**
	 * Run a prepared SELECT for one number.
	 *
	 * @param string $sql Prepared SQL.
	 * @return int|WP_Error
	 */
	private static function number( string $sql ) {
		global $wpdb;
		$wpdb->last_error = '';
		$value            = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared by the caller.
		if ( self::failed() ) {
			return new WP_Error( 'read_failed', 'read_failed' );
		}
		return (int) $value;
	}

	/**
	 * Every version of a document, newest first.
	 *
	 * @param int $doc_id Document ID.
	 * @return object[]|WP_Error
	 */
	public static function for_document( int $doc_id ) {
		global $wpdb;
		$table = self::table();
		return self::rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE doc_id = %d ORDER BY number DESC", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
	}

	/**
	 * One version by ID.
	 *
	 * @param int $id Version ID.
	 * @return object|null|WP_Error
	 */
	public static function get( int $id ) {
		global $wpdb;
		$table = self::table();
		$rows  = self::rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_wp_error( $rows ) ? $rows : ( $rows[0] ?? null );
	}

	/**
	 * The current version of a document.
	 *
	 * @param int $doc_id Document ID.
	 * @return object|null|WP_Error
	 */
	public static function current( int $doc_id ) {
		global $wpdb;
		$table = self::table();
		$rows  = self::rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE doc_id = %d AND state = 'current' ORDER BY number DESC LIMIT 1", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_wp_error( $rows ) ? $rows : ( $rows[0] ?? null );
	}

	/**
	 * A kept (current or superseded) version of a document, by its number.
	 *
	 * @param int $doc_id Document ID.
	 * @param int $number Version number.
	 * @return object|null|WP_Error
	 */
	public static function kept_by_number( int $doc_id, int $number ) {
		global $wpdb;
		$table = self::table();
		$rows  = self::rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE doc_id = %d AND number = %d AND state IN ('current','superseded') LIMIT 1", $doc_id, $number ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_wp_error( $rows ) ? $rows : ( $rows[0] ?? null );
	}

	/**
	 * The current version of each document, in one query, keyed by document ID.
	 *
	 * @param int[] $doc_ids Document IDs.
	 * @return object[]|WP_Error
	 */
	public static function current_for( array $doc_ids ) {
		global $wpdb;
		$doc_ids = array_values( array_unique( array_map( 'absint', $doc_ids ) ) );
		if ( ! $doc_ids ) {
			return array();
		}
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $doc_ids ), '%d' ) );
		$rows  = self::rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE state = 'current' AND doc_id IN ({$in}) ORDER BY number ASC", $doc_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$by_doc = array();
		foreach ( $rows as $row ) {
			$by_doc[ (int) ( (array) $row )['doc_id'] ] = $row;
		}
		return $by_doc;
	}

	/**
	 * Kept versions (current or superseded) with an id above $after_id, by id ascending.
	 *
	 * @param int $after_id Only ids above this.
	 * @param int $limit    At most this many rows.
	 * @return object[]|WP_Error
	 */
	public static function kept_after( int $after_id, int $limit = 500 ) {
		global $wpdb;
		$table = self::table();
		return self::rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE state IN ('current','superseded') AND id > %d ORDER BY id ASC LIMIT %d", $after_id, max( 1, $limit ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Add a version; returns its ID.
	 *
	 * @param array<string, mixed> $row doc_id, number, state, label, date, note, file_name, stored_name, ext, mime, size, sha256.
	 * @return int|WP_Error
	 */
	public static function insert( array $row ) {
		global $wpdb;
		$state = (string) ( $row['state'] ?? '' );
		if ( ! in_array( $state, self::STATES, true ) ) {
			return new WP_Error( 'insert_failed', 'insert_failed' );
		}
		$data             = array(
			'doc_id'       => (int) ( $row['doc_id'] ?? 0 ),
			'number'       => (int) ( $row['number'] ?? 0 ),
			'state'        => $state,
			'label'        => mb_substr( (string) ( $row['label'] ?? '' ), 0, 40 ),
			'version_date' => self::date( (string) ( $row['date'] ?? '' ) ),
			'note'         => mb_substr( (string) ( $row['note'] ?? '' ), 0, 200 ),
			'file_name'    => (string) ( $row['file_name'] ?? '' ),
			'stored_name'  => (string) ( $row['stored_name'] ?? '' ),
			'ext'          => (string) ( $row['ext'] ?? '' ),
			'mime'         => (string) ( $row['mime'] ?? '' ),
			'size'         => (int) ( $row['size'] ?? 0 ),
			'sha256'       => (string) ( $row['sha256'] ?? '' ),
			'created'      => current_time( 'mysql', true ),
		);
		$wpdb->last_error = '';
		$done             = $wpdb->insert( self::table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $done || self::failed() ) {
			return new WP_Error( 'insert_failed', 'insert_failed' );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * A date as Y-m-d, or null when empty or not a date.
	 *
	 * @param string $date Date text.
	 */
	private static function date( string $date ): ?string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : null;
	}

	/**
	 * Change a version's state; optionally forget its stored name (the file is gone).
	 *
	 * @param int    $id                Version ID.
	 * @param string $state             current, superseded or removed.
	 * @param bool   $clear_stored_name Blank the stored name.
	 * @return bool|WP_Error
	 */
	public static function set_state( int $id, string $state, bool $clear_stored_name = false ) {
		if ( ! in_array( $state, self::STATES, true ) ) {
			return new WP_Error( 'write_failed', 'write_failed' );
		}
		$data = array( 'state' => $state );
		if ( $clear_stored_name ) {
			$data['stored_name'] = '';
		}
		return self::update( $id, $data );
	}

	/**
	 * Change a version's label, date and note.
	 *
	 * @param int    $id    Version ID.
	 * @param string $label Label, cut to 40 characters.
	 * @param string $date  Y-m-d or empty.
	 * @param string $note  Note, cut to 200 characters.
	 * @return bool|WP_Error
	 */
	public static function update_meta( int $id, string $label, string $date, string $note ) {
		return self::update(
			$id,
			array(
				'label'        => mb_substr( $label, 0, 40 ),
				'version_date' => self::date( $date ),
				'note'         => mb_substr( $note, 0, 200 ),
			)
		);
	}

	/**
	 * Update one row.
	 *
	 * @param int                  $id   Version ID.
	 * @param array<string, mixed> $data Columns.
	 * @return bool|WP_Error
	 */
	private static function update( int $id, array $data ) {
		global $wpdb;
		$wpdb->last_error = '';
		$done             = $wpdb->update( self::table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( false === $done || self::failed() ) {
			return new WP_Error( 'write_failed', 'write_failed' );
		}
		return true;
	}

	/**
	 * The next number for a document: never reused, even after a file is removed.
	 *
	 * @param int $doc_id Document ID.
	 * @return int|WP_Error
	 */
	public static function next_number( int $doc_id ) {
		global $wpdb;
		$table = self::table();
		$max   = self::number( $wpdb->prepare( "SELECT MAX(number) FROM {$table} WHERE doc_id = %d", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_wp_error( $max ) ? $max : $max + 1;
	}

	/**
	 * How many versions keep a file: current and superseded.
	 *
	 * @param int $doc_id Document ID.
	 * @return int|WP_Error
	 */
	public static function kept_count( int $doc_id ) {
		global $wpdb;
		$table = self::table();
		return self::number( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE doc_id = %d AND state IN ('current','superseded')", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Count one download: exactly one statement (SPEC F2 Counting).
	 *
	 * @param int $id Version ID.
	 */
	public static function count_download( int $id ): bool {
		global $wpdb;
		$table = self::table();
		$done  = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET downloads = downloads + 1 WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return false !== $done;
	}

	/**
	 * A document's downloads, removed versions included.
	 *
	 * @param int $doc_id Document ID.
	 * @return int|WP_Error
	 */
	public static function document_total( int $doc_id ) {
		global $wpdb;
		$table = self::table();
		return self::number( $wpdb->prepare( "SELECT COALESCE(SUM(downloads),0) FROM {$table} WHERE doc_id = %d", $doc_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The downloads of each document, removed versions included, in one query.
	 *
	 * @param int[] $doc_ids Document IDs.
	 * @return array<int,int>|WP_Error Totals keyed by document ID; 0 for a document with no row.
	 */
	public static function totals_for( array $doc_ids ) {
		global $wpdb;
		$doc_ids = array_values( array_unique( array_map( 'absint', $doc_ids ) ) );
		if ( ! $doc_ids ) {
			return array();
		}
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $doc_ids ), '%d' ) );
		$rows  = self::rows( $wpdb->prepare( "SELECT doc_id, COALESCE(SUM(downloads),0) AS total FROM {$table} WHERE doc_id IN ({$in}) GROUP BY doc_id", $doc_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$totals = array_fill_keys( $doc_ids, 0 );
		foreach ( $rows as $row ) {
			$totals[ (int) ( (array) $row )['doc_id'] ] = (int) ( (array) $row )['total'];
		}
		return $totals;
	}

	/**
	 * Every download on the site.
	 *
	 * @return int|WP_Error
	 */
	public static function total_downloads() {
		$table = self::table();
		return self::number( "SELECT COALESCE(SUM(downloads),0) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Which document each version belongs to, in one query.
	 *
	 * @param int[] $version_ids Version IDs.
	 * @return array<int, int>|WP_Error Version ID => document ID.
	 */
	public static function documents_for( array $version_ids ) {
		global $wpdb;
		$version_ids = array_values( array_unique( array_map( 'absint', $version_ids ) ) );
		if ( ! $version_ids ) {
			return array();
		}
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $version_ids ), '%d' ) );
		$rows  = self::rows( $wpdb->prepare( "SELECT id, doc_id FROM {$table} WHERE id IN ({$in})", $version_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = array();
		foreach ( $rows as $row ) {
			$row                     = (array) $row;
			$map[ (int) $row['id'] ] = (int) $row['doc_id'];
		}
		return $map;
	}

	/**
	 * The published documents with the most downloads (totals above 0), ties by the lower document ID.
	 *
	 * @param int $limit How many.
	 * @return array<int, array{doc_id: int, total: int}>|WP_Error
	 */
	public static function most_downloaded( int $limit = 10 ) {
		global $wpdb;
		$table = self::table();
		$rows  = self::rows(
			$wpdb->prepare(
				"SELECT v.doc_id, SUM(v.downloads) AS total FROM {$table} v JOIN {$wpdb->posts} p ON p.ID = v.doc_id WHERE p.post_type = %s AND p.post_status = 'publish' GROUP BY v.doc_id HAVING total > 0 ORDER BY total DESC, v.doc_id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'perfdocs_doc',
				max( 1, $limit )
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return array_map(
			static function ( $row ): array {
				$row = (array) $row;
				return array(
					'doc_id' => (int) $row['doc_id'],
					'total'  => (int) $row['total'],
				);
			},
			$rows
		);
	}

	/**
	 * Delete every version row of a document.
	 *
	 * @param int $doc_id Document ID.
	 * @return bool|WP_Error
	 */
	public static function delete_for_document( int $doc_id ) {
		global $wpdb;
		$wpdb->last_error = '';
		$done             = $wpdb->delete( self::table(), array( 'doc_id' => $doc_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( false === $done || self::failed() ) {
			return new WP_Error( 'write_failed', 'write_failed' );
		}
		return true;
	}

	/**
	 * The first document that has its date set but no current version row, or 0 when every one has one.
	 * Such a document means the table can't be trusted to name every file (SPEC F6).
	 *
	 * @return int|WP_Error
	 */
	public static function untrusted_document() {
		global $wpdb;
		$table = self::table();
		$rows  = self::rows( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s LEFT JOIN {$table} v ON v.doc_id = p.ID AND v.state = 'current' WHERE p.post_type = %s AND v.id IS NULL LIMIT 1", DocumentType::META_DATE, DocumentType::POST_TYPE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return $rows ? (int) ( (array) $rows[0] )['ID'] : 0;
	}

	/**
	 * Which of these stored names a row names, in one query.
	 *
	 * @param string[] $names Stored names.
	 * @return string[]|WP_Error The names a row has.
	 */
	public static function named( array $names ) {
		global $wpdb;
		$names = array_values( array_unique( array_map( 'strval', $names ) ) );
		if ( ! $names ) {
			return array();
		}
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$rows  = self::rows( $wpdb->prepare( "SELECT stored_name FROM {$table} WHERE stored_name IN ({$in})", $names ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return array_map(
			static function ( $row ): string {
				return (string) ( (array) $row )['stored_name'];
			},
			$rows
		);
	}
}
