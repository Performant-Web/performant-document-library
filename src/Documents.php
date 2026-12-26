<?php
/**
 * The operations on a document's versions: add, make current, remove a file, delete (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use Performant\DocumentLibrary\Core\Events;
use WP_Error;

/**
 * The editor, "Add several at once" and WP-CLI all call this class.
 * A read that fails is never taken as "nothing there" (Must never 4). Messages carry
 * our own codes only, never a stored name (Must never 1).
 */
class Documents {

	const MAX_NUMBER = 200;

	/**
	 * Hook the delete.
	 */
	public static function init(): void {
		add_action( 'before_delete_post', array( self::class, 'delete_document' ) );
	}

	/**
	 * How many versions of one document keep a file, at most.
	 */
	public static function max_versions(): int {
		return min( 100, max( 1, (int) apply_filters( 'perfdocs_max_versions', 20 ) ) );
	}

	/**
	 * Add a version from a checked file (F1 checks 6 to 9).
	 *
	 * @param int                  $doc_id Document ID.
	 * @param array<string, mixed> $file   What Upload::check_*() returned.
	 * @param array<string, mixed> $meta   label, date, note.
	 * @param string               $mode   'upload' or 'copy'.
	 * @return int|WP_Error The new version's ID.
	 */
	public static function add_version( int $doc_id, array $file, array $meta, string $mode ) {
		$kept = Versions::kept_count( $doc_id );
		if ( is_wp_error( $kept ) ) {
			return self::failed( $doc_id, 'insert_failed' );
		}
		if ( $kept >= self::max_versions() ) {
			/* translators: %d: the most files a document keeps. */
			return new WP_Error( 'too_many_kept', sprintf( __( 'This document keeps %d files at most. Remove an older version\'s file first.', 'performant-document-library' ), self::max_versions() ) );
		}
		$number = Versions::next_number( $doc_id );
		if ( is_wp_error( $number ) ) {
			return self::failed( $doc_id, 'insert_failed' );
		}
		if ( $number > self::MAX_NUMBER ) {
			return new WP_Error( 'too_many_numbers', __( 'This document has had 200 versions. Create a new document.', 'performant-document-library' ) );
		}
		$current = Versions::current( $doc_id );
		if ( is_wp_error( $current ) ) {
			return self::failed( $doc_id, 'insert_failed' );
		}
		if ( $current && self::is_identical( $current, $file ) ) {
			return new WP_Error( 'identical', __( 'This file is identical to the current version.', 'performant-document-library' ) );
		}
		return self::store_version( $doc_id, $number, $current, $file, $meta, $mode );
	}

