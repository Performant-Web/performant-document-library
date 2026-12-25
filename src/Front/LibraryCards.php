<?php
/**
 * The library's grid layout: one card a document (SPEC F7 Grid).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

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
	 */
	public static function render( array $rows, array $card, bool $open, int $columns, array $labels ): string {
		$html = '<ul class="perfdocs-cards perfdocs-cols-' . (int) max( 1, min( 6, $columns ) ) . '" role="list">';
		foreach ( $rows as $row ) {
			$html .= self::card( $row, $card, $open, $labels );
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
	 */
	private static function card( array $row, array $card, bool $open, array $labels ): string {
		$html = '<li class="perfdocs-card"><p class="perfdocs-card__title">' . esc_html( (string) $row['title'] ) . '</p>';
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
}
