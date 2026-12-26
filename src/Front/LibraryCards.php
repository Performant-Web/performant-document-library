<?php
/**
 * The library's grid layout: one card a document (SPEC F7 Grid).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\DocumentType;
use WP_Term;

/**
 * Prints cards from Query::run() rows. Everything printed is escaped here.
 */
class LibraryCards {

	/**
	 * The cards.
	 *
	 * @param array<int, array<string, mixed>> $rows    Query::run() rows.
	 * @param string[]                         $card    The card items, in order.
	 * @param bool                             $open    Open PDFs and images in the browser.
	 * @param int                              $columns Columns, 1 to 6.
	 * @param array<string, string>            $labels  Labels.
	 * @param int                              $zip     The library's zip form number (F11); 0 for no checkboxes.
	 */
	public static function render( array $rows, array $card, bool $open, int $columns, array $labels, int $zip = 0 ): string {
		$html = '<ul class="perfdocs-cards perfdocs-cols-' . (int) max( 1, min( 6, $columns ) ) . '" role="list">';
		foreach ( $rows as $row ) {
			$html .= self::card( $row, $card, $open, $labels, $zip );
		}
		return $html . '</ul>';
	}

	/**
	 * One card. No heading element: the library can sit under any heading level.
	 *
	 * @param array<string, mixed>  $row    Row.
	 * @param string[]              $card   Items.
	 * @param bool                  $open   Open in the browser.
	 * @param array<string, string> $labels Labels.
	 * @param int                   $zip    Zip form number; 0 for none.
	 */
	private static function card( array $row, array $card, bool $open, array $labels, int $zip = 0 ): string {
		$html = '<li class="perfdocs-card">' . ( $zip ? '<p class="perfdocs-card__select">' . LibraryTable::checkbox( $row, $zip, $labels ) . '</p>' : '' )
			. '<p class="perfdocs-card__title">' . LibraryTable::title( $row ) . '</p>';
		foreach ( $card as $item ) {
			$text = self::item( $row, $item, $labels );
			if ( '' !== $text ) {
				$html .= '<p class="perfdocs-card__' . esc_attr( $item ) . '">' . $text . '</p>';
			}
		}
		return $html . LibraryTable::link( $row, $open, $labels ) . '</li>';
	}

	/**
	 * One item as escaped HTML; '' when the row has no value.
	 *
	 * @param array<string, mixed>  $row    Row.
	 * @param string                $item   Item name.
	 * @param array<string, string> $labels Labels.
	 */
	private static function item( array $row, string $item, array $labels ): string {
		if ( 'description' === $item ) {
			return esc_html( LibraryTable::description( $row ) );
		}
		if ( 'details' === $item ) {
			return LibraryTable::details( $row );
		}
		$value = LibraryTable::value( $row, $item );
		return '' === $value ? '' : esc_html( $labels[ 'col_' . $item ] . ': ' . $value );
	}

