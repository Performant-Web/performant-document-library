<?php
/**
 * Media → Document Library: one server-rendered screen (SPEC F6, §9 Admin UI).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Lifecycle;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Versions;

/**
 * No tabs, no settings, no script. Nothing is printed outside this screen.
 */
class Screen {

	const SLUG = 'performant-document-library';

	/**
	 * Add the submenu.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
	}

	/**
	 * Media → Document Library.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'upload.php',
			__( 'Document Library', 'performant-document-library' ),
			__( 'Document Library', 'performant-document-library' ),
			DocumentType::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * What each visit does before drawing: lazy set-up, a retry of the table, the store.
	 */
	public static function prepare(): void {
		Lifecycle::maybe_set_up_site();
		if ( '' !== (string) Status::state()['table_error'] ) {
			$made = Versions::create_table();
			Status::update( array( 'table_error' => true === $made ? '' : (string) $made ) );
		}
		// Store::ensure() is tried by Status::header().
	}

	/**
	 * Draw the screen.
	 */
	public static function render(): void {
		self::prepare();
		echo '<div class="wrap"><h1>' . esc_html__( 'Document Library', 'performant-document-library' ) . '</h1>';
		Status::render_header();
		echo '<h2>' . esc_html__( 'Documents', 'performant-document-library' ) . '</h2><p>';
		printf(
			'<a class="button" href="%1$s">%2$s</a> <a class="button button-primary" href="%3$s">%4$s</a>',
			esc_url( admin_url( 'edit.php?post_type=' . DocumentType::POST_TYPE ) ),
			esc_html__( 'All documents', 'performant-document-library' ),
			esc_url( admin_url( 'post-new.php?post_type=' . DocumentType::POST_TYPE ) ),
			esc_html__( 'Add document', 'performant-document-library' )
		);
		echo '</p></div>';
	}
}
