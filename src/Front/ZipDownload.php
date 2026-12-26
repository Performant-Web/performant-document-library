<?php
/**
 * Several documents as one zip (SPEC F11).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Counter;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_Query;
use WP_User;

/**
 * The F11 request: decide() runs F11's table and sends nothing; send() writes a "stored" zip by hand, so no file is made and memory does not grow with the files.
 */
class ZipDownload {

	const MAX_IDS = 10;

	/**
	 * On init: do nothing at all unless the request is ours.
	 */
	public static function handle(): void {
		if ( ! isset( $_GET['perfdocs_zip'] ) || isset( $_GET['perfdocs_doc'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- a public, read-only link.
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the constant page caches look for.
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$user   = wp_get_current_user();
		$answer = self::decide(
			wp_unslash( $_GET ), // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field in decide().
			$method,
			$user->exists() ? $user : null
		);
		self::count( $answer, $method, $agent );
		self::send( $answer, $method );
	}

	/**
	 * Count each version of a 200 that F2's rules count for this request, one download per version.
	 *
	 * @param Answer $answer The decision.
	 * @param string $method Request method.
	 * @param string $agent  The user agent.
	 */
	public static function count( Answer $answer, string $method, string $agent ): void {
		if ( 200 !== $answer->status ) {
			return;
		}
		foreach ( $answer->entries as $entry ) {
			$doc_id     = (int) $entry['doc_id'];
			$version_id = (int) $entry['version_id'];
			if ( Counter::should_count( $method, $answer->is_manager, $agent, $doc_id, $version_id ) ) {
				Counter::count( $doc_id, $version_id );
			}
		}
	}

	/**
	 * The zip limit in force: the filter, kept between 1 MB and 1,000 MB.
	 */
	public static function limit(): int {
		$bytes = (int) apply_filters( 'perfdocs_zip_max_bytes', 500 * MB_IN_BYTES );
		return max( MB_IN_BYTES, min( 1000 * MB_IN_BYTES, $bytes ) );
	}

	/**
	 * Lines 1 to 7 of F11's table, the first match deciding.
	 *
	 * @param array<string,mixed> $get    The query string.
	 * @param string              $method Request method.
	 * @param WP_User|null        $user   The requester, null when logged out.
	 */
	public static function decide( array $get, string $method, ?WP_User $user ): Answer {
		if ( ! in_array( strtoupper( $method ), array( 'GET', 'HEAD' ), true ) ) {
			return new Answer( 405, array( 'Allow' => 'GET, HEAD' ) );
		}
		$ids = self::ids( $get['perfdocs_zip'] ?? '' );
		if ( null === $ids ) {
			return new Answer( 404 );
		}
		$manager = Access::is_manager( $user );
		$posts   = self::posts( $ids );
		if ( count( $posts ) !== count( $ids ) || isset( $get['v'] ) ) {
			return new Answer( 404 );
		}
		$members = false;
		foreach ( $ids as $id ) {
			$post = $posts[ $id ];
			if ( ( ! DocumentType::is_published( $post ) || Expiry::is_expired( $id ) ) && ! $manager ) {
				return new Answer( 404 );
			}
			if ( null !== $user && ! Access::allows( $id, $user ) ) {
				return new Answer( 404 );
			}
			$members = $members || 'public' !== DocumentType::access( $id );
		}
		if ( $members && null === $user ) {
			$login           = new Answer( 302 );
			$login->location = wp_login_url( add_query_arg( 'perfdocs_zip', implode( ',', $ids ), home_url( '/' ) ) );
			return $login;
		}
		return self::zip_answer( $ids, $manager );
	}

	/**
	 * The ids, duplicates dropped; null when the list is empty, too long or has a bad item.
	 *
	 * @param mixed $raw The perfdocs_zip value.
	 * @return int[]|null
	 */
	private static function ids( $raw ): ?array {
		$items = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) || 1 !== preg_match( '/^[1-9][0-9]*$/', $item ) ) {
				return null;
			}
		}
		$items = array_values( array_unique( $items ) );
		if ( ! $items || count( $items ) > self::MAX_IDS ) {
			return null;
		}
		return array_map( 'intval', $items );
	}

