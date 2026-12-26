<?php
/**
 * The library's markup: form, results region, table, page links and states (SPEC F4).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Rest;
use WP_Term;

/**
 * Prints the library from Front\Query's data. Everything printed is escaped here.
 */
class Library {

	const STYLE = 'perfdocs-library';

	const OPEN_TYPES = array( 'pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp' );

	/**
	 * Libraries with a zip form printed in this request; the next one's number is this plus one (F11).
	 *
	 * @var int
	 */
	private static int $zip_forms = 0;

	/**
	 * Start the zip form numbering again (tests).
	 */
	public static function reset_zip_forms(): void {
		self::$zip_forms = 0;
	}

	/**
	 * The whole library: container, form and results region.
	 *
	 * @param array<string, mixed> $settings Query::settings() output.
	 * @param array<string, mixed> $request  Query::request() output.
	 */
	public static function render( array $settings, array $request ): string {
		if ( Detail::shows( $settings, $request ) ) {
			return '<div class="perfdocs-library">' . Detail::render( $settings, $request ) . '</div>';
		}
		$labels = self::labels();
		$result = Query::run( $settings, $request );
		$view   = self::folder_view( $settings, $request, $labels );
		$inner  = '';
		if ( self::is_empty( $result, $request, $view ) ) {
			$inner = '<p>' . esc_html( $labels['empty'] ) . '</p>';
		} else {
			if ( $settings['zip'] ) {
				$request['zip_form'] = ++self::$zip_forms;
			}
			$inner = self::form( $settings, $request, $labels ) . self::region( $settings, $request, $result, $labels, $view )
				. ( $settings['zip'] ? self::zip_form( (int) $request['zip_form'], $labels ) : '' );
		}
		return '<div class="perfdocs-library" data-perfdocs-library' . self::data( $settings ) . '>' . $inner . '</div>';
	}

	/**
	 * The results region's content only (the REST route returns it).
	 *
	 * @param array<string, mixed> $settings Query::settings() output.
	 * @param array<string, mixed> $request  Query::request() output.
	 */
	public static function results( array $settings, array $request ): string {
		if ( Detail::shows( $settings, $request ) ) {
			return Detail::render( $settings, $request );
		}
		return self::results_html( $settings, $request, Query::run( $settings, $request ) );
	}

	/**
	 * The results region's content for a query already run.
	 *
	 * @param array<string, mixed> $settings Query::settings() output.
	 * @param array<string, mixed> $request  Query::request() output.
	 * @param array<string, mixed> $result   Query::run() output.
	 */
	public static function results_html( array $settings, array $request, array $result ): string {
		if ( Detail::shows( $settings, $request ) ) {
			return Detail::render( $settings, $request );
		}
		$labels = self::labels();
		$view   = self::folder_view( $settings, $request, $labels );
		if ( self::is_empty( $result, $request, $view ) ) {
			return '<p>' . esc_html( $labels['empty'] ) . '</p>';
		}
		return self::inner( $settings, $request, $result, $labels, $view );
	}

	/**
	 * What library.js needs on the container: the route, the settings and, for a logged-in visitor, the nonce.
	 *
	 * @param array<string, mixed> $settings Query::settings() output.
	 */
	private static function data( array $settings ): string {
		$json = wp_json_encode(
			array(
				'categories'      => implode( ',', (array) $settings['categories'] ),
				'types'           => implode( ',', (array) $settings['types'] ),
				'columns'         => implode( ',', (array) $settings['columns'] ),
				'per_page'        => (int) $settings['per_page'],
				'layout'          => (string) $settings['layout'],
				'grid_columns'    => (int) $settings['grid_columns'],
				'card'            => implode( ',', (array) $settings['card'] ),
				'open_in_browser' => $settings['open_in_browser'] ? 1 : 0,
				'per_page_choice' => $settings['per_page_choice'] ? 1 : 0,
			)
		);
		if ( $settings['zip'] ) {
			// library.js sends these back so the swapped rows point at this library's own form.
			$extra = array(
				'zip'      => 1,
				'zip_form' => self::$zip_forms,
			);
			$json  = wp_json_encode( (array) json_decode( (string) $json, true ) + $extra );
		}
		if ( $settings['detail'] ) {
			// The page's own address, so the title links in the REST answer point at the page and not at the route.
			$extra = array(
				'detail' => 1,
				'from'   => self::base_url( true ),
			);
			$json  = wp_json_encode( (array) json_decode( (string) $json, true ) + $extra );
		}
		$data = ' data-rest="' . esc_url( Rest::url() ) . '" data-settings="' . esc_attr( (string) $json ) . '"';
		return is_user_logged_in() ? $data . ' data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"' : $data;
	}

