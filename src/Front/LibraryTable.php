<?php
/**
 * The library's table: header, rows and each row's link (SPEC F4 The table).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

/**
 * Prints the table from Query::run() rows. Everything printed is escaped here.
 */
class LibraryTable {

	/**
	 * The table.
	 *
	 * @param array<int, array<string, mixed>> $rows    Query::run() rows.
	 * @param string[]                         $columns The block's columns, in order.
	 * @param bool                             $open    Open PDFs and images in the browser.
	 * @param array<string, string>            $labels  Labels.
	 * @param int                              $zip     The library's zip form number (F11); 0 for no checkboxes.
	 */
	public static function render( array $rows, array $columns, bool $open, array $labels, int $zip = 0 ): string {
		if ( in_array( 'details', $columns, true ) && ! array_filter( array_column( $rows, 'details' ) ) ) {
			$columns = array_values( array_diff( $columns, array( 'details' ) ) );
		}
		$html = '<table class="perfdocs-table"><thead><tr>'
			. ( $zip ? '<th scope="col"><span class="screen-reader-text">' . esc_html( $labels['zip_col'] ) . '</span></th>' : '' )
			. '<th scope="col">' . esc_html( $labels['col_title'] ) . '</th>';
		foreach ( $columns as $column ) {
			$html .= '<th scope="col">' . esc_html( $labels[ 'col_' . $column ] ) . '</th>';
		}
		$html .= '<th scope="col"><span class="screen-reader-text">' . esc_html( $labels['download'] ) . '</span></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= self::row( $row, $columns, $open, $labels, $zip );
		}
		return $html . '</tbody></table>';
	}

	/**
	 * One row.
	 *
	 * @param array<string, mixed>  $row     Row.
	 * @param string[]              $columns Columns.
	 * @param bool                  $open    Open in the browser.
	 * @param array<string, string> $labels  Labels.
	 * @param int                   $zip     Zip form number; 0 for none.
	 */
	private static function row( array $row, array $columns, bool $open, array $labels, int $zip = 0 ): string {
		$description = self::description( $row );
		$title       = '<td data-label="' . esc_attr( $labels['col_title'] ) . '">' . self::title( $row )
			. ( '' === $description ? '' : '<p>' . esc_html( $description ) . '</p>' ) . '</td>';
		$cells       = '';
		foreach ( $columns as $column ) {
			$cell   = 'details' === $column ? self::details( $row ) : esc_html( self::value( $row, $column ) );
			$cells .= '<td data-label="' . esc_attr( $labels[ 'col_' . $column ] ) . '">' . $cell . '</td>';
		}
		$cells .= '<td data-label="' . esc_attr( $labels['download'] ) . '">' . self::link( $row, $open, $labels ) . '</td>';
		$select = $zip ? '<td data-label="' . esc_attr( $labels['zip_col'] ) . '">' . self::checkbox( $row, $zip, $labels ) . '</td>' : '';
		return '<tr>' . $select . $title . $cells . '</tr>';
	}

	/**
	 * A document's zip checkbox, tied to the library's second form (F11).
	 *
	 * @param array<string, mixed>  $row    Row.
	 * @param int                   $zip    Zip form number.
	 * @param array<string, string> $labels Labels.
	 */
	public static function checkbox( array $row, int $zip, array $labels ): string {
		return '<input type="checkbox" name="perfdocs_zip[]" value="' . (int) $row['id'] . '" form="perfdocs-zip-' . $zip . '" aria-label="'
			. esc_attr( sprintf( $labels['zip_select'], (string) $row['title'] ) ) . '">';
	}

	/**
	 * The title, a link to the document's own view when the library has one (F10).
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function title( array $row ): string {
		$title = esc_html( (string) $row['title'] );
		return empty( $row['detail_url'] ) ? $title : '<a href="' . esc_url( (string) $row['detail_url'] ) . '">' . $title . '</a>';
	}

	/**
	 * The description as the table and the cards print it: tags stripped, 40 words.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function description( array $row ): string {
		return wp_trim_words( wp_strip_all_tags( (string) $row['description'] ), 40 );
	}

	/**
	 * The text of one cell.
	 *
	 * @param array<string, mixed> $row    Row.
	 * @param string               $column Column name.
	 */
	public static function value( array $row, string $column ): string {
		switch ( $column ) {
			case 'category':
				return implode( ', ', (array) $row['categories'] );
			case 'type':
				return implode( ', ', (array) $row['types'] );
			case 'version':
				return (string) $row['version'];
			case 'date':
				return '' === $row['date'] ? '' : (string) mysql2date( get_option( 'date_format' ), $row['date'] );
			default:
				return self::file( $row );
		}
	}

	/**
	 * The extra details, "name: value" each, joined by a line break; escaped.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function details( array $row ): string {
		$lines = array();
		foreach ( (array) ( $row['details'] ?? array() ) as $detail ) {
			$lines[] = esc_html( $detail['name'] ) . ': ' . esc_html( $detail['value'] );
		}
		return implode( '<br>', $lines );
	}

	/**
	 * "PDF, 1.2 MB".
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function file( array $row ): string {
		$parts = array_filter(
			array(
				strtoupper( (string) $row['ext'] ),
				$row['size'] > 0 ? (string) size_format( (int) $row['size'], 1 ) : '',
			)
		);
		return implode( ', ', $parts );
	}

	/**
	 * The download or open link, through the `perfdocs_row_link` filter.
	 *
	 * @param array<string, mixed>  $row    Row.
	 * @param bool                  $open   Open in the browser.
	 * @param array<string, string> $labels Labels.
	 */
	public static function link( array $row, bool $open, array $labels ): string {
		$viewable = $open && in_array( strtolower( (string) $row['ext'] ), Library::OPEN_TYPES, true );
		$href     = $viewable ? add_query_arg( 'view', 1, $row['link'] ) : (string) $row['link'];
		$file     = self::file( $row );
		$name     = (string) $row['title'] . ( '' === $file ? '' : ' (' . $file . ')' );
		$aria     = sprintf( $viewable ? $labels['open_aria'] : $labels['download_aria'], $name );
		$html     = '<a href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $aria ) . '">' . esc_html( $viewable ? $labels['open'] : $labels['download'] ) . '</a>';
		$data     = array(
			'id'    => $row['id'],
			'title' => $row['title'],
			'ext'   => $row['ext'],
			'size'  => $row['size'],
			'link'  => $href,
		);
		return (string) apply_filters( 'perfdocs_row_link', $html, $data );
	}
}