	/**
	 * The documents in one query (their meta primed in one more), keyed by id; other post types are simply absent.
	 *
	 * @param int[] $ids Ids.
	 * @return array<int,\WP_Post>
	 */
	private static function posts( array $ids ): array {
		$query = new WP_Query(
			array(
				'post__in'               => $ids,
				'post_type'              => DocumentType::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page'         => self::MAX_IDS,
				'orderby'                => 'post__in',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => true,
			)
		);
		$out   = array();
		foreach ( (array) $query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$out[ $post->ID ] = $post;
			}
		}
		return $out;
	}

	/**
	 * Lines 5 to 7: the files, the limit, the 200.
	 *
	 * @param int[] $ids     Ids.
	 * @param bool  $manager Whether the requester manages.
	 */
	private static function zip_answer( array $ids, bool $manager ): Answer {
		$rows = Versions::current_for( $ids );
		if ( is_wp_error( $rows ) ) {
			return new Answer( 404 );
		}
		$missing = false;
		foreach ( $ids as $id ) {
			$row = isset( $rows[ $id ] ) ? (array) $rows[ $id ] : null;
			if ( null === $row || ! Store::readable( (string) $row['stored_name'] ) ) {
				$missing = true;
				if ( null !== $row && Status::add_missing( (int) $row['id'] ) ) {
					Events::failure(
						'file_missing',
						array(
							'document' => $id,
							'version'  => (int) $row['number'],
						)
					);
				}
			}
		}
		if ( $missing ) {
			return new Answer( 404 );
		}
		$entries = self::entries( $ids, $rows );
		$total   = array_sum( array_column( $entries, 'size' ) );
		if ( $total > self::limit() ) {
			return new Answer( 404 );
		}
		$answer             = new Answer(
			200,
			array(
				'Content-Type'           => 'application/zip',
				'Content-Disposition'    => 'attachment; filename="documents.zip"',
				'Content-Length'         => (string) self::length( $entries ),
				'X-Content-Type-Options' => 'nosniff',
				'X-Robots-Tag'           => 'noindex',
				'Accept-Ranges'          => 'none',
			)
		);
		$answer->entries    = $entries;
		$answer->is_manager = $manager;
		return $answer;
	}

	/**
	 * One entry per document, in the order asked, with unique names.
	 *
	 * @param int[]             $ids  Ids.
	 * @param array<int,object> $rows Current versions by document.
	 * @return array<int,array<string,mixed>>
	 */
	private static function entries( array $ids, array $rows ): array {
		$used    = array();
		$entries = array();
		foreach ( $ids as $id ) {
			$row  = (array) $rows[ $id ];
			$path = (string) Store::path( (string) $row['stored_name'] );
			clearstatcache( true, $path );
			$entries[] = array(
				'name'       => self::unique_name( (string) $row['file_name'], $used ),
				'path'       => $path,
				'size'       => (int) filesize( $path ),
				'crc'        => (int) hexdec( (string) hash_file( 'crc32b', $path ) ),
				'dos_time'   => 0,
				'dos_date'   => self::dos_date( (string) ( $row['version_date'] ?? '' ) ),
				'doc_id'     => $id,
				'version_id' => (int) $row['id'],
			);
		}
		return $entries;
	}

	/**
	 * The version's date as a DOS date (no earlier than 1980).
	 *
	 * @param string $date The version date.
	 */
	private static function dos_date( string $date ): int {
		$time  = strtotime( substr( $date, 0, 10 ) . ' 00:00:00 UTC' );
		$parts = getdate( false === $time ? 315532800 : max( 315532800, $time ) );
		return ( ( $parts['year'] - 1980 ) << 9 ) | ( $parts['mon'] << 5 ) | $parts['mday'];
	}

	/**
	 * A name not used yet (compared without case): name.ext, name (2).ext, name (3).ext.
	 *
	 * @param string             $name The cleaned file name.
	 * @param array<string,bool> $used Lower-cased names taken so far.
	 */
	private static function unique_name( string $name, array &$used ): string {
		$dot  = strrpos( $name, '.' );
		$stem = false === $dot || 0 === $dot ? $name : substr( $name, 0, $dot );
		$ext  = $stem === $name ? '' : substr( $name, strlen( $stem ) );
		$try  = $name;
		$n    = 2;
		while ( isset( $used[ mb_strtolower( $try ) ] ) ) {
			$try = $stem . ' (' . $n . ')' . $ext;
			++$n;
		}
		$used[ mb_strtolower( $try ) ] = true;
		return $try;
	}

	/**
	 * The exact size of the whole zip.
	 *
	 * @param array<int,array<string,mixed>> $entries The entries.
	 */
	private static function length( array $entries ): int {
		$sum = 22;
		foreach ( $entries as $e ) {
			$sum += 30 + 46 + 2 * strlen( (string) $e['name'] ) + (int) $e['size'];
		}
		return $sum;
	}

	/**
	 * A local file header.
	 *
	 * @param array<string,mixed> $e The entry.
	 */
	public static function local_header( array $e ): string {
		return pack( 'VvvvvvVVVvv', 0x04034b50, 10, 0x0800, 0, $e['dos_time'], $e['dos_date'], $e['crc'], $e['size'], $e['size'], strlen( (string) $e['name'] ), 0 ) . $e['name'];
	}

	/**
	 * A central directory record.
	 *
	 * @param array<string,mixed> $e      The entry.
	 * @param int                 $offset Where its local header starts.
	 */
	private static function central_record( array $e, int $offset ): string {
		return pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 10, 0x0800, 0, $e['dos_time'], $e['dos_date'], $e['crc'], $e['size'], $e['size'], strlen( (string) $e['name'] ), 0, 0, 0, 0, 0, $offset ) . $e['name'];
	}

	/**
	 * Send an answer and end the request.
	 *
	 * @param Answer $answer The decision.
	 * @param string $method Request method.
	 */
	public static function send( Answer $answer, string $method = 'GET' ): void {
		if ( 200 !== $answer->status ) {
			Download::send( $answer, $method );
			return; // Not reached: send() exits.
		}
		status_header( 200 );
		foreach ( $answer->headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( 'HEAD' !== $method ) {
			self::write( $answer->entries, true );
		}
		exit;
	}

	/**
	 * Write the zip to the output: headers and names from memory, file bytes in chunks.
	 *
	 * @param array<int,array<string,mixed>> $entries       The entries.
	 * @param bool                           $close_buffers Close every output buffer first (false only in tests).
	 */
	public static function write( array $entries, bool $close_buffers ): void {
		if ( $close_buffers ) {
			while ( ob_get_level() ) {
				ob_end_clean();
			}
		}
		if ( function_exists( 'set_time_limit' ) && false === strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		$offset  = 0;
		$central = '';
		foreach ( $entries as $e ) {
			$head     = self::local_header( $e );
			$central .= self::central_record( $e, $offset );
			echo $head; // phpcs:ignore WordPress.Security.EscapeOutput -- zip bytes, not markup.
			Download::stream( (string) $e['path'], false );
			$offset += strlen( $head ) + (int) $e['size'];
		}
		echo $central, pack( 'VvvvvVVv', 0x06054b50, 0, 0, count( $entries ), count( $entries ), strlen( $central ), $offset, 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- zip bytes, not markup.
		flush();
	}
}