	/**
	 * Register the stylesheet; Front\Embed enqueues it.
	 */
	public static function style_handle(): string {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, plugins_url( 'assets/library.css', PERFDOCS_FILE ), array(), PERFDOCS_VERSION );
		}
		return self::STYLE;
	}

	/**
	 * Every front-end string, filtered once per request.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$defaults = array(
			'search'         => __( 'Search documents', 'performant-document-library' ),
			'all_categories' => __( 'All categories', 'performant-document-library' ),
			'all_types'      => __( 'All types', 'performant-document-library' ),
			'per_page'       => __( 'Documents per page', 'performant-document-library' ),
			'sort_by'        => __( 'Sort by', 'performant-document-library' ),
			'sort_title'     => __( 'Title', 'performant-document-library' ),
			'sort_newest'    => __( 'Newest', 'performant-document-library' ),
			'submit'         => __( 'Search', 'performant-document-library' ),
			/* translators: 1: first row number, 2: last row number, 3: total. */
			'showing'        => __( 'Showing %1$s–%2$s of %3$s documents', 'performant-document-library' ),
			/* translators: 1: first row number, 2: last row number, 3: total. */
			'showing_one'    => __( 'Showing %1$s–%2$s of %3$s document', 'performant-document-library' ),
			'pages'          => __( 'Pages', 'performant-document-library' ),
			'previous'       => __( 'Previous', 'performant-document-library' ),
			'next'           => __( 'Next', 'performant-document-library' ),
			/* translators: 1: page number, 2: number of pages. */
			'page_of'        => __( 'Page %1$s of %2$s', 'performant-document-library' ),
			'download'       => __( 'Download', 'performant-document-library' ),
			'open'           => __( 'Open', 'performant-document-library' ),
			/* translators: %s: document title and, in brackets, its type and size. */
			'download_aria'  => __( 'Download %s', 'performant-document-library' ),
			/* translators: %s: document title and, in brackets, its type and size. */
			'open_aria'      => __( 'Open %s', 'performant-document-library' ),
			'folders'        => __( 'Folders', 'performant-document-library' ),
			'all_documents'  => __( 'All documents', 'performant-document-library' ),
			/* translators: %s: number of documents. */
			'folder_one'     => __( '%s document', 'performant-document-library' ),
			/* translators: %s: number of documents. */
			'folder_count'   => __( '%s documents', 'performant-document-library' ),
			'empty'          => __( 'No documents are available yet.', 'performant-document-library' ),
			'no_match'       => __( 'No documents match. Clear the search to see all documents.', 'performant-document-library' ),
			'clear'          => __( 'Clear', 'performant-document-library' ),
			'loading'        => __( 'Loading documents…', 'performant-document-library' ),
			'col_title'      => __( 'Title', 'performant-document-library' ),
			'col_category'   => __( 'Categories', 'performant-document-library' ),
			'col_type'       => __( 'Type', 'performant-document-library' ),
			'col_version'    => __( 'Version', 'performant-document-library' ),
			'col_date'       => __( 'Date', 'performant-document-library' ),
			'col_file'       => __( 'File', 'performant-document-library' ),
			'not_available'  => __( 'This document is not available.', 'performant-document-library' ),
			'back'           => __( 'Back to the list', 'performant-document-library' ),
			'preview'        => __( 'Preview', 'performant-document-library' ),
			'col_details'    => __( 'Details', 'performant-document-library' ),
			/* translators: %s: document title. */
			'zip_select'     => __( 'Select %s', 'performant-document-library' ),
			'zip_col'        => __( 'Select', 'performant-document-library' ),
			'zip_button'     => __( 'Download selected (.zip)', 'performant-document-library' ),
			'zip_none'       => __( 'Tick at least one document.', 'performant-document-library' ),
			'zip_max'        => __( 'Up to 10 documents at a time.', 'performant-document-library' ),
		);
		$filtered = apply_filters( 'perfdocs_labels', $defaults );
		// A filter that removes a key gets the default text, not an undefined-index notice.
		return array_map( 'strval', array_merge( $defaults, array_filter( (array) $filtered, 'is_scalar' ) ) );
	}

	/**
	 * Nothing to list for this visitor and nothing searched or chosen.
	 *
	 * @param array<string, mixed>      $result  Query::run() output.
	 * @param array<string, mixed>      $request Request.
	 * @param array<string, mixed>|null $view    Folders view; its folders count as documents.
	 */
	private static function is_empty( array $result, array $request, ?array $view = null ): bool {
		if ( $view && 'top' === $view['mode'] && $view['listed'] ) {
			return false;
		}
		return 0 === $result['total'] && '' === $request['s'] && ! $request['cat'] && ! $request['type'];
	}

	/**
	 * The results region, with its wrapper.
	 *
	 * @param array<string, mixed>      $settings Settings.
	 * @param array<string, mixed>      $request  Request.
	 * @param array<string, mixed>      $result   Query::run() output.
	 * @param array<string, string>     $labels   Labels.
	 * @param array<string, mixed>|null $view     Folders view.
	 */
	private static function region( array $settings, array $request, array $result, array $labels, ?array $view ): string {
		return '<div class="perfdocs-results" aria-live="polite" data-loading="' . esc_attr( $labels['loading'] ) . '">'
			. self::inner( $settings, $request, $result, $labels, $view ) . '</div>';
	}

	/**
	 * Count line, table or no-match text, and page links.
	 *
	 * @param array<string, mixed>      $settings Settings.
	 * @param array<string, mixed>      $request  Request.
	 * @param array<string, mixed>      $result   Query::run() output.
	 * @param array<string, string>     $labels   Labels.
	 * @param array<string, mixed>|null $view     Folders view.
	 */
	private static function inner( array $settings, array $request, array $result, array $labels, ?array $view = null ): string {
		$head = $view ? $view['head'] . $view['folders'] : '';
		if ( $view && 'cat' === $view['mode'] && ! $view['listed'] ) {
			$result['rows'] = array();
			$head           = '';
		}
		if ( ! $result['rows'] ) {
			if ( '' !== $head && '' !== $view['folders'] ) {
				return $head;
			}
			return '<p>' . esc_html( $labels['no_match'] ) . ' <a href="' . esc_url( self::base_url( true ) ) . '">' . esc_html( $labels['clear'] ) . '</a></p>';
		}
		$per   = (int) ( $request['per'] ?? $settings['per_page'] );
		$first = ( $result['page'] - 1 ) * $per + 1;
		$text  = 1 === $result['total'] ? $labels['showing_one'] : $labels['showing'];
		$count = sprintf( $text, number_format_i18n( $first ), number_format_i18n( $first + count( $result['rows'] ) - 1 ), number_format_i18n( $result['total'] ) );
		return $head . '<p class="perfdocs-count">' . esc_html( $count ) . '</p>'
			. self::listing( $settings, $request, $result['rows'], $labels )
			. self::pager( $settings, $request, $result, $labels );
	}

	/**
	 * The rows as cards for the grid layout, else as the table (folders lists its documents as the table).
	 *
	 * @param array<string, mixed>             $settings Settings.
	 * @param array<string, mixed>             $request  Request.
	 * @param array<int, array<string, mixed>> $rows     Query::run() rows.
	 * @param array<string, string>            $labels   Labels.
	 */
	private static function listing( array $settings, array $request, array $rows, array $labels ): string {
		$open = (bool) $settings['open_in_browser'];
		$zip  = $settings['zip'] ? max( 1, (int) ( $request['zip_form'] ?? 1 ) ) : 0;
		if ( $settings['detail'] ) {
			foreach ( $rows as $key => $row ) {
				$rows[ $key ]['detail_url'] = self::page_url( $settings, $request, (int) ( $request['page'] ?? 1 ), (int) $row['id'] );
			}
		}
		if ( 'grid' === $settings['layout'] ) {
			return LibraryCards::render( $rows, (array) $settings['card'], $open, (int) $settings['grid_columns'], $labels, $zip );
		}
		return LibraryTable::render( $rows, (array) $settings['columns'], $open, $labels, $zip );
	}

	/**
	 * The second form: it holds only the button; the checkboxes in the rows point at it (F11).
	 *
	 * @param int                   $number The library's number on the page.
	 * @param array<string, string> $labels Labels.
	 */
	private static function zip_form( int $number, array $labels ): string {
		return '<form class="perfdocs-zip" id="perfdocs-zip-' . $number . '" method="get" action="' . esc_url( home_url( '/' ) ) . '">'
			. '<button type="submit" title="' . esc_attr( $labels['zip_none'] ) . '">' . esc_html( $labels['zip_button'] ) . '</button>'
			. '<p class="perfdocs-zip__note" aria-live="polite" data-max="' . esc_attr( $labels['zip_max'] ) . '"></p></form>';
	}

	/**
	 * The folders layout's path and folder cards; null for the other layouts.
	 *
	 * @param array<string, mixed>  $settings Settings.
	 * @param array<string, mixed>  $request  Request.
	 * @param array<string, string> $labels   Labels.
	 * @return array<string, mixed>|null
	 */
	private static function folder_view( array $settings, array $request, array $labels ): ?array {
		if ( 'folders' !== $settings['layout'] ) {
			return null;
		}
		return LibraryCards::view( $settings, $request, $labels, static fn( int $cat ): string => self::cat_url( $settings, $request, $cat ) );
	}

	/**
	 * A folder's address: the page's own values, the folder and the visitor's type, sort and page size.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $request  Request.
	 * @param int                  $cat      Term id; 0 for the top.
	 */
	private static function cat_url( array $settings, array $request, int $cat ): string {
		$args = array(
			'dl_cat'  => $cat ? $cat : null,
			'dl_type' => $request['type'] ? $request['type'] : null,
			'dl_sort' => $request['sort'],
			'dl_per'  => (int) $request['per'] !== (int) $settings['per_page'] ? $request['per'] : null,
		);
		return add_query_arg( array_filter( $args, static fn( $value ): bool => null !== $value && '' !== $value ), self::base_url( true ) );
	}

	/**
	 * Previous, "Page n of m" and Next.
	 *
	 * @param array<string, mixed>  $settings Settings.
	 * @param array<string, mixed>  $request  Request.
	 * @param array<string, mixed>  $result   Query::run() output.
	 * @param array<string, string> $labels   Labels.
	 */
	private static function pager( array $settings, array $request, array $result, array $labels ): string {
		$page = (int) $result['page'];
		$html = '<nav class="perfdocs-pages" aria-label="' . esc_attr( $labels['pages'] ) . '">';
		if ( $page > 1 ) {
			$html .= '<a href="' . esc_url( self::page_url( $settings, $request, $page - 1 ) ) . '">' . esc_html( $labels['previous'] ) . '</a>';
		}
		$html .= '<span>' . esc_html( sprintf( $labels['page_of'], number_format_i18n( $page ), number_format_i18n( max( 1, (int) $result['pages'] ) ) ) ) . '</span>';
		if ( $page < $result['pages'] ) {
			$html .= '<a href="' . esc_url( self::page_url( $settings, $request, $page + 1 ) ) . '">' . esc_html( $labels['next'] ) . '</a>';
		}
		return $html . '</nav>';
	}

	/**
	 * The page's address with the current choices and a page number.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $request  Request.
	 * @param int                  $page     Page number.
	 * @param int                  $doc      A document to open (F10); 0 for the list.
	 */
	public static function page_url( array $settings, array $request, int $page, int $doc = 0 ): string {
		$args = array(
			'dl_s'    => $request['s'],
			'dl_cat'  => $request['cat'] ? $request['cat'] : null,
			'dl_type' => $request['type'] ? $request['type'] : null,
			'dl_sort' => $request['sort'],
			'dl_page' => $page > 1 ? $page : null,
			'dl_per'  => (int) $request['per'] !== (int) $settings['per_page'] ? $request['per'] : null,
			'dl_doc'  => $doc > 0 ? $doc : null,
		);
		// A REST answer is built for the page the visitor is on, which the route was told (`base`).
		$base = ! empty( $request['base'] ) ? (string) $request['base'] : self::base_url( true );
		return add_query_arg( array_filter( $args, static fn( $value ): bool => null !== $value && '' !== $value ), $base );
	}

	/**
	 * The current page's address without `dl_` values.
	 *
	 * @param bool $keep_query Keep the other query values.
	 */
	private static function base_url( bool $keep_query = false ): string {
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$origin = (string) preg_replace( '#^(https?://[^/]+).*#', '$1', home_url() );
		$url    = remove_query_arg( array( 'dl_s', 'dl_cat', 'dl_type', 'dl_sort', 'dl_page', 'dl_per', 'dl_doc' ), $origin . ( '' === $uri ? '/' : $uri ) );
		return $keep_query ? $url : (string) strtok( $url, '?' );
	}

	/**
	 * The GET form.
	 *
	 * @param array<string, mixed>  $settings Settings.
	 * @param array<string, mixed>  $request  Request.
	 * @param array<string, string> $labels   Labels.
	 */
	private static function form( array $settings, array $request, array $labels ): string {
		$html  = '<form class="perfdocs-form" method="get" action="' . esc_url( self::base_url() ) . '">';
		$html .= self::hidden_inputs();
		if ( $settings['search'] ) {
			$html .= '<div class="perfdocs-field"><label for="dl_s">' . esc_html( $labels['search'] ) . '</label>'
				. '<input type="search" id="dl_s" name="dl_s" maxlength="' . (int) Query::SEARCH_MAX . '" value="' . esc_attr( $request['s'] ) . '"></div>';
		}
		if ( 'folders' === $settings['layout'] ) {
			// Folders replace the category select; the form keeps the folder you are in.
			$html .= '<input type="hidden" name="dl_cat" value="' . esc_attr( (string) ( $request['cat'] ? $request['cat'] : '' ) ) . '">';
		}
		if ( $settings['filters'] ) {
			if ( 'folders' !== $settings['layout'] ) {
				$html .= self::select( 'dl_cat', $labels['all_categories'], self::options( DocumentType::CATEGORY, $settings ), (int) $request['cat'] );
			}
			$html .= self::select( 'dl_type', $labels['all_types'], self::options( DocumentType::TYPE, $settings ), (int) $request['type'] );
		}
		$sorts = array(
			'title' => $labels['sort_title'],
			'date'  => $labels['sort_newest'],
		);
		$html .= self::select( 'dl_sort', '', $sorts, $request['sort'], $labels['sort_by'] );
		if ( $settings['per_page_choice'] ) {
			$sizes = Query::per_page_choices( (int) $settings['per_page'] );
			$html .= self::select( 'dl_per', '', array_combine( $sizes, array_map( 'strval', $sizes ) ), (int) $request['per'], $labels['per_page'] );
		}
		return $html . '<button type="submit">' . esc_html( $labels['submit'] ) . '</button></form>';
	}

	/**
	 * Hidden inputs for the page's own query values (page_id, p), so plain permalinks work.
	 */
	private static function hidden_inputs(): string {
		$html = '';
		$args = array();
		wp_parse_str( (string) wp_parse_url( self::base_url( true ), PHP_URL_QUERY ), $args );
		foreach ( $args as $name => $value ) {
			if ( is_scalar( $value ) ) {
				$html .= '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
			}
		}
		return $html;
	}

	/**
	 * A labelled select.
	 *
	 * @param string                    $name    Field name, also its id.
	 * @param string                    $first   Text of the empty first option; '' for none.
	 * @param array<int|string, string> $options Value => text.
	 * @param int|string                $current Selected value.
	 * @param string                    $label   Visible label; defaults to the first option's text.
	 */
	private static function select( string $name, string $first, array $options, $current, string $label = '' ): string {
		$html = '<div class="perfdocs-field"><label for="' . esc_attr( $name ) . '"' . ( '' === $label ? ' class="screen-reader-text"' : '' ) . '>' . esc_html( '' === $label ? $first : $label ) . '</label>'
			. '<select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		if ( '' !== $first ) {
			$html .= '<option value="">' . esc_html( $first ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		return $html . '</select></div>';
	}

	/**
	 * Term id => name, parents before children, each level indented with a non-breaking prefix.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<int, string>
	 */
	private static function options( string $taxonomy, array $settings ): array {
		$terms = Query::terms( $taxonomy, $settings );
		$ids   = wp_list_pluck( $terms, 'term_id' );
		$by    = array();
		foreach ( $terms as $term ) {
			$by[ in_array( $term->parent, $ids, true ) ? $term->parent : 0 ][] = $term;
		}
		$out = array();
		self::walk( $by, 0, 0, $out );
		return $out;
	}

	/**
	 * Add a level of terms and, under each, its children.
	 *
	 * @param array<int, WP_Term[]> $by    Terms by parent id.
	 * @param int                   $under Parent id.
	 * @param int                   $depth Level.
	 * @param array<int, string>    $out   Result.
	 */
	private static function walk( array $by, int $under, int $depth, array &$out ): void {
		foreach ( $by[ $under ] ?? array() as $term ) {
			$out[ $term->term_id ] = str_repeat( "\u{00A0}\u{00A0}", $depth ) . $term->name;
			self::walk( $by, $term->term_id, $depth + 1, $out );
		}
	}
}
