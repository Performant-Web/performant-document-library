<?php
/**
 * The document post type, its taxonomies, meta and capability (SPEC F1, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Post;

/**
 * A document is a post that is never public: no archive, no page, no REST.
 */
class DocumentType {

	const POST_TYPE = 'perfdocs_doc';

	const CATEGORY = 'perfdocs_category';

	const TYPE = 'perfdocs_type';

	const META_ACCESS = '_perfdocs_access';

	const META_ROLE = '_perfdocs_role';

	const ACCESS_VALUES = array( 'public', 'members', 'roles' );

	const META_DATE = '_perfdocs_date';

	const META_EXPIRES = '_perfdocs_expires';

	const META_EXTRA = '_perfdocs_extra';

	const DESCRIPTION_MAX = 1000;

	/**
	 * Hook everything up.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ), 10 );
		add_action( 'wp_insert_post', array( self::class, 'default_access' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( self::class, 'clean_description' ) );
		add_filter( 'wp_untrash_post_status', array( self::class, 'restore_status' ), 10, 3 );
	}

	/**
	 * The one capability for every admin screen and action.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perfdocs_capability', 'manage_options' );
	}

	/**
	 * Register the post type, the taxonomies and the meta.
	 */
	public static function register(): void {
		$cap = self::capability();

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Documents', 'performant-document-library' ),
					'singular_name' => __( 'Document', 'performant-document-library' ),
					'add_new_item'  => __( 'Add document', 'performant-document-library' ),
					'edit_item'     => __( 'Edit document', 'performant-document-library' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'create_posts'           => $cap,
				),
			)
		);

		$taxonomies = array(
			self::CATEGORY => array(
				'hierarchical' => true,
				'name'         => __( 'Categories', 'performant-document-library' ),
				'singular'     => __( 'Category', 'performant-document-library' ),
			),
			self::TYPE     => array(
				'hierarchical' => false,
				'name'         => __( 'Document types', 'performant-document-library' ),
				'singular'     => __( 'Document type', 'performant-document-library' ),
			),
		);
		foreach ( $taxonomies as $slug => $t ) {
			register_taxonomy(
				$slug,
				self::POST_TYPE,
				array(
					'labels'            => array(
						'name'          => $t['name'],
						'singular_name' => $t['singular'],
					),
					'hierarchical'      => $t['hierarchical'],
					'public'            => false,
					'show_ui'           => true,
					'show_in_menu'      => false,
					'show_in_rest'      => false,
					'show_admin_column' => true,
					'rewrite'           => false,
					'query_var'         => false,
					'capabilities'      => array(
						'manage_terms' => $cap,
						'edit_terms'   => $cap,
						'delete_terms' => $cap,
						'assign_terms' => $cap,
					),
				)
			);
		}

		$auth = static fn(): bool => current_user_can( self::capability() );
		register_post_meta(
			self::POST_TYPE,
			self::META_ACCESS,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => static fn( $v ): string => in_array( $v, self::ACCESS_VALUES, true ) ? $v : 'members',
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_ROLE,
			array(
				'type'              => 'string',
				'single'            => false,
				'show_in_rest'      => false,
				'sanitize_callback' => static fn( $v ): string => is_string( $v ) && 1 === preg_match( Access::SLUG, $v ) ? $v : '',
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_DATE,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => static fn( $v ): string => self::clean_date( $v ),
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_EXPIRES,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => static fn( $v ): string => Expiry::clean( $v ),
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_EXTRA,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => static fn( $v ): string => ExtraDetails::encode( ExtraDetails::clean( (array) json_decode( is_string( $v ) ? $v : '', true ) ) ),
				'auth_callback'     => $auth,
			)
		);
	}

	/**
	 * Keep a YYYY-MM-DD date, else an empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function clean_date( $value ): string {
		$value = is_string( $value ) ? $value : '';
		$d     = \DateTime::createFromFormat( '!Y-m-d', $value );
		return ( $d && $d->format( 'Y-m-d' ) === $value ) ? $value : '';
	}

	/**
	 * Every document has an access value from the moment it is created.
	 *
	 * @param int     $id   Post ID.
	 * @param WP_Post $post The post.
	 */
	public static function default_access( $id, $post ): void {
		if ( self::POST_TYPE === $post->post_type && ! metadata_exists( 'post', (int) $id, self::META_ACCESS ) ) {
			add_post_meta( (int) $id, self::META_ACCESS, 'public', true );
		}
	}

	/**
	 * The description is plain text of at most 1,000 characters.
	 *
	 * WordPress passes this filter slashed data, so unslash before counting: otherwise each quote
	 * or backslash counts twice and the cut can split a backslash from its character.
	 *
	 * @param array<string,mixed> $data Post data about to be saved.
	 * @return array<string,mixed>
	 */
	public static function clean_description( $data ) {
		if ( isset( $data['post_type'] ) && self::POST_TYPE === $data['post_type'] ) {
			$text                 = wp_strip_all_tags( wp_unslash( (string) $data['post_content'] ) );
			$data['post_content'] = wp_slash( mb_substr( $text, 0, self::DESCRIPTION_MAX ) );
		}
		return $data;
	}

	/**
	 * A restored document gets its earlier status back.
	 *
	 * @param string $new_status      Status WordPress picked.
	 * @param int    $post_id         Post ID.
	 * @param string $previous_status Status before trashing.
	 */
	public static function restore_status( $new_status, $post_id, $previous_status ): string {
		return (string) ( get_post_type( $post_id ) === self::POST_TYPE ? $previous_status : $new_status );
	}

	/**
	 * Who may see the file: `public` or `roles` only when stored exactly so; anything else is `members`, as v0.1 read it.
	 *
	 * @param int $id Document ID.
	 */
	public static function access( int $id ): string {
		$stored = get_post_meta( $id, self::META_ACCESS, true );
		return in_array( $stored, array( 'public', 'roles' ), true ) ? (string) $stored : 'members';
	}

	/**
	 * Whether the document is published (and nothing else).
	 *
	 * @param WP_Post $post The document.
	 */
	public static function is_published( WP_Post $post ): bool {
		return 'publish' === $post->post_status;
	}

	/**
	 * The most documents allowed.
	 */
	public static function max_documents(): int {
		return max( 1, (int) apply_filters( 'perfdocs_max_documents', 2000 ) );
	}

	/**
	 * Documents of every status except auto-draft, trashed included.
	 */
	public static function count_documents(): int {
		global $wpdb;
		// One COUNT(*) on the posts table; an uncached count is wanted so the cap is never stale.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft'", self::POST_TYPE )
		);
	}

	/**
	 * Whether no more documents may be added.
	 */
	public static function at_cap(): bool {
		return self::count_documents() >= self::max_documents();
	}
}
