<?php
/**
 * The documents folder: guard files, random stored names, reading and deleting (SPEC §9 Files).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Error;

/**
 * No path is ever built from user input: the stored name comes from the row.
 * Nothing here prints, logs or returns a stored name or path in an error.
 */
class Store {

	const FOLDER = 'performant-document-library';

	const HTACCESS = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";

	const INDEX = "<?php // Silence is golden.\n";

	/**
	 * The folder, without a trailing slash.
	 */
	public static function dir(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . self::FOLDER;
	}

	/**
	 * Create the folder and its guard files when missing; true when it is usable.
	 */
	public static function ensure(): bool {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) ) {
			return false;
		}
		self::write_guard( $dir . '/index.php', self::INDEX );
		self::write_guard( $dir . '/.htaccess', self::HTACCESS );
		return wp_is_writable( $dir );
	}

	/**
	 * A new random stored name.
	 */
	public static function new_name(): string {
		return bin2hex( random_bytes( 16 ) ) . '.bin';
	}

	/**
	 * Move (upload) or copy (copy) a file in under a new name; returns the name.
	 *
	 * @param string $source Path of the file to take in.
	 * @param string $mode   'upload' or 'copy'.
	 * @return string|WP_Error
	 */
	public static function put( string $source, string $mode ) {
		if ( ! self::ensure() ) {
			return new WP_Error( 'store_not_writable', 'store_not_writable' );
		}
		$dir = self::dir();
		for ( $try = 0; $try < 5; $try++ ) {
			$name = self::new_name();
			if ( file_exists( $dir . '/' . $name ) ) {
				continue;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.ForbiddenFunctions.Found -- the failure is reported by code, never as a warning; move_uploaded_file is the point of the upload mode.
			$done = 'upload' === $mode ? @move_uploaded_file( $source, $dir . '/' . $name ) : @copy( $source, $dir . '/' . $name );
			if ( $done ) {
				return $name;
			}
			break;
		}
		return new WP_Error( 'move_failed', 'move_failed' );
	}

	/**
	 * Write the folder check's probe file: a random name and a second random token inside.
	 * Returns false when it can't be written. The caller deletes it in the same request.
	 *
	 * @return array{name: string, token: string}|false
	 */
	public static function write_probe() {
		if ( ! self::ensure() ) {
			return false;
		}
		$name  = 'probe-' . bin2hex( random_bytes( 16 ) ) . '.txt';
		$token = bin2hex( random_bytes( 16 ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- a failure is reported by the return value.
		if ( false === @file_put_contents( self::dir() . '/' . $name, $token ) ) {
			return false;
		}
		return array(
			'name'  => $name,
			'token' => $token,
		);
	}

	/**
	 * Whether a name is one we could have stored.
	 *
	 * @param string $name A stored name.
	 */
	public static function is_valid_name( string $name ): bool {
		// D: `$` must not match before a trailing newline, or "<name>\n" would pass as a name we made.
		return 1 === preg_match( '/^[0-9a-f]{32}\.bin$/D', $name )
			|| 1 === preg_match( '/^probe-[0-9a-f]{32}\.txt$/D', $name );
	}

	/**
	 * Full path of a stored name, or null when the name is not valid.
	 *
	 * @param string $name A stored name.
	 */
	public static function path( string $name ): ?string {
		return self::is_valid_name( $name ) ? self::dir() . '/' . $name : null;
	}

	/**
	 * Whether the stored file exists as a regular, readable file.
	 *
	 * @param string $name A stored name.
	 */
	public static function readable( string $name ): bool {
		$path = self::path( $name );
		return null !== $path && is_file( $path ) && is_readable( $path );
	}

	/**
	 * Delete a valid stored name; false (touching nothing) for anything else.
	 *
	 * @param string $name A stored name.
	 */
	public static function delete( string $name ): bool {
		$path = self::path( $name );
		if ( null === $path || ! is_file( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- wp_delete_file filters the path; this one must not be redirected.
		return @unlink( $path );
	}

	/**
	 * Up to $limit names, ascending, after $after, that the clean-up may delete when no row names them:
	 * our two name patterns, a regular file (not a link), readable age, more than a day old.
	 *
	 * @param string $after Cursor: the last name examined ('' to start).
	 * @param int    $limit How many at most.
	 * @return string[]
	 */
	public static function candidates( string $after, int $limit ): array {
		$dir = self::dir();
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable folder lists nothing.
		$all = is_dir( $dir ) ? @scandir( $dir ) : false;
		if ( ! is_array( $all ) ) {
			return array();
		}
		$found = array();
		foreach ( $all as $name ) {
			if ( strcmp( $name, $after ) <= 0 || ! self::is_valid_name( $name ) ) {
				continue;
			}
			$path = $dir . '/' . $name;
			$time = ! is_link( $path ) && is_file( $path ) ? @filemtime( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $time && time() - $time > DAY_IN_SECONDS ) {
				$found[] = $name;
				if ( count( $found ) >= $limit ) {
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Remove the folder and everything in it, other people's files included (SPEC §14); true when it is gone.
	 */
	public static function remove_all(): bool {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			return true;
		}
		// The direct class, not WP_Filesystem(): the store is written directly (put(), write_guard()), and on a
		// host whose method needs credentials, WP_Filesystem() would fail without asking and leave every file.
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$filesystem = new \WP_Filesystem_Direct( null );
		$filesystem->rmdir( $dir, true );
		return ! is_dir( $dir );
	}

	/**
	 * Write a guard file only when it is missing.
	 *
	 * @param string $path    Where.
	 * @param string $content What.
	 */
	private static function write_guard( string $path, string $content ): void {
		if ( ! file_exists( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
			@file_put_contents( $path, $content );
		}
	}
}
