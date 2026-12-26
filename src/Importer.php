<?php
/**
 * Import: one CSV row into one document (SPEC F15).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Error;

/**
 * Reads files only from the CSV's own folder, copies them, and asks nothing of another host (Must never 6, 7, 8).
 */
class Importer {

	const MAX_ROWS = 500;

	const MAX_DETAILS = 5;

	const COLUMNS = array( 'file', 'title', 'description', 'categories', 'types', 'access', 'roles', 'expires', 'label', 'date', 'note', 'publish' );

	/**
	 * Read the header and count the data rows, without keeping any row.
	 *
	 * @param string $path The CSV.
	 * @return array<string,mixed> error, columns, rows and warnings.
	 */
	public static function scan( string $path ): array {
		$out    = array(
			'error'    => '',
			'columns'  => array(),
			'rows'     => 0,
			'warnings' => array(),
		);
		$handle = self::open( $path );
		if ( ! $handle ) {
			$out['error'] = __( "The CSV can't be read.", 'performant-document-library' );
			return $out;
		}
		$header = self::record( $handle );
		if ( null === $header ) {
			$out['error'] = __( 'The CSV has no header row.', 'performant-document-library' );
		} else {
			$out = self::with_columns( $out, $header );
		}
		while ( '' === $out['error'] && null !== self::record( $handle ) ) {
			++$out['rows'];
			if ( $out['rows'] > self::MAX_ROWS ) {
				/* translators: %d: the most rows an import takes. */
				$out['error'] = sprintf( __( 'The CSV has more than %d rows.', 'performant-document-library' ), self::MAX_ROWS );
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $out;
	}

	/**
	 * Call $each( $row, $line ) for every data row, one at a time.
	 *
	 * @param string   $path The CSV.
	 * @param callable $each Gets the row by column name and its line number (header = 1).
	 */
	public static function each_row( string $path, callable $each ): void {
		$handle = self::open( $path );
		if ( ! $handle ) {
			return;
		}
		$header = self::record( $handle );
		$names  = $header ? self::with_columns( array( 'columns' => array(), 'warnings' => array() ), $header )['columns'] : array(); // phpcs:ignore
		$line   = 1;
		for ( $record = self::record( $handle ); null !== $record; $record = self::record( $handle ) ) {
			++$line;
			$row = array();
			foreach ( $names as $i => $name ) {
				if ( '' !== $name ) {
					$row[ $name ] = trim( (string) ( $record[ $i ] ?? '' ) );
				}
			}
			$each( $row, $line );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * One document from one row.
	 *
	 * @param array<string,string> $row             The row by column name.
	 * @param string               $base_dir        The CSV's folder.
	 * @param bool                 $publish_default Publish when the row has no publish value.
	 * @param bool                 $dry_run         Check only.
	 * @return int|array<string,string>|WP_Error The new ID, a dry run's summary, or the refusal.
	 */
	public static function from_row( array $row, string $base_dir, bool $publish_default, bool $dry_run ) {
		$path = self::resolve( (string) ( $row['file'] ?? '' ), $base_dir );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$fields = self::fields( $row );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$checked = Upload::check_local( $path );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( DocumentType::at_cap() ) {
			return Documents::cap_error();
		}
		$title = '' !== ( $row['title'] ?? '' ) ? $row['title'] : Documents::title_from( (string) $checked['file_name'] );
		if ( $dry_run ) {
			return array(
				'title' => $title,
				'file'  => (string) $row['file'],
			);
		}
		$publish = '' === $fields['publish'] ? $publish_default : '1' === $fields['publish'];
		$id      = Documents::create_from_file( $checked, $fields['terms'], $fields['access'], false, 'copy', (string) ( $row['title'] ?? '' ), $fields['roles'], $fields['version'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return self::finish( $id, $row, $fields, $publish );
	}

	/**
	 * One document from one Media Library attachment; the attachment is never changed.
	 *
	 * @param int                 $attachment_id The attachment's ID.
	 * @param array<string,int[]> $terms         Term IDs by taxonomy.
	 * @param string              $access        'public', 'members' or 'roles'.
	 * @param string[]            $roles         Role slugs, used when $access is 'roles'.
	 * @param bool                $publish       Whether to publish.
	 * @return int|WP_Error The new ID, or the refusal.
	 */
	public static function from_attachment( int $attachment_id, array $terms, string $access, array $roles, bool $publish ) {
		$path = self::attachment_path( $attachment_id );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$checked = Upload::check_local( $path );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( DocumentType::at_cap() ) {
			return Documents::cap_error();
		}
		$post = get_post( $attachment_id );
		$id   = Documents::create_from_file( $checked, $terms, $access, $publish, 'copy', (string) get_the_title( $attachment_id ), $roles );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$text = $post instanceof \WP_Post ? mb_substr( trim( wp_strip_all_tags( $post->post_content ) ), 0, DocumentType::DESCRIPTION_MAX ) : '';
		if ( '' !== $text ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => wp_slash( $text ),
				)
			);
		}
		return $id;
	}

	/**
	 * The attachment's real path, only if it is inside the uploads folder and outside our store.
	 *
	 * @param int $attachment_id The attachment's ID.
	 * @return string|WP_Error
	 */
	private static function attachment_path( int $attachment_id ) {
		$outside = self::refuse( __( "This file isn't in the uploads folder.", 'performant-document-library' ) );
		if ( 'attachment' !== get_post_type( $attachment_id ) ) {
			return $outside;
		}
		$file    = get_attached_file( $attachment_id );
		$real    = $file ? realpath( $file ) : false;
		$uploads = realpath( (string) wp_upload_dir()['basedir'] );
		$store   = realpath( Store::dir() );
		if ( false === $real || false === $uploads || ! self::inside( $real, $uploads ) ) {
			return $outside;
		}
		return false !== $store && self::inside( $real, $store ) ? $outside : $real;
	}

	/**
	 * Whether a real path is inside a real folder.
	 *
	 * @param string $path   The path.
	 * @param string $folder The folder.
	 */
	private static function inside( string $path, string $folder ): bool {
		return 0 === strpos( $path, rtrim( $folder, '/\\' ) . DIRECTORY_SEPARATOR );
	}

	/**
	 * The description, end date and details, then publishing; a failure removes the document.
	 *
	 * @param int                  $id      Document ID.
	 * @param array<string,string> $row     The row.
	 * @param array<string,mixed>  $fields  Checked fields.
	 * @param bool                 $publish Whether to publish.
	 * @return int|WP_Error
	 */
	private static function finish( int $id, array $row, array $fields, bool $publish ) {
		$text   = mb_substr( trim( wp_strip_all_tags( (string) ( $row['description'] ?? '' ) ) ), 0, DocumentType::DESCRIPTION_MAX );
		$update = array(
			'ID'           => $id,
			'post_content' => wp_slash( $text ),
		);
		if ( $publish ) {
			$update['post_status'] = 'publish';
		}
		$done = wp_update_post( $update, true );
		if ( is_wp_error( $done ) ) {
			wp_delete_post( $id, true );
			return $done;
		}
		if ( '' !== $fields['expires'] ) {
			update_post_meta( $id, DocumentType::META_EXPIRES, $fields['expires'] );
		}
		if ( $fields['details'] ) {
			ExtraDetails::write( $id, $fields['details'] );
		}
		return $id;
	}

	/**
	 * Check every field of a row except the file's own content.
	 *
	 * @param array<string,string> $row The row.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function fields( array $row ) {
		$access = '' === ( $row['access'] ?? '' ) ? 'public' : $row['access'];
		if ( ! in_array( $access, array( 'public', 'members', 'roles' ), true ) ) {
			return self::refuse( __( 'Unknown access: use public, members or roles.', 'performant-document-library' ) );
		}
		$roles = self::slugs( $row['roles'] ?? '' );
		if ( 'roles' !== $access && $roles ) {
			return self::refuse( __( 'roles needs access=roles.', 'performant-document-library' ) );
		}
		if ( 'roles' === $access && ! $roles ) {
			return self::refuse( __( 'access=roles needs roles.', 'performant-document-library' ) );
		}
		foreach ( $roles as $slug ) {
			if ( ! wp_roles()->is_role( $slug ) ) {
				/* translators: %s: a role slug. */
				return self::refuse( sprintf( __( 'Unknown role: %s', 'performant-document-library' ), $slug ) );
			}
		}
		$terms = self::terms( $row );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		$dates = array();
		foreach ( array( 'expires', 'date' ) as $key ) {
			$dates[ $key ] = (string) ( $row[ $key ] ?? '' );
			if ( '' !== $dates[ $key ] && '' === Expiry::clean( $dates[ $key ] ) ) {
				/* translators: %s: a column name. */
				return self::refuse( sprintf( __( 'Unknown %s: use a real date as YYYY-MM-DD.', 'performant-document-library' ), $key ) );
			}
		}
		$publish = (string) ( $row['publish'] ?? '' );
		if ( ! in_array( $publish, array( '', '1', '0' ), true ) ) {
			return self::refuse( __( 'publish must be 1 or 0.', 'performant-document-library' ) );
		}
		$details = array();
		foreach ( $row as $name => $value ) {
			if ( 0 === strpos( $name, 'detail:' ) ) {
				$details[] = array(
					'name'  => substr( $name, 7 ),
					'value' => $value,
				);
			}
		}
		return array(
			'access'  => $access,
			'roles'   => $roles,
			'terms'   => $terms,
			'expires' => $dates['expires'],
			'publish' => $publish,
			'details' => $details,
			'version' => array(
				'label' => (string) ( $row['label'] ?? '' ),
				'date'  => $dates['date'],
				'note'  => (string) ( $row['note'] ?? '' ),
			),
		);
	}

	/**
	 * Term IDs from categories and types, which must exist.
	 *
	 * @param array<string,string> $row The row.
	 * @return array<string,int[]>|WP_Error
	 */
	private static function terms( array $row ) {
		$terms = array();
		foreach ( array(
			'categories' => DocumentType::CATEGORY,
			'types'      => DocumentType::TYPE,
		) as $column => $taxonomy ) {
			foreach ( self::slugs( $row[ $column ] ?? '' ) as $slug ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( ! $term instanceof \WP_Term ) {
					/* translators: 1: a column name, 2: a slug. */
					return self::refuse( sprintf( __( 'Unknown %1$s: %2$s', 'performant-document-library' ), 'categories' === $column ? 'category' : 'type', $slug ) );
				}
				$terms[ $taxonomy ][] = $term->term_id;
			}
		}
		return $terms;
	}

	/**
	 * The file's real path, only if it is inside the CSV's folder.
	 *
	 * @param string $file     The file column.
	 * @param string $base_dir The CSV's folder.
	 * @return string|WP_Error
	 */
	private static function resolve( string $file, string $base_dir ) {
		if ( '' === $file ) {
			return self::refuse( __( 'No file given.', 'performant-document-library' ) );
		}
		$outside = self::refuse( __( 'The file is outside the import folder.', 'performant-document-library' ) );
		if ( 1 === preg_match( '#^([/\\\\]|[A-Za-z]:)#', $file ) || in_array( '..', (array) preg_split( '#[/\\\\]#', $file ), true ) ) {
			return $outside;
		}
		$real = realpath( rtrim( $base_dir, '/\\' ) . '/' . $file );
		$base = realpath( $base_dir );
		if ( false === $real || false === $base ) {
			/* translators: %s: the path as given. */
			return self::refuse( sprintf( __( 'No such file: %s', 'performant-document-library' ), $file ) );
		}
		return 0 === strpos( $real, rtrim( $base, '/\\' ) . DIRECTORY_SEPARATOR ) ? $real : $outside;
	}

	/**
	 * Slugs separated by a pipe.
	 *
	 * @param string $text The cell.
	 * @return string[]
	 */
	private static function slugs( string $text ): array {
		return array_values( array_unique( array_filter( array_map( 'trim', explode( '|', $text ) ), static fn( string $slug ): bool => '' !== $slug ) ) );
	}

	/**
	 * A refusal.
	 *
	 * @param string $message The message.
	 */
	private static function refuse( string $message ): WP_Error {
		return new WP_Error( 'perfdocs_import_refused', $message );
	}

	/**
	 * Clean the header into column names and warn about the ones that are ignored.
	 *
	 * @param array<string,mixed> $out    The scan so far.
	 * @param string[]            $header The header cells.
	 * @return array<string,mixed>
	 */
	private static function with_columns( array $out, array $header ): array {
		$columns = array();
		$details = 0;
		foreach ( $header as $i => $cell ) {
			$name = trim( (string) $cell );
			if ( 0 === stripos( $name, 'detail:' ) ) {
				$name = 'detail:' . trim( substr( $name, 7 ) );
				$keep = 'detail:' !== $name && ++$details <= self::MAX_DETAILS;
			} else {
				$name = strtolower( $name );
				$keep = in_array( $name, self::COLUMNS, true );
			}
			if ( ! $keep && '' !== $name ) {
				/* translators: %s: a column name. */
				$out['warnings'][] = sprintf( __( 'Column ignored: %s', 'performant-document-library' ), $name );
			}
			$columns[ $i ] = $keep ? $name : '';
		}
		$out['columns'] = $columns;
		if ( ! in_array( 'file', $columns, true ) ) {
			$out['error'] = __( 'The CSV has no file column.', 'performant-document-library' );
		}
		return $out;
	}

	/**
	 * The next non-blank record, or null at the end.
	 *
	 * @param resource $handle The open CSV.
	 * @return string[]|null
	 */
	private static function record( $handle ): ?array {
		do {
			$record = fgetcsv( $handle, 0, ',', '"', '' );
			if ( false === $record ) {
				return null;
			}
		} while ( array( null ) === $record );
		return array_map( 'strval', $record );
	}

	/**
	 * Open the CSV past a UTF-8 byte-order mark, or false.
	 *
	 * @param string $path The CSV.
	 * @return resource|false
	 */
	private static function open( string $path ) {
		$handle = is_file( $path ) && is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $handle && "\xEF\xBB\xBF" !== fread( $handle, 3 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			rewind( $handle );
		}
		return $handle;
	}
}