	/**
	 * What the folders layout adds above the documents: the path and the folder cards (F7 Folders).
	 *
	 * @param array<string, mixed>  $settings Cleaned settings.
	 * @param array<string, mixed>  $request  Cleaned request.
	 * @param array<string, string> $labels   Labels.
	 * @param callable              $url      Folder term id (0 for the top) => address.
	 * @return array{mode: string, head: string, folders: string, listed: bool}
	 */
	public static function view( array $settings, array $request, array $labels, callable $url ): array {
		$mode = Query::folder_mode( $settings, $request );
		$out  = array(
			'mode'    => $mode,
			'head'    => '',
			'folders' => '',
			'listed'  => true,
		);
		if ( 'search' === $mode ) {
			$out['head'] = self::path( array( array( $labels['all_documents'], '' ) ), $labels );
			return $out;
		}
		$terms = array();
		// The terms first: reading them primes the term cache the counts' second query uses.
		foreach ( Query::terms( DocumentType::CATEGORY, $settings ) as $term ) {
			$terms[ $term->term_id ] = $term;
		}
		$counts = Query::folder_counts( $settings );
		$cat    = (int) $request['cat'];
		if ( 'cat' === $mode ) {
			$out['listed'] = ! empty( $counts[ $cat ] );
			$out['head']   = self::path( self::parts( $terms, $cat, $labels, $url ), $labels );
			$level         = array_filter( $terms, static fn( WP_Term $term ): bool => $cat === $term->parent );
		} else {
			$own           = array_map( 'intval', (array) $settings['categories'] );
			$level         = array_filter( $terms, static fn( WP_Term $term ): bool => $own ? in_array( $term->term_id, $own, true ) : 0 === $term->parent );
			$out['listed'] = (bool) array_filter( $counts );
		}
		$items = array();
		foreach ( $level as $term ) {
			if ( ! empty( $counts[ $term->term_id ] ) ) {
				$items[] = array( $term->name, $counts[ $term->term_id ], $url( $term->term_id ) );
			}
		}
		usort( $items, static fn( array $a, array $b ): int => strcasecmp( $a[0], $b[0] ) );
		$out['folders'] = $items ? self::folders( $items, (int) $settings['grid_columns'], $labels ) : '';
		return $out;
	}

	/**
	 * The path parts for a folder: All documents, its ancestors (within the library's own categories), itself.
	 *
	 * @param array<int, WP_Term>   $terms  The library's categories by id.
	 * @param int                   $cat    The folder.
	 * @param array<string, string> $labels Labels.
	 * @param callable              $url    Term id => address.
	 * @return array<int, array{0: string, 1: string}> Name and address ('' for the last part).
	 */
	private static function parts( array $terms, int $cat, array $labels, callable $url ): array {
		$chain = array();
		for ( $at = $cat, $guard = 0; isset( $terms[ $at ] ) && $guard < 50; $at = $terms[ $at ]->parent, ++$guard ) {
			array_unshift( $chain, $terms[ $at ] );
		}
		$parts = array( array( $labels['all_documents'], $url( 0 ) ) );
		foreach ( $chain as $index => $term ) {
			$parts[] = array( $term->name, count( $chain ) - 1 === $index ? '' : $url( $term->term_id ) );
		}
		return $parts;
	}

	/**
	 * The path: each part but the last a link.
	 *
	 * @param array<int, array{0: string, 1: string}> $parts  Name and address.
	 * @param array<string, string>                   $labels Labels.
	 */
	private static function path( array $parts, array $labels ): string {
		$html = array();
		foreach ( $parts as $part ) {
			$html[] = '' === $part[1] ? '<span aria-current="page">' . esc_html( $part[0] ) . '</span>' : '<a href="' . esc_url( $part[1] ) . '">' . esc_html( $part[0] ) . '</a>';
		}
		return '<nav class="perfdocs-path" aria-label="' . esc_attr( $labels['folders'] ) . '">' . implode( ' / ', $html ) . '</nav>';
	}

	/**
	 * The folder cards: one link each, its text the name and the number of documents.
	 *
	 * @param array<int, array{0: string, 1: int, 2: string}> $items   Name, number, address.
	 * @param int                                             $columns Columns, 1 to 6.
	 * @param array<string, string>                           $labels  Labels.
	 */
	private static function folders( array $items, int $columns, array $labels ): string {
		$html = '<ul class="perfdocs-cards perfdocs-cols-' . (int) max( 1, min( 6, $columns ) ) . '" role="list">';
		foreach ( $items as $item ) {
			$count = sprintf( 1 === $item[1] ? $labels['folder_one'] : $labels['folder_count'], number_format_i18n( $item[1] ) );
			$html .= '<li class="perfdocs-folder"><a href="' . esc_url( $item[2] ) . '"><span class="perfdocs-folder__name">' . esc_html( $item[0] ) . '</span> <span class="perfdocs-folder__count">' . esc_html( $count ) . '</span></a></li>';
		}
		return $html . '</ul>';
	}
}
