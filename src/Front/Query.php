<?php
/**
 * Which documents a visitor gets, and the request values (SPEC F4, F5).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_Post;
use WP_Query;
use WP_Term;

/**
 * Normalises the block's settings and the visitor's request, and runs the one listing query.
 */
class Query {

	const COLUMNS = array( 'category', 'type', 'version', 'date', 'file', 'details' );

	const DEFAULT_COLUMNS = array( 'category', 'type', 'version', 'date', 'file' );

	const LAYOUTS = array( 'table', 'grid', 'folders' );

	const CARD_ITEMS = array( 'description', 'category', 'type', 'version', 'date', 'file', 'details' );

	const DEFAULT_CARD = array( 'description', 'file' );

	const ORDERS = array( 'title', 'date' );

	const SEARCH_MAX = 100;

	/**
	 * Rows one() read in this request, by "id:user".
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private static array $one = array();

	/**
	 * The block or shortcode settings (F5), cleaned.
	 *
	 * A `categories` or `types` value whose entries are all unknown becomes array( 0 ): it matches nothing,
	 * so a library set to a category that is gone never lists every document.
	 *
	 * @param array<string, mixed> $raw Settings as given.
	 * @return array<string, mixed>
	 */
	public static function settings( array $raw ): array {
		$orderby = self::text( $raw['orderby'] ?? '' );
		return array(
			'categories'      => self::term_ids( $raw['categories'] ?? '', DocumentType::CATEGORY ),
			'types'           => self::term_ids( $raw['types'] ?? '', DocumentType::TYPE ),
			'columns'         => self::columns( $raw['columns'] ?? '' ),
			'per_page'        => self::per_page( $raw['per_page'] ?? '' ),
			'layout'          => self::layout( $raw['layout'] ?? '' ),
			'grid_columns'    => self::grid_columns( $raw['grid_columns'] ?? '' ),
			'card'            => self::card( $raw['card'] ?? '' ),
			'orderby'         => in_array( $orderby, self::ORDERS, true ) ? $orderby : 'title',
			'search'          => self::flag( $raw['search'] ?? null, true ),
			'filters'         => self::flag( $raw['filters'] ?? null, true ),
			'open_in_browser' => self::flag( $raw['open_in_browser'] ?? null, false ),
			'per_page_choice' => self::flag( $raw['per_page_choice'] ?? null, false ),
			'detail'          => self::flag( $raw['detail'] ?? null, false ),
			'zip'             => self::flag( $raw['zip'] ?? null, false ),
		);
	}

	/**
	 * The visitor's request values (F4 The address).
	 *
	 * @param array<string, mixed> $get      The query string, e.g. $_GET (unslashed).
	 * @param array<string, mixed> $settings Cleaned settings, for the default sort.
	 * @return array<string, mixed>
	 */
	public static function request( array $get, array $settings = array() ): array {
		$sort = self::text( $get['dl_sort'] ?? '' );
		$page = self::whole( $get['dl_page'] ?? '' );
		$per  = self::whole( $get['dl_per'] ?? '' );
		$base = (int) ( $settings['per_page'] ?? 25 );
		$ok   = ! empty( $settings['per_page_choice'] ) && in_array( $per, self::per_page_choices( $base ), true );
		return array(
			's'    => mb_substr( trim( sanitize_text_field( self::text( $get['dl_s'] ?? '' ) ) ), 0, self::SEARCH_MAX ),
			'cat'  => self::our_term( $get['dl_cat'] ?? '', DocumentType::CATEGORY ),
			'type' => self::our_term( $get['dl_type'] ?? '', DocumentType::TYPE ),
			'sort' => in_array( $sort, self::ORDERS, true ) ? $sort : (string) ( $settings['orderby'] ?? 'title' ),
			'page' => max( 1, $page ),
			'per'  => $ok ? $per : $base,
			'doc'  => self::whole( $get['dl_doc'] ?? '' ),
		);
	}

	/**
	 * The page sizes a visitor may choose (F8): 10, 25, 50, 100 and the block's own, ascending.
	 *
	 * @param int $per_page The block's cleaned page size.
	 * @return int[]
	 */
	public static function per_page_choices( int $per_page ): array {
		$choices = array_unique( array( 10, 25, 50, 100, $per_page ) );
		sort( $choices );
		return $choices;
	}