	/**
	 * Make one draft document from a checked file, version 1 (F3); published when asked.
	 * "Add several at once" and WP-CLI's add both come here.
	 *
	 * @param array<string, mixed> $checked What Upload::check_*() returned.
	 * @param array<string, int[]> $terms   Term IDs by taxonomy; only terms that exist are set.
	 * @param string               $access  'members', 'roles', or anything else for public.
	 * @param bool                 $publish Whether to publish it.
	 * @param string               $mode    'upload' or 'copy'.
	 * @param string               $title   The title; empty for one made from the file name.
	 * @param string[]             $roles   Role slugs, used when $access is 'roles'.
	 * @param array<string,string> $version Version 1's label, date and note; "1", today and "" when empty.
	 * @return int|WP_Error The document ID.
	 */
	public static function create_from_file( array $checked, array $terms, string $access, bool $publish, string $mode, string $title = '', array $roles = array(), array $version = array() ) {
		if ( DocumentType::at_cap() ) {
			return self::cap_error();
		}
		$id = wp_insert_post(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => '' === $title ? self::title_from( (string) $checked['file_name'] ) : $title,
				'meta_input'  => array( DocumentType::META_ACCESS => in_array( $access, array( 'members', 'roles' ), true ) ? $access : 'public' ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( 'roles' === $access ) {
			foreach ( array_unique( $roles ) as $slug ) {
				add_post_meta( $id, DocumentType::META_ROLE, $slug );
			}
		}
		foreach ( $terms as $taxonomy => $ids ) {
			$exist = array_filter( array_map( 'absint', $ids ), static fn( int $term_id ): bool => $term_id > 0 && (bool) term_exists( $term_id, $taxonomy ) );
			if ( $exist ) {
				wp_set_object_terms( $id, array_values( $exist ), $taxonomy );
			}
		}
		$added = self::add_version(
			$id,
			$checked,
			array(
				'label' => '' !== ( $version['label'] ?? '' ) ? $version['label'] : '1',
				'date'  => '' !== ( $version['date'] ?? '' ) ? $version['date'] : wp_date( 'Y-m-d' ),
				'note'  => $version['note'] ?? '',
			),
			$mode
		);
		if ( is_wp_error( $added ) ) {
			wp_delete_post( $id, true );
			return $added;
		}
		if ( $publish ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
		}
		return $id;
	}

	/**
	 * The refusal at the document cap.
	 */
	public static function cap_error(): WP_Error {
		/* translators: %s: the most documents allowed, such as 2,000. */
		return new WP_Error( 'cap', sprintf( __( '%s documents is the limit. Trashed documents count until the trash is emptied.', 'performant-document-library' ), number_format_i18n( DocumentType::max_documents() ) ) );
	}

	/**
	 * F3's title: the name without its extension, - and _ as spaces.
	 *
	 * @param string $file_name Cleaned file name.
	 */
	public static function title_from( string $file_name ): string {
		$dot   = strrpos( $file_name, '.' );
		$stem  = false === $dot ? $file_name : substr( $file_name, 0, $dot );
		$title = trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( '-', '_' ), ' ', $stem ) ) );
		return '' === $title ? 'document' : $title;
	}

	/**
	 * Whether the file is the current version's, and that version's file is still there.
	 *
	 * @param object               $current The current row.
	 * @param array<string, mixed> $file    The new file.
	 */
	private static function is_identical( object $current, array $file ): bool {
		$row = (array) $current;
		return hash_equals( (string) $row['sha256'], (string) ( $file['sha256'] ?? '' ) ) && Store::readable( (string) $row['stored_name'] );
	}

	/**
	 * Check 9 and what follows: put the file in, add the row, step the old one aside.
	 *
	 * @param int                  $doc_id  Document ID.
	 * @param int                  $number  The new number.
	 * @param object|null          $current The current row, if any.
	 * @param array<string, mixed> $file    Checked file.
	 * @param array<string, mixed> $meta    label, date, note.
	 * @param string               $mode    'upload' or 'copy'.
	 * @return int|WP_Error
	 */
	private static function store_version( int $doc_id, int $number, ?object $current, array $file, array $meta, string $mode ) {
		$name = Store::put( (string) ( $file['path'] ?? '' ), $mode );
		if ( is_wp_error( $name ) ) {
			return self::failed( $doc_id, (string) $name->get_error_code() );
		}
		$label = mb_substr( trim( (string) ( $meta['label'] ?? '' ) ), 0, 40 );
		$label = '' === $label ? (string) $number : $label;
		$date  = self::clean_date( (string) ( $meta['date'] ?? '' ) );
		$id    = Versions::insert(
			array(
				'doc_id'      => $doc_id,
				'number'      => $number,
				'state'       => 'current',
				'label'       => $label,
				'date'        => $date,
				'note'        => (string) ( $meta['note'] ?? '' ),
				'file_name'   => (string) $file['file_name'],
				'stored_name' => $name,
				'ext'         => (string) $file['ext'],
				'mime'        => (string) $file['mime'],
				'size'        => (int) $file['size'],
				'sha256'      => (string) $file['sha256'],
			)
		);
		if ( is_wp_error( $id ) ) {
			Store::delete( $name );
			return self::failed( $doc_id, 'insert_failed' );
		}
		if ( $current ) {
			$old = Versions::set_state( (int) ( (array) $current )['id'], 'superseded' );
			if ( is_wp_error( $old ) ) {
				Events::failure( 'write_failed', array( 'document' => $doc_id ) );
			}
		}
		self::write_post( $doc_id, self::excerpt( $doc_id, (string) $file['file_name'], $label ), $date );
		/**
		 * Fires after a version was added and is current.
		 *
		 * @param int $doc_id     Document ID.
		 * @param int $version_id Version ID.
		 */
		do_action( 'perfdocs_version_added', $doc_id, $id );
		return $id;
	}

	/**
	 * A valid Y-m-d, or today in the site's time zone.
	 *
	 * @param string $date Date text.
	 */
	private static function clean_date( string $date ): string {
		$parsed = \DateTime::createFromFormat( '!Y-m-d', $date );
		if ( $parsed && $parsed->format( 'Y-m-d' ) === $date ) {
			return $date;
		}
		return (string) wp_date( 'Y-m-d' );
	}

	/**
	 * Record a check 9 failure and return its error.
	 *
	 * @param int    $doc_id Document ID.
	 * @param string $code   store_not_writable, move_failed or insert_failed.
	 */
	private static function failed( int $doc_id, string $code ): WP_Error {
		Events::failure( $code, array( 'document' => $doc_id ) );
		/* translators: %s: our reason code, such as insert_failed. */
		return new WP_Error( $code, sprintf( __( 'The version could not be saved (%s).', 'performant-document-library' ), $code ) );
	}

	/**
	 * Put the current version's name and date on the post.
	 *
	 * @param int    $doc_id  Document ID.
	 * @param string $excerpt "<file name> <label>".
	 * @param string $date    Y-m-d.
	 */
	private static function write_post( int $doc_id, string $excerpt, string $date ): void {
		global $wpdb;
		// Not wp_update_post(): this runs inside wp_insert_post_data, where a save would recurse.
		$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $excerpt ), array( 'ID' => $doc_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $doc_id );
		update_post_meta( $doc_id, DocumentType::META_DATE, $date );
	}

	/**
	 * The search text: "<file name> <label>", then each extra detail's value (never its name).
	 *
	 * @param int    $doc_id    Document ID.
	 * @param string $file_name Current file name.
	 * @param string $label     Current label.
	 */
	private static function excerpt( int $doc_id, string $file_name, string $label ): string {
		$parts = array( trim( $file_name . ' ' . $label ) );
		foreach ( ExtraDetails::read( $doc_id ) as $detail ) {
			$parts[] = $detail['value'];
		}
		return trim( implode( ' ', $parts ) );
	}

	/**
	 * Rewrite the excerpt after the extra details changed (one update, no save hooks).
	 *
	 * @param int $doc_id Document ID.
	 */
	public static function sync_excerpt( int $doc_id ): void {
		global $wpdb;
		$current = Versions::current( $doc_id );
		if ( ! $current || is_wp_error( $current ) ) {
			return;
		}
		$row = (array) $current;
		$wpdb->update( $wpdb->posts, array( 'post_excerpt' => self::excerpt( $doc_id, (string) $row['file_name'], (string) $row['label'] ) ), array( 'ID' => $doc_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $doc_id );
	}

	/**
	 * Bring the excerpt and date in step with the current version.
	 *
	 * @param int $doc_id Document ID.
	 * @return array<string, string> post_excerpt and date.
	 */
	public static function sync_post( int $doc_id ): array {
		$current = Versions::current( $doc_id );
		if ( ! $current || is_wp_error( $current ) ) {
			return array(
				'post_excerpt' => '',
				'date'         => '',
			);
		}
		$row     = (array) $current;
		$excerpt = self::excerpt( $doc_id, (string) $row['file_name'], (string) $row['label'] );
		$date    = (string) ( $row['version_date'] ?? '' );
		self::write_post( $doc_id, $excerpt, $date );
		return array(
			'post_excerpt' => $excerpt,
			'date'         => $date,
		);
	}

	/**
	 * A superseded version of this document, or the error to return.
	 *
	 * @param int $doc_id     Document ID.
	 * @param int $version_id Version ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function superseded( int $doc_id, int $version_id ) {
		$row = Versions::get( $version_id );
		if ( ! $row || is_wp_error( $row ) ) {
			return self::cannot_change();
		}
		$row = (array) $row;
		if ( (int) $row['doc_id'] !== $doc_id || 'superseded' !== $row['state'] ) {
			return self::cannot_change();
		}
		return $row;
	}

	/**
	 * The refusal for a version that is not the document's or not superseded.
	 */
	private static function cannot_change(): WP_Error {
		return new WP_Error( 'cannot_change', __( "This version can't be changed.", 'performant-document-library' ) );
	}

	/**
	 * Make a superseded version current; numbers never change.
	 *
	 * @param int $doc_id     Document ID.
	 * @param int $version_id Version ID.
	 * @return true|WP_Error
	 */
	public static function make_current( int $doc_id, int $version_id ) {
		$row = self::superseded( $doc_id, $version_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! Store::readable( (string) $row['stored_name'] ) ) {
			return new WP_Error( 'file_missing', __( "This version's file is missing.", 'performant-document-library' ) );
		}
		$old = Versions::current( $doc_id );
		if ( is_wp_error( $old ) ) {
			return self::cannot_change();
		}
		$done = Versions::set_state( $version_id, 'current' );
		if ( is_wp_error( $done ) ) {
			return self::cannot_change();
		}
		if ( $old ) {
			Versions::set_state( (int) ( (array) $old )['id'], 'superseded' );
		}
		self::sync_post( $doc_id );
		return true;
	}

	/**
	 * Delete a superseded version's file; the row, number and count stay.
	 *
	 * @param int $doc_id     Document ID.
	 * @param int $version_id Version ID.
	 * @return true|WP_Error
	 */
	public static function remove_file( int $doc_id, int $version_id ) {
		$row = self::superseded( $doc_id, $version_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		Store::delete( (string) $row['stored_name'] );
		$done = Versions::set_state( $version_id, 'removed', true );
		if ( is_wp_error( $done ) ) {
			return self::cannot_change();
		}
		Status::remove_missing( $version_id );
		return true;
	}

	/**
	 * On before_delete_post: delete a document's files, then its rows.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_document( $post_id ): void {
		$post_id = (int) $post_id;
		if ( DocumentType::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$rows = Versions::for_document( $post_id );
		if ( is_wp_error( $rows ) ) {
			Events::failure( 'delete_read_failed', array( 'document' => $post_id ) );
			return;
		}
		$ids = array();
		foreach ( $rows as $row ) {
			$row   = (array) $row;
			$ids[] = (int) $row['id'];
			if ( '' !== (string) $row['stored_name'] ) {
				Store::delete( (string) $row['stored_name'] );
			}
		}
		Versions::delete_for_document( $post_id );
		Status::remove_missing( $ids );
	}
}
