<?php
/**
 * A document's own view, with a preview (SPEC F10).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\DocumentType;

/**
 * Prints one listed document in place of the list. Everything printed is escaped here.
 */
class Detail {

	const IMAGE_TYPES = array( 'png', 'jpg', 'jpeg', 'gif', 'webp' );

	/**
	 * Hook up the `noindex` for a view that is not available, and drop the kept read when a document changes.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_noindex' ) );
		foreach ( array( 'clean_post_cache', 'set_current_user', 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( Query::class, 'forget' ) );
		}
	}

	/**
	 * Whether the library shows a document's view and not the list: `detail` on, `dl_doc` a document of ours.
	 *
	 * @param array<string, mixed> $settings Query::settings() output.
	 * @param array<string, mixed> $request  Query::request() output.
	 */
	public static function shows( array $settings, array $request ): bool {
		$id = (int) ( $request['doc'] ?? 0 );
		return ! empty( $settings['detail'] ) && $id > 0 && DocumentType::POST_TYPE === get_post_type( $id );
	}

	/**
	 * The view, or the "not available" text; the same words for every reason.
	 *
	 * @param array<string, mixed> $settings Query::settings() output.
	 * @param array<string, mixed> $request  Query::request() output.
	 */
	public static function render( array $settings, array $request ): string {
		$labels = Library::labels();
		$row    = Query::one( (int) $request['doc'] );
		$back   = '<p class="perfdocs-detail__back"><a href="' . esc_url( Library::page_url( $settings, $request, (int) ( $request['page'] ?? 1 ) ) ) . '">' . esc_html( $labels['back'] ) . '</a></p>';
		if ( ! $row ) {
			return '<p>' . esc_html( $labels['not_available'] ) . '</p>' . $back;
		}
		$html  = '<article class="perfdocs-detail"><h2>' . esc_html( (string) $row['title'] ) . '</h2>';
		$html .= '<p class="perfdocs-detail__description">' . nl2br( esc_html( (string) $row['description'] ) ) . '</p>';
		foreach ( array( 'category', 'type', 'version', 'date', 'file' ) as $item ) {
			$value = LibraryTable::value( $row, $item );
			if ( '' !== $value ) {
				$html .= '<p class="perfdocs-detail__' . $item . '">' . esc_html( $labels[ 'col_' . $item ] . ': ' . $value ) . '</p>';
			}
		}
		$details = LibraryTable::details( $row );
		$html   .= '' === $details ? '' : '<p class="perfdocs-detail__details">' . $details . '</p>';
		$open    = (bool) $settings['open_in_browser'];
		$html   .= '<p class="perfdocs-detail__download">' . LibraryTable::link( $row, $open, $labels ) . '</p>';
		return $html . self::preview( $row, $open, $labels ) . '</article>' . $back;
	}

	/**
	 * An image shows itself; a PDF gets the "Open" link; nothing is embedded and nothing is made smaller.
	 *
	 * @param array<string, mixed>  $row    Row.
	 * @param bool                  $open   The download link already opens in the browser.
	 * @param array<string, string> $labels Labels.
	 */
	private static function preview( array $row, bool $open, array $labels ): string {
		$ext = strtolower( (string) $row['ext'] );
		if ( empty( $row['readable'] ) ) {
			return '';
		}
		$inner = '';
		if ( in_array( $ext, self::IMAGE_TYPES, true ) ) {
			$inner = '<img src="' . esc_url( add_query_arg( 'view', 1, (string) $row['link'] ) ) . '" alt="' . esc_attr( (string) $row['title'] ) . '" loading="lazy">';
		} elseif ( 'pdf' === $ext && ! $open ) {
			$inner = '<p>' . LibraryTable::link( $row, true, $labels ) . '</p>';
		}
		if ( '' === $inner ) {
			return '';
		}
		return '<div class="perfdocs-detail__preview"><h3 class="screen-reader-text">' . esc_html( $labels['preview'] ) . '</h3>' . $inner . '</div>';
	}

	/**
	 * On a page that holds a library, a `dl_doc` that is not listed for this visitor asks robots to stay away.
	 */
	public static function maybe_noindex(): void {
		// phpcs:ignore WordPress.Security.NonceVerification -- a public, read-only check of the address.
		$doc  = isset( $_GET['dl_doc'] ) && is_scalar( $_GET['dl_doc'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['dl_doc'] ) ) ) : '';
		$page = get_queried_object();
		if ( 1 !== preg_match( '/^[0-9]{1,9}$/', $doc ) || ! $page instanceof \WP_Post ) {
			return;
		}
		if ( ! has_block( Embed::BLOCK, $page ) && ! has_shortcode( $page->post_content, 'performant_document_library' ) ) {
			return;
		}
		if ( null === Query::one( (int) $doc ) ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
	}
}