	/**
	 * Run the listing query.
	 *
	 * @param array<string, mixed> $settings Cleaned settings.
	 * @param array<string, mixed> $request  Cleaned request.
	 * @return array{rows: array<int, array<string, mixed>>, total: int, pages: int, page: int}
	 */
	public static function run( array $settings, array $request ): array {
		$page = max( 1, (int) ( $request['page'] ?? 1 ) );
		if ( in_array( 0, (array) $settings['categories'], true ) || in_array( 0, (array) $settings['types'], true ) ) {
			return array(
				'rows'  => array(),
				'total' => 0,
				'pages' => 0,
				'page'  => 1,
			);
		}
		$args  = self::args( $settings, $request );
		$query = new WP_Query( $args + array( 'paged' => $page ) );
		if ( $page > 1 && ! $query->posts ) {
			// Past the end WordPress counts nothing; page 1 gives the count, then the last page is read.
			$page  = 1;
			$query = new WP_Query( $args + array( 'paged' => 1 ) );
			if ( $query->max_num_pages > 1 ) {
				$page  = (int) $query->max_num_pages;
				$query = new WP_Query( $args + array( 'paged' => $page ) );
			}
		}
		$pages = (int) $query->max_num_pages;
		$posts = array_filter( (array) $query->posts, static fn( $post ): bool => $post instanceof WP_Post );
		return array(
			'rows'  => self::rows( $posts ),
			'total' => (int) $query->found_posts,
			'pages' => $pages,
			'page'  => $page,
		);
	}

	/**
	 * What the folders layout shows: 'search' (flat result), 'top' (top level), 'cat' (inside a folder); '' for the other layouts.
	 *
	 * @param array<string, mixed> $settings Cleaned settings.
	 * @param array<string, mixed> $request  Cleaned request.
	 */
	public static function folder_mode( array $settings, array $request ): string {
		if ( 'folders' !== $settings['layout'] ) {
			return '';
		}
		if ( '' !== (string) ( $request['s'] ?? '' ) ) {
			return 'search';
		}
		return ! empty( $request['cat'] ) ? 'cat' : 'top';
	}

