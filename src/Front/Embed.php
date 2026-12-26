<?php
/**
 * The block and the two shortcodes that put the library on a page (SPEC F5).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\Versions;

/**
 * Registers `performant/document-library`, `[performant_document_library]` and `[performant_document]`.
 * Nothing is registered for the front end's styles until a library is actually rendered.
 */
class Embed {

	const BLOCK = 'performant/document-library';

	const SCRIPT = 'perfdocs-library';

	const EDITOR_SCRIPT = 'perfdocs-block';

	/**
	 * Hook up registration.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'enqueue_block_assets', array( self::class, 'editor_style' ) );
	}

	/**
	 * Register the block and the shortcodes.
	 */
	public static function register(): void {
		add_shortcode( 'performant_document_library', array( self::class, 'render_shortcode' ) );
		add_shortcode( 'performant_document', array( self::class, 'render_document' ) );
		$src = plugins_url( 'assets/js/block.js', PERFDOCS_FILE );
		wp_register_script(
			self::EDITOR_SCRIPT,
			'' === $src ? false : $src,
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			PERFDOCS_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR_SCRIPT, 'performant-document-library' );
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'title'           => 'Document Library',
				'category'        => 'widgets',
				'attributes'      => self::attributes(),
				'render_callback' => array( self::class, 'render_block' ),
				'editor_script'   => self::EDITOR_SCRIPT,
			)
		);
	}

	/**
	 * The preview in the block editor looks like the page.
	 */
	public static function editor_style(): void {
		if ( is_admin() ) {
			wp_enqueue_style( Library::style_handle() );
		}
	}

	/**
	 * The block's attributes, with F5's defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function attributes(): array {
		return array(
			'categories'      => array(
				'type'    => 'string',
				'default' => '',
			),
			'types'           => array(
				'type'    => 'string',
				'default' => '',
			),
			'columns'         => array(
				'type'    => 'string',
				'default' => 'category,type,version,date,file',
			),
			'per_page'        => array(
				'type'    => 'number',
				'default' => 25,
			),
			'layout'          => array(
				'type'    => 'string',
				'default' => 'table',
			),
			'grid_columns'    => array(
				'type'    => 'number',
				'default' => 3,
			),
			'card'            => array(
				'type'    => 'string',
				'default' => 'description,file',
			),
			'orderby'         => array(
				'type'    => 'string',
				'default' => 'title',
			),
			'search'          => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'filters'         => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'open_in_browser' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'per_page_choice' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'detail'          => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'zip'             => array(
				'type'    => 'boolean',
				'default' => false,
			),
		);
	}

	/**
	 * The block's server render.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render_block( $attributes ): string {
		return self::library( (array) $attributes );
	}

	/**
	 * `[performant_document_library]`.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function render_shortcode( $atts ): string {
		$defaults = array();
		foreach ( self::attributes() as $name => $attribute ) {
			$defaults[ $name ] = is_bool( $attribute['default'] ) ? ( $attribute['default'] ? 'true' : 'false' ) : $attribute['default'];
		}
		return self::library( shortcode_atts( $defaults, (array) $atts, 'performant_document_library' ) );
	}

	/**
	 * Render the library for raw settings and enqueue its stylesheet.
	 *
	 * @param array<string, mixed> $raw Settings as given.
	 */
	private static function library( array $raw ): string {
		wp_enqueue_style( Library::style_handle() );
		$settings = Query::settings( $raw );
		// phpcs:ignore WordPress.Security.NonceVerification -- a public, read-only listing.
		$request = Query::request( wp_unslash( $_GET ), $settings );
		if ( Detail::shows( $settings, $request ) ) {
			return Library::render( $settings, $request ); // One server render, no script (F10).
		}
		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT,
				'' === plugins_url( 'assets/library.js', PERFDOCS_FILE ) ? false : plugins_url( 'assets/library.js', PERFDOCS_FILE ),
				array(),
				PERFDOCS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		wp_enqueue_script( self::SCRIPT );
		return Library::render( $settings, $request );
	}

	/**
	 * `[performant_document id="123" text="…"]`: a link to one listed document, or nothing.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function render_document( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'   => '',
				'text' => '',
			),
			(array) $atts,
			'performant_document'
		);
		$id   = (string) $atts['id'];
		if ( 1 !== preg_match( '/^[1-9][0-9]*$/', $id ) ) {
			return '';
		}
		$post = get_post( (int) $id );
		$user = wp_get_current_user();
		if ( ! $post || DocumentType::POST_TYPE !== $post->post_type || ! DocumentType::is_published( $post )
			|| ! Access::allows( $post->ID, $user->exists() ? $user : null ) ) {
			return '';
		}
		if ( Expiry::is_expired( $post->ID ) && ! current_user_can( DocumentType::capability() ) ) {
			return '';
		}
		$version = Versions::current( $post->ID );
		if ( ! is_object( $version ) ) {
			return '';
		}
		$version = (array) $version;
		$text    = trim( (string) $atts['text'] );
		if ( '' === $text ) {
			$parts = array_filter( array( strtoupper( (string) ( $version['ext'] ?? '' ) ), (int) ( $version['size'] ?? 0 ) > 0 ? (string) size_format( (int) $version['size'], 1 ) : '' ) );
			$text  = $post->post_title . ( $parts ? ' (' . implode( ', ', $parts ) . ')' : '' );
		}
		return '<a href="' . esc_url( add_query_arg( 'perfdocs_doc', $post->ID, home_url( '/' ) ) ) . '">' . esc_html( $text ) . '</a>';
	}
}
