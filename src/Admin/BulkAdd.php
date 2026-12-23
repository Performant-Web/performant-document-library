<?php
/**
 * Add several at once: the form on our screen and its admin-post.php handler (SPEC F3).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Upload;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the nonce and capability are checked first in run(); every value is cleaned where it is read.

/**
 * One document per file, all in the one request. Nothing is scheduled.
 */
class BulkAdd {

	const ACTION = 'perfdocs_bulk_add';

	/**
	 * Hook the handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'refuse' ) );
	}

	/**
	 * Whether a file must be a real HTTP upload; tests return false (and the mode becomes copy).
	 */
	protected function is_upload_check(): bool {
		return true;
	}

	/**
	 * The 403 for a request that isn't allowed.
	 */
	public function refuse(): void {
		wp_die( esc_html__( 'You are not allowed to do this.', 'performant-document-library' ), '', 403 );
	}

	/**
	 * Run the request, then go back to our screen.
	 */
	public function handle(): void {
		wp_safe_redirect( $this->run() );
		exit;
	}

	/**
	 * Check, add the files, queue the result; returns where to go.
	 */
	public function run(): string {
		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! current_user_can( DocumentType::capability() ) || '' === $nonce || false === wp_verify_nonce( $nonce, self::ACTION ) ) {
			$this->refuse();
		}
		$files = $this->received_files();
		if ( ! $files && $this->over_post_max() ) {
			$this->queue(
				array(
					array(
						'type' => 'error',
						/* translators: %s: PHP's post_max_size, such as 8M. */
						'text' => sprintf( __( 'The files together are larger than this site allows in one upload (%s). Add fewer at a time.', 'performant-document-library' ), (string) ini_get( 'post_max_size' ) ),
					),
				)
			);
			return admin_url( 'upload.php?page=' . Screen::SLUG );
		}
		$added   = 0;
		$refused = array();
		foreach ( $files as $file ) {
			$result = $this->add_one( $file );
			if ( is_wp_error( $result ) ) {
				$refused[] = array(
					'type' => 'error',
					'text' => Upload::clean_name( (string) ( $file['name'] ?? '' ) ) . ': ' . $result->get_error_message(),
				);
			} else {
				++$added;
			}
		}
		$messages = array(
			array(
				'type' => $refused ? 'error' : 'success',
				/* translators: 1: files added, 2: files refused. */
				'text' => sprintf( __( '%1$s added, %2$s refused.', 'performant-document-library' ), number_format_i18n( $added ), number_format_i18n( count( $refused ) ) ),
			),
		);
		$lost     = absint( $_POST['perfdocs_chosen'] ?? 0 ) - count( $files );
		if ( $lost > 0 ) {
			$messages[] = array(
				'type' => 'error',
				'text' => sprintf(
					/* translators: 1: files that did not arrive, 2: the most files PHP accepts at once. */
					_n( '%1$s file was not received: this site accepts %2$s at a time. Add them again.', '%1$s files were not received: this site accepts %2$s at a time. Add them again.', $lost, 'performant-document-library' ),
					number_format_i18n( $lost ),
					number_format_i18n( (int) ini_get( 'max_file_uploads' ) )
				),
			);
		}
		$this->queue( array_merge( $messages, $refused ) );
		return admin_url( 'upload.php?page=' . Screen::SLUG );
	}

	/**
	 * Whether the whole request was bigger than PHP's post_max_size (PHP then drops the body).
	 */
	private function over_post_max(): bool {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		return $length > wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
	}

	/**
	 * The files PHP received, one entry each, in order; empty slots are left out.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function received_files(): array {
		$set = $_FILES['perfdocs_files'] ?? null;
		if ( ! is_array( $set ) || ! isset( $set['name'], $set['tmp_name'], $set['error'] ) || ! is_array( $set['name'] ) ) {
			return array();
		}
		$files = array();
		foreach ( array_keys( $set['name'] ) as $i ) {
			$error = $set['error'][ $i ] ?? UPLOAD_ERR_NO_FILE;
			if ( is_array( $error ) || UPLOAD_ERR_NO_FILE === (int) $error ) {
				continue;
			}
			$files[] = array(
				'name'     => $set['name'][ $i ] ?? '',
				'tmp_name' => $set['tmp_name'][ $i ] ?? '',
				'error'    => $error,
				'size'     => $set['size'][ $i ] ?? 0,
			);
		}
		return $files;
	}

	/**
	 * Make one document from one file; the check, the cap and the version in F3's order.
	 *
	 * @param array<string,mixed> $file One received file.
	 * @return int|\WP_Error The document ID.
	 */
	private function add_one( array $file ) {
		if ( DocumentType::at_cap() ) {
			/* translators: %s: the most documents allowed, such as 2,000. */
			return new \WP_Error( 'cap', sprintf( __( '%s documents is the limit. Trashed documents count until the trash is emptied.', 'performant-document-library' ), number_format_i18n( DocumentType::max_documents() ) ) );
		}
		$upload  = $this->is_upload_check();
		$checked = Upload::check_uploaded( $file, $upload );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$access = isset( $_POST['perfdocs_access'] ) && 'members' === $_POST['perfdocs_access'] ? 'members' : 'public';
		$id     = wp_insert_post(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $this->title_from( (string) $checked['file_name'] ),
				'meta_input'  => array( DocumentType::META_ACCESS => $access ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$this->set_terms( $id );
		$version = Documents::add_version(
			$id,
			$checked,
			array(
				'label' => '1',
				'date'  => wp_date( 'Y-m-d' ),
				'note'  => '',
			),
			$upload ? 'upload' : 'copy'
		);
		if ( is_wp_error( $version ) ) {
			wp_delete_post( $id, true );
			return $version;
		}
		if ( ! empty( $_POST['perfdocs_publish'] ) ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
		}
		return $id;
	}

	/**
	 * The title: the name without its extension, - and _ as spaces.
	 *
	 * @param string $file_name Cleaned file name.
	 */
	private function title_from( string $file_name ): string {
		$dot   = strrpos( $file_name, '.' );
		$stem  = false === $dot ? $file_name : substr( $file_name, 0, $dot );
		$title = trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( '-', '_' ), ' ', $stem ) ) );
		return '' === $title ? 'document' : $title;
	}

	/**
	 * Set the ticked categories and types, keeping only terms that exist.
	 *
	 * @param int $id Document ID.
	 */
	private function set_terms( int $id ): void {
		$posted = isset( $_POST['tax_input'] ) && is_array( $_POST['tax_input'] ) ? $_POST['tax_input'] : array();
		foreach ( array( DocumentType::CATEGORY, DocumentType::TYPE ) as $taxonomy ) {
			$ids   = isset( $posted[ $taxonomy ] ) && is_array( $posted[ $taxonomy ] ) ? array_filter( array_map( 'absint', $posted[ $taxonomy ] ) ) : array();
			$exist = array_filter( $ids, static fn( int $term_id ): bool => (bool) term_exists( $term_id, $taxonomy ) );
			if ( $exist ) {
				wp_set_object_terms( $id, array_values( $exist ), $taxonomy );
			}
		}
	}

	/**
	 * Keep the result for our screen's next load.
	 *
	 * @param array<int,array<string,string>> $messages Messages, in order.
	 */
	private function queue( array $messages ): void {
		( new DocumentEditor() )->queue( $messages, 'screen' );
	}

	/**
	 * The form, drawn under "Add several at once" on our screen.
	 */
	public static function render_form(): void {
		$max_files = (int) ini_get( 'max_file_uploads' );
		$action    = add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
		echo '<form id="perfdocs-bulk-add" method="post" enctype="multipart/form-data" action="' . esc_url( $action ) . '">';
		echo '<p><input type="file" name="perfdocs_files[]" multiple required aria-describedby="perfdocs-bulk-limit"><br><span id="perfdocs-bulk-limit">';
		echo esc_html(
			sprintf(
				/* translators: 1: files at a time, 2: size of one file, such as 8 MB. */
				__( 'Up to %1$s files at a time, %2$s each.', 'performant-document-library' ),
				number_format_i18n( $max_files ),
				size_format( wp_max_upload_size() )
			)
		) . '</span></p>';
		// One read for both taxonomies keeps the screen inside its query budget (SPEC §10).
		$terms = get_terms(
			array(
				'taxonomy'               => array( DocumentType::CATEGORY, DocumentType::TYPE ),
				'hide_empty'             => false,
				'orderby'                => 'name',
				'update_term_meta_cache' => false,
			)
		);
		$terms = is_wp_error( $terms ) ? array() : $terms;
		self::render_terms( DocumentType::CATEGORY, __( 'Categories', 'performant-document-library' ), $terms );
		self::render_terms( DocumentType::TYPE, __( 'Document types', 'performant-document-library' ), $terms );
		echo '<fieldset><legend>' . esc_html__( 'Who can download', 'performant-document-library' ) . '</legend>';
		echo '<label><input type="radio" name="perfdocs_access" value="public" checked> ' . esc_html__( 'Everyone', 'performant-document-library' ) . '</label><br>';
		echo '<label><input type="radio" name="perfdocs_access" value="members"> ' . esc_html__( 'Logged-in users only', 'performant-document-library' ) . '</label></fieldset>';
		echo '<p><label><input type="checkbox" name="perfdocs_publish" value="1"> ' . esc_html__( 'Publish them now', 'performant-document-library' ) . '</label></p>';
		echo '<input type="hidden" name="perfdocs_chosen" value="0">';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add files', 'performant-document-library' ) . '</button></p></form>';
		// Counts the chosen files, so a file PHP drops past max_file_uploads can be reported.
		echo '<script>document.getElementById("perfdocs-bulk-add").addEventListener("submit",function(e){var f=e.target;f.elements.perfdocs_chosen.value=f.elements["perfdocs_files[]"].files.length;});</script>';
	}

	/**
	 * One taxonomy's checkboxes, drawn by WordPress's own walker.
	 *
	 * @param string          $taxonomy Taxonomy name.
	 * @param string          $heading  Its heading.
	 * @param array<\WP_Term> $terms    Terms of both taxonomies.
	 */
	private static function render_terms( string $taxonomy, string $heading, array $terms ): void {
		$args = array(
			'taxonomy'      => $taxonomy,
			'selected_cats' => array(),
			'popular_cats'  => array(),
			'disabled'      => false,
		);
		echo '<fieldset><legend>' . esc_html( $heading ) . '</legend><ul>';
		echo ( new \Walker_Category_Checklist() )->walk( wp_list_filter( $terms, array( 'taxonomy' => $taxonomy ) ), 0, $args ); // phpcs:ignore WordPress.Security.EscapeOutput -- WordPress's walker escapes its own markup.
		echo '</ul></fieldset>';
	}
}