	/**
	 * Documents a visitor may have, per category, counting each document once in a category and in every ancestor (F7).
	 *
	 * Two queries: the listed document ids (the list's own arguments, no category or search), then their categories.
	 *
	 * @param array<string, mixed> $settings Cleaned settings.
	 * @return array<int, int> Term id => number of documents.
	 */
	public static function folder_counts( array $settings ): array {
		if ( in_array( 0, (array) $settings['categories'], true ) || in_array( 0, (array) $settings['types'], true ) ) {
			return array();
		}
		// The list's own arguments, as for a table: no folder mode, so no category clause.
		$args  = self::args( array_merge( $settings, array( 'layout' => 'table' ) ), array( 'sort' => 'title' ) );
		$args  = array_merge(
			$args,
			array(
				'fields'                 => 'ids',
				'posts_per_page'         => 2000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only, and the folder counts' own cap (SPEC F7).
				'no_found_rows'          => true,
				'orderby'                => 'none',
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);
		$ids   = array_map( static fn( $id ): int => (int) ( $id instanceof WP_Post ? $id->ID : $id ), (array) ( new WP_Query( $args ) )->posts );
		$links = $ids ? wp_get_object_terms(
			$ids,
			DocumentType::CATEGORY,
			array(
				'fields'                 => 'all_with_object_id',
				'update_term_meta_cache' => false,
			)
		) : array();
		$own   = array();
		foreach ( is_array( $links ) ? $links : array() as $link ) {
			$link = get_object_vars( $link );
			$own[ (int) $link['term_id'] ][ (int) $link['object_id'] ] = true;
		}
		$parent = array();
		foreach ( _get_term_hierarchy( DocumentType::CATEGORY ) as $up => $children ) {
			foreach ( $children as $child ) {
				$parent[ (int) $child ] = (int) $up;
			}
		}
		$sets = array();
		foreach ( $own as $term => $docs ) {
			for ( $at = $term, $guard = 0; $at && $guard < 50; $at = $parent[ $at ] ?? 0, ++$guard ) {
				$sets[ $at ] = ( $sets[ $at ] ?? array() ) + $docs;
			}
		}
		return array_map( 'count', $sets );
	}

	/**
	 * The options of a select: terms with a published document, within the settings' own terms and their children.
	 *
	 * @param string               $taxonomy perfdocs_category or perfdocs_type.
	 * @param array<string, mixed> $settings Cleaned settings.
	 * @return WP_Term[]
	 */
	public static function terms( string $taxonomy, array $settings ): array {
		$own = (array) ( DocumentType::CATEGORY === $taxonomy ? $settings['categories'] : $settings['types'] );
		if ( in_array( 0, $own, true ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => true,
				'hierarchical'           => true,
				'orderby'                => 'name',
				'update_term_meta_cache' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		if ( $own ) {
			$allowed = self::with_children( $own, $taxonomy );
			$terms   = array_values( array_filter( $terms, static fn( WP_Term $term ): bool => in_array( $term->term_id, $allowed, true ) ) );
		}
		usort( $terms, static fn( WP_Term $a, WP_Term $b ): int => strcasecmp( $a->name, $b->name ) );
		return $terms;
	}

	/**
	 * The WP_Query arguments, without the page.
	 *
	 * @param array<string, mixed> $settings Cleaned settings.
	 * @param array<string, mixed> $request  Cleaned request.
	 * @return array<string, mixed>
	 */
	private static function args( array $settings, array $request ): array {
		$args = array(
			'post_type'              => DocumentType::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => (int) ( $request['per'] ?? $settings['per_page'] ),
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => true,
			'update_post_meta_cache' => true,
			'tax_query'              => self::tax_query( $settings, $request ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			'orderby'                => array( 'title' => 'ASC' ),
			'meta_query'             => self::meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);

		if ( 'date' === ( $request['sort'] ?? '' ) ) {
			$args['meta_key'] = DocumentType::META_DATE; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = array(
				'meta_value' => 'DESC', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the date of ≤ 100 rows' posts, keyed by meta_key.
				'title'      => 'ASC',
			);
		}
		if ( '' !== (string) ( $request['s'] ?? '' ) ) {
			$args['s'] = (string) $request['s'];
		}
		return $args;
	}

	/**
	 * The meta_query that says what is listed for this visitor: not expired, and allowed.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function meta_query(): array {
		$query  = array(
			'relation' => 'AND',
			Expiry::meta_clause(),
		);
		$user   = wp_get_current_user();
		$access = Access::meta_clause( $user->exists() ? $user : null );
		if ( $access ) {
			$query[] = $access;
		}
		return $query;
	}

	/**
	 * One document as a list row, if the list would show it to this visitor (F10); null otherwise.
	 *
	 * The block's own categories and types do not narrow it: access is decided per document.
	 *
	 * @param int $id Document ID.
	 * @return array<string, mixed>|null
	 */
	public static function one( int $id ): ?array {
		$user = wp_get_current_user();
		$key  = $id . ':' . $user->ID;
		if ( array_key_exists( $key, self::$one ) ) {
			return self::$one[ $key ];
		}
		$query = new WP_Query(
			array(
				'p'                   => $id,
				'post_type'           => DocumentType::POST_TYPE,
				'post_status'         => 'publish',
				'posts_per_page'      => 1,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'meta_query'          => self::meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		$posts = array_filter( (array) $query->posts, static fn( $post ): bool => $post instanceof WP_Post );
		$rows  = $posts ? self::rows( $posts, true ) : array();
		$row   = $rows && $rows[0]['has_version'] ? $rows[0] : null;

		self::$one[ $key ] = $row;
		return $row;
	}

	/**
	 * Forget the rows one() kept for this request (a document or the visitor changed).
	 */
	public static function forget(): void {
		self::$one = array();
	}

	/**
	 * The tax_query: the settings' terms, then the visitor's choices.
	 *
	 * @param array<string, mixed> $settings Cleaned settings.
	 * @param array<string, mixed> $request  Cleaned request.
	 * @return array<int|string, mixed>
	 */
	private static function tax_query( array $settings, array $request ): array {
		$clauses = array( 'relation' => 'AND' );
		$mode    = self::folder_mode( $settings, $request );
		$cat     = 'search' === $mode ? 0 : (int) ( $request['cat'] ?? 0 );
		$wanted  = array(
			array( DocumentType::CATEGORY, (array) $settings['categories'] ),
			array( DocumentType::TYPE, (array) $settings['types'] ),
			array( DocumentType::CATEGORY, array_filter( array( $cat ) ) ),
			array( DocumentType::TYPE, array_filter( array( (int) ( $request['type'] ?? 0 ) ) ) ),
		);
		foreach ( $wanted as $index => list( $taxonomy, $ids ) ) {
			if ( 2 === $index && 'cat' === $mode ) {
				$clauses[] = self::folder_clause( $cat );
			} elseif ( $ids ) {
				$clauses[] = array(
					'taxonomy'         => $taxonomy,
					'field'            => 'term_id',
					'terms'            => array_values( $ids ),
					'include_children' => true,
				);
			}
		}
		if ( 'top' === $mode ) {
			$clauses[] = array(
				'taxonomy' => DocumentType::CATEGORY,
				'operator' => 'NOT EXISTS',
			);
		}
		return $clauses;
	}

	/**
	 * The folder's own documents, by taxonomy id: WP_Tax_Query reads a term_id clause from the database (#205).
	 *
	 * The term is in the term cache already (our_term() read it from the address), so this costs no query.
	 *
	 * @param int $cat The folder's term id.
	 * @return array<string, mixed>
	 */
	private static function folder_clause( int $cat ): array {
		$term = get_term( $cat, DocumentType::CATEGORY );
		return array(
			'taxonomy'         => DocumentType::CATEGORY,
			'field'            => 'term_taxonomy_id',
			'terms'            => array( $term instanceof WP_Term ? (int) $term->term_taxonomy_id : 0 ),
			// Inside a folder, its own documents only: the child folders hold the rest.
			'include_children' => false,
		);
	}

	/**
	 * One row per post, with the current version's fields; no path and no stored name (Must never 1).
	 *
	 * @param WP_Post[] $posts    The page's posts.
	 * @param bool      $single   One document's view: also say whether it has a version and a readable file.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( array $posts, bool $single = false ): array {
		$ids     = array_map( static fn( WP_Post $post ): int => $post->ID, $posts );
		$current = Versions::current_for( $ids );
		// A failed read still lists the documents; the stable link does its own checks (provisional, #30).
		$current = is_array( $current ) ? $current : array();
		$rows    = array();
		foreach ( $posts as $post ) {
			$version = isset( $current[ $post->ID ] ) ? (array) $current[ $post->ID ] : array();
			$row     = array(
				'id'          => $post->ID,
				'title'       => $post->post_title,
				'description' => $post->post_content,
				'categories'  => self::names( $post->ID, DocumentType::CATEGORY ),
				'types'       => self::names( $post->ID, DocumentType::TYPE ),
				'version'     => (string) ( $version['label'] ?? '' ),
				'date'        => (string) ( $version['version_date'] ?? '' ),
				'ext'         => (string) ( $version['ext'] ?? '' ),
				'size'        => isset( $version['size'] ) ? (int) $version['size'] : 0,
				'details'     => ExtraDetails::read( $post->ID ),
				'link'        => add_query_arg( 'perfdocs_doc', $post->ID, home_url( '/' ) ),
			);
			if ( $single ) {
				$row['has_version'] = (bool) $version;
				$row['readable']    = (bool) $version && Store::readable( (string) ( $version['stored_name'] ?? '' ) );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * A post's term names in name order, from the cache WP_Query primed.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	private static function names( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$names = wp_list_pluck( $terms, 'name' );
		usort( $names, 'strcasecmp' );
		return $names;
	}

	/**
	 * Comma-separated ids or slugs to term ids; array( 0 ) when entries were given and none is a term.
	 *
	 * @param mixed  $value    The setting.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function term_ids( $value, string $taxonomy ): array {
		$entries = array_filter( array_map( 'trim', explode( ',', self::text( $value ) ) ), static fn( string $entry ): bool => '' !== $entry );
		if ( ! $entries ) {
			return array();
		}
		$ids = array();
		foreach ( $entries as $entry ) {
			$term = ctype_digit( $entry ) ? get_term( (int) $entry, $taxonomy ) : get_term_by( 'slug', sanitize_title( $entry ), $taxonomy );
			if ( $term instanceof WP_Term && $taxonomy === $term->taxonomy ) {
				$ids[] = $term->term_id;
			}
		}
		return $ids ? array_values( array_unique( $ids ) ) : array( 0 );
	}

	/**
	 * The given terms and every term below them.
	 *
	 * @param int[]  $ids      Term ids.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function with_children( array $ids, string $taxonomy ): array {
		$all = $ids;
		foreach ( $ids as $id ) {
			$children = get_term_children( $id, $taxonomy );
			if ( is_array( $children ) ) {
				$all = array_merge( $all, array_map( 'intval', $children ) );
			}
		}
		return array_values( array_unique( $all ) );
	}

	/**
	 * The columns to show, known names only, in the given order, each once; empty means all five.
	 *
	 * @param mixed $value The setting.
	 * @return string[]
	 */
	private static function columns( $value ): array {
		$names   = array_map( 'trim', explode( ',', strtolower( self::text( $value ) ) ) );
		$columns = array_values( array_unique( array_intersect( $names, self::COLUMNS ) ) );
		return $columns ? $columns : self::DEFAULT_COLUMNS;
	}

	/**
	 * The layout: table, grid or folders; anything else table.
	 *
	 * @param mixed $value The setting.
	 */
	private static function layout( $value ): string {
		$layout = strtolower( trim( self::text( $value ) ) );
		return in_array( $layout, self::LAYOUTS, true ) ? $layout : 'table';
	}

	/**
	 * Grid columns: a whole number moved into 1 to 6; 3 when not a whole number.
	 *
	 * @param mixed $value The setting.
	 */
	private static function grid_columns( $value ): int {
		$text = trim( self::text( $value ) );
		if ( 1 !== preg_match( '/^[0-9]{1,9}$/', $text ) ) {
			return 3;
		}
		return min( 6, max( 1, (int) $text ) );
	}

	/**
	 * Card content: known names only, each once, in the given order.
	 *
	 * @param mixed $value The setting.
	 * @return string[]
	 */
	private static function card( $value ): array {
		$names = array_map( 'trim', explode( ',', strtolower( self::text( $value ) ) ) );
		$items = array_values( array_unique( array_intersect( $names, self::CARD_ITEMS ) ) );
		return $items ? $items : self::DEFAULT_CARD;
	}

	/**
	 * Rows a page: 10 to 100, a value outside moved to the nearest end; 25 when not a number.
	 *
	 * @param mixed $value The setting.
	 */
	private static function per_page( $value ): int {
		$text = self::text( $value );
		if ( ! is_numeric( $text ) ) {
			return 25;
		}
		return min( 100, max( 10, (int) $text ) );
	}

	/**
	 * A 1/0 or true/false setting.
	 *
	 * @param mixed $value    The setting.
	 * @param bool  $fallback When not given or not understood.
	 */
	private static function flag( $value, bool $fallback ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		$text = strtolower( self::text( $value ) );
		if ( in_array( $text, array( '1', 'true' ), true ) ) {
			return true;
		}
		return in_array( $text, array( '0', 'false' ), true ) ? false : $fallback;
	}

	/**
	 * The id of a term of ours from the address, else 0.
	 *
	 * @param mixed  $value    The address value.
	 * @param string $taxonomy Taxonomy.
	 */
	private static function our_term( $value, string $taxonomy ): int {
		$id = self::whole( $value );
		if ( $id < 1 ) {
			return 0;
		}
		$term = get_term( $id, $taxonomy );
		return $term instanceof WP_Term && $taxonomy === $term->taxonomy ? $term->term_id : 0;
	}

	/**
	 * A whole number from the address, else 0.
	 *
	 * @param mixed $value The address value.
	 */
	private static function whole( $value ): int {
		$text = trim( self::text( $value ) );
		return ( '' !== $text && ctype_digit( $text ) && strlen( $text ) < 10 ) ? (int) $text : 0;
	}

	/**
	 * A scalar as a string; anything else as ''.
	 *
	 * @param mixed $value Any value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
