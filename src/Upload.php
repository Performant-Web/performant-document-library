<?php
/**
 * Checking one file before it becomes a version: the allowed types and the cleaned name (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Error;

/**
 * Checks 1 to 5 of F1's table. Checks 6 to 9 need a document and belong to Documents.
 * Nothing here stores, moves or reads a whole file into memory (hash_file reads in chunks).
 */
class Upload {

	const BASE_EXTENSIONS = array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'rtf', 'zip', 'png', 'jpg', 'jpeg', 'gif', 'webp' );

	const NEVER_ALLOWED = array( 'php', 'phtml', 'phar', 'html', 'htm', 'shtml', 'xhtml', 'xht', 'xml', 'xsl', 'js', 'mjs', 'svg', 'svgz', 'swf', 'exe', 'com', 'dll', 'msi', 'jar', 'sh', 'bat', 'cmd', 'ps1', 'vbs', 'py', 'pl', 'cgi', 'asp', 'aspx', 'jsp', 'htaccess' );

	const NEVER_TYPES = array( 'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml' );

	const FALLBACK_TYPE = 'application/octet-stream';

	const MAX_NAME = 191;

	/**
	 * Allowed extension => type: the 19 base mappings plus what the filter adds safely.
	 *
	 * @return array<string,string>
	 */
	public static function allowed_types(): array {
		$base  = self::base_types();
		$added = apply_filters( 'perfdocs_allowed_types', $base );
		if ( ! is_array( $added ) ) {
			return $base;
		}
		$types = $base;
		foreach ( $added as $ext => $type ) {
			$ext = strtolower( (string) $ext );
			if ( isset( $base[ $ext ] ) || ! is_string( $type ) || ! self::may_add( $ext, $type ) ) {
				continue;
			}
			$types[ $ext ] = $type;
		}
		return $types;
	}

	/**
	 * The type to send for an extension; a generic one when it is no longer allowed.
	 *
	 * @param string $ext Extension without the dot.
	 */
	public static function type_for( string $ext ): string {
		$types = self::allowed_types();
		$ext   = strtolower( $ext );
		return $types[ $ext ] ?? self::FALLBACK_TYPE;
	}

	/**
	 * Checks 1 to 5 for one $_FILES entry.
	 *
	 * @param array<string,mixed> $file            One $_FILES entry.
	 * @param bool                $is_upload_check Whether the temp file must be a real HTTP upload (tests pass false).
	 * @return array<string,mixed>|WP_Error
	 */
	public static function check_uploaded( array $file, bool $is_upload_check = true ) {
		if ( self::has_array_field( $file ) ) {
			return self::incomplete();
		}
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			return self::too_large();
		}
		$path = (string) ( $file['tmp_name'] ?? '' );
		if ( UPLOAD_ERR_OK !== $error || '' === $path || ( $is_upload_check && ! is_uploaded_file( $path ) ) || ! is_file( $path ) ) {
			return self::incomplete();
		}
		$size = filesize( $path );
		if ( false !== $size && $size > wp_max_upload_size() ) {
			return self::too_large();
		}
		return self::check_content( $path, (string) ( $file['name'] ?? '' ) );
	}

	/**
	 * Checks 3 to 5 for a file on disk (WP-CLI), plus "can't be read".
	 *
	 * @param string $path Path of the file.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function check_local( string $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'unreadable', __( "The file can't be read.", 'performant-document-library' ) );
		}
		return self::check_content( $path, basename( str_replace( '\\', '/', $path ) ) );
	}

	/**
	 * Our own cleaning of a file name (not sanitize_file_name()).
	 *
	 * @param string $name Name as sent by the browser or found on disk.
	 */
	public static function clean_name( string $name ): string {
		$parts = preg_split( '#[/\\\\]#', $name );
		$name  = false === $parts ? '' : (string) end( $parts );
		$name  = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $name );
		$name  = trim( $name, ' ' );
		$name  = mb_substr( $name, 0, self::MAX_NAME );

		$dot = strrpos( $name, '.' );
		if ( false === $dot ) {
			return '' === $name ? 'document' : $name;
		}
		return 0 === $dot ? 'document' . $name : $name;
	}

	/**
	 * The extension of a cleaned name: after the last dot, lower-cased; empty without a dot.
	 *
	 * @param string $clean_name Cleaned file name.
	 */
	public static function extension_of( string $clean_name ): string {
		$dot = strrpos( $clean_name, '.' );
		return false === $dot ? '' : strtolower( substr( $clean_name, $dot + 1 ) );
	}

	/**
	 * Checks 3 to 5, then the facts about the file.
	 *
	 * @param string $path Readable file.
	 * @param string $name Name as given.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function check_content( string $path, string $name ) {
		$size = filesize( $path );
		if ( ! $size ) {
			return new WP_Error( 'empty', __( 'The file is empty.', 'performant-document-library' ) );
		}
		$file_name = self::clean_name( $name );
		$ext       = self::extension_of( $file_name );
		$allowed   = self::allowed_types();
		if ( ! isset( $allowed[ $ext ] ) ) {
			/* translators: %s: file extension, without the dot. */
			return new WP_Error( 'type_not_allowed', sprintf( __( "This file type isn't allowed: .%s", 'performant-document-library' ), $ext ) );
		}
		$checked = wp_check_filetype_and_ext( $path, $file_name, $allowed );
		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			/* translators: %s: file extension. */
			return new WP_Error( 'content_mismatch', sprintf( __( "The file's content doesn't match its name (.%s).", 'performant-document-library' ), $ext ) );
		}
		return array(
			'path'      => $path,
			'file_name' => $file_name,
			'ext'       => $ext,
			'mime'      => $allowed[ $ext ],
			'size'      => (int) $size,
			'sha256'    => (string) hash_file( 'sha256', $path ),
		);
	}

	/**
	 * A crafted $_FILES entry whose fields are arrays: checked before any cast, which would misread them.
	 *
	 * @param array<string,mixed> $file One $_FILES entry.
	 */
	private static function has_array_field( array $file ): bool {
		foreach ( array( 'error', 'tmp_name', 'name' ) as $key ) {
			if ( isset( $file[ $key ] ) && ! is_scalar( $file[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The one error for an upload that didn't arrive whole.
	 */
	private static function incomplete(): WP_Error {
		return new WP_Error( 'upload_incomplete', __( "The upload didn't finish. Try again.", 'performant-document-library' ) );
	}

	/**
	 * Check 1's error.
	 */
	private static function too_large(): WP_Error {
		/* translators: %s: the host's upload limit, such as 64 MB. */
		return new WP_Error( 'too_large', sprintf( __( 'The file is larger than this site allows (%s).', 'performant-document-library' ), size_format( wp_max_upload_size() ) ) );
	}

	/**
	 * The base extensions with the type WordPress gives each.
	 *
	 * @return array<string,string>
	 */
	private static function base_types(): array {
		$base = array();
		foreach ( wp_get_mime_types() as $keys => $type ) {
			foreach ( explode( '|', $keys ) as $ext ) {
				if ( in_array( $ext, self::BASE_EXTENSIONS, true ) ) {
					$base[ $ext ] = $type;
				}
			}
		}
		return $base;
	}

	/**
	 * Whether the filter may add this extension with this type (the never-allowed rules).
	 *
	 * @param string $ext  Lower-cased extension.
	 * @param string $type Its type.
	 */
	private static function may_add( string $ext, string $type ): bool {
		if ( ! preg_match( '/^[a-z0-9]{1,10}$/', $ext ) || in_array( $ext, self::NEVER_ALLOWED, true ) || str_starts_with( $ext, 'php' ) ) {
			return false;
		}
		$type = strtolower( $type );
		return ! in_array( $type, self::NEVER_TYPES, true ) && ! str_contains( $type, 'javascript' );
	}
}
