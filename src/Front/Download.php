<?php
/**
 * The stable link: the only way a file leaves the site (SPEC F2).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Counter;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_User;

/**
 * The ten lines of F2's table are run by decide(), which sends nothing; send() sends the answer and ends the request.
 */
class Download {

	const CHUNK = 65536;

	const INLINE_TYPES = array( 'pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp' );

	/**
	 * On init: do nothing at all unless the request is ours.
	 */
	public static function handle(): void {
		if ( ! isset( $_GET['perfdocs_doc'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- a public, read-only link.
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the constant page caches look for.
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$match  = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		$user   = wp_get_current_user();
		$answer = self::decide( wp_unslash( $_GET ), $method, $user->exists() ? $user : null, array( 'If-None-Match' => $match ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field in decide().
		if ( 200 === $answer->status && Counter::should_count( $method, $answer->is_manager, $agent, $answer->doc_id, $answer->version_id ) ) {
			Counter::count( $answer->doc_id, $answer->version_id );
		}
		self::send( $answer, $method );
	}

	/**
	 * Lines 1 to 10 of F2's table, the first match deciding.
	 *
	 * @param array<string,mixed>  $get     The query string.
	 * @param string               $method  Request method.
	 * @param WP_User|null         $user    The requester, null when logged out.
	 * @param array<string,string> $headers Request headers (If-None-Match).
	 */
	public static function decide( array $get, string $method, ?WP_User $user, array $headers ): Answer {
		if ( ! in_array( strtoupper( $method ), array( 'GET', 'HEAD' ), true ) ) {
			return new Answer( 405, array( 'Allow' => 'GET, HEAD' ) );
		}
		$id      = $get['perfdocs_doc'] ?? '';
		$post    = is_string( $id ) && 1 === preg_match( '/^[1-9][0-9]*$/', $id ) ? get_post( (int) $id ) : null;
		$manager = null !== $user && $user->has_cap( DocumentType::capability() );
		if ( ! $post || DocumentType::POST_TYPE !== $post->post_type ) {
			return new Answer( 404 );
		}
		$has_v = isset( $get['v'] );
		if ( ( ! DocumentType::is_published( $post ) || $has_v ) && ! $manager ) {
			return new Answer( 404 );
		}
		$doc_id = (int) $post->ID;
		if ( ! $manager && Expiry::is_expired( $doc_id ) ) {
			return new Answer( 404 ); // Line 3b: past its end date.
		}
		$access = DocumentType::access( $doc_id );
		if ( 'public' !== $access && null === $user ) {
			$login           = new Answer( 302 );
			$login->location = wp_login_url( self::link( $doc_id ) );
			return $login;
		}
		return self::file_answer( $doc_id, $get, $has_v, $manager, $access, (string) ( $headers['If-None-Match'] ?? '' ) );
	}

	/**
	 * Lines 5 and 7 to 10: the version, the file, the caching, the 200.
	 *
	 * @param int                 $doc_id  Document.
	 * @param array<string,mixed> $get     Query string.
	 * @param bool                $has_v   Whether v was sent.
	 * @param bool                $manager Whether the requester manages.
	 * @param string              $access  public or members.
	 * @param string              $etag_in If-None-Match.
	 */
	private static function file_answer( int $doc_id, array $get, bool $has_v, bool $manager, string $access, string $etag_in ): Answer {
		$number = $has_v && is_string( $get['v'] ) && 1 === preg_match( '/^[1-9][0-9]*$/', $get['v'] ) ? (int) $get['v'] : 0;
		if ( $has_v && ! $number ) {
			return new Answer( 404 );
		}
		$row = $has_v ? Versions::kept_by_number( $doc_id, $number ) : Versions::current( $doc_id );
		if ( ! is_object( $row ) || is_wp_error( $row ) ) {
			return new Answer( 404 );
		}
		$row = (array) $row;
		if ( ! Store::readable( (string) $row['stored_name'] ) ) {
			if ( Status::add_missing( (int) $row['id'] ) ) {
				Events::failure(
					'file_missing',
					array(
						'document' => $doc_id,
						'version'  => (int) $row['number'],
					)
				);
			}
			return new Answer( 404 );
		}
		$etag = '"' . $row['sha256'] . '"';
		if ( self::etag_matches( $etag_in, $etag ) ) {
			return new Answer( 304, array( 'ETag' => $etag ) );
		}
		$path = (string) Store::path( (string) $row['stored_name'] );
		clearstatcache( true, $path );
		$inline = isset( $get['view'] ) && '1' === $get['view'] && in_array( strtolower( (string) $row['ext'] ), self::INLINE_TYPES, true );
		$answer = new Answer(
			200,
			array(
				'Content-Type'           => Upload::type_for( (string) $row['ext'] ),
				'Content-Length'         => (string) filesize( $path ),
				'Content-Disposition'    => self::disposition( (string) $row['file_name'], $inline ),
				'ETag'                   => $etag,
				'X-Content-Type-Options' => 'nosniff',
				'Accept-Ranges'          => 'none',
			)
		);
		if ( 'members' === $access || $has_v ) {
			$answer->headers['X-Robots-Tag'] = 'noindex';
		}
		$answer->version    = $row;
		$answer->version_id = (int) $row['id'];
		$answer->path       = $path;
		$answer->doc_id     = $doc_id;
		$answer->is_manager = $manager;
		return $answer;
	}

	/**
	 * Whether If-None-Match names this ETag.
	 *
	 * @param string $header The request header.
	 * @param string $etag   The ETag, quoted.
	 */
	private static function etag_matches( string $header, string $etag ): bool {
		foreach ( explode( ',', $header ) as $candidate ) {
			if ( trim( $candidate ) === $etag ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The stable link of a document.
	 *
	 * @param int $doc_id Document ID.
	 */
	public static function link( int $doc_id ): string {
		return add_query_arg( 'perfdocs_doc', $doc_id, home_url( '/' ) );
	}

	/**
	 * Content-Disposition as RFC 6266 describes: an ASCII copy, then the real name.
	 *
	 * @param string $file_name The name shown to the visitor.
	 * @param bool   $inline    Show in the browser.
	 */
	public static function disposition( string $file_name, bool $inline ): string {
		$ascii = preg_replace( '/[^\x20-\x7E]|["\\\\]/u', '_', $file_name );
		if ( null === $ascii ) {
			$ascii = preg_replace( '/[^\x20-\x7E]|["\\\\]/', '_', $file_name );
		}
		return ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $file_name );
	}

	/**
	 * Send an answer and end the request.
	 *
	 * @param Answer $answer The decision.
	 * @param string $method Request method.
	 */
	public static function send( Answer $answer, string $method = 'GET' ): void {
		self::send_headers( $answer );
		if ( 302 === $answer->status ) {
			wp_safe_redirect( $answer->location, 302 );
		} elseif ( 404 === $answer->status ) {
			add_filter( 'nocache_headers', array( self::class, 'nocache_headers' ) );
			wp_die( 'This document is not available.', '', array( 'response' => 404 ) );
		} elseif ( 200 === $answer->status && 'HEAD' !== $method ) {
			self::stream( $answer->path );
		}
		exit;
	}

	/**
	 * Keep our Cache-Control when wp_die() sets its own.
	 *
	 * @return array<string,string>
	 */
	public static function nocache_headers(): array {
		return array( 'Cache-Control' => 'private, no-cache' );
	}

	/**
	 * Status and headers.
	 *
	 * @param Answer $answer The decision.
	 */
	private static function send_headers( Answer $answer ): void {
		status_header( $answer->status );
		foreach ( $answer->headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}

	/**
	 * Send a file's bytes in chunks, never reading it into memory.
	 *
	 * @param string $path          The file.
	 * @param bool   $close_buffers Close every output buffer first (false only in tests, which hold their own).
	 */
	public static function stream( string $path, bool $close_buffers = true ): void {
		if ( $close_buffers ) {
			while ( ob_get_level() ) {
				ob_end_clean();
			}
		}
		// No ini_set( 'zlib.output_compression' ): the WordPress.org rules forbid it (SPEC §15.2 records this).
		if ( function_exists( 'set_time_limit' ) && false === strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		// Not readfile(): it maps the whole file and hands it to the output layer in one write, so memory would follow the file's size.
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streaming is the point.
		if ( false === $handle ) {
			return;
		}
		while ( ! feof( $handle ) ) {
			echo fread( $handle, self::CHUNK ); // phpcs:ignore WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions -- file bytes, not markup.
			flush();
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
