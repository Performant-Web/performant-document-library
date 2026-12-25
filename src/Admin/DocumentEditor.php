<?php
/**
 * The document edit screen: saving with a file, the publishing rules, the version actions (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Front\LibraryTable;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- our own nonce is checked in verified() and run_action(); every value is cleaned where it is read.

/**
 * Hooks the edit screen. What it draws is EditorBoxes' job.
 */
class DocumentEditor {

	const NOTICE_KEY = 'perfdocs_notice_';

	/**
	 * Hook everything up.
	 */
	public function register(): void {
		add_filter( 'wp_insert_post_data', array( $this, 'filter_data' ), 10, 2 );
		add_action( 'save_post_' . DocumentType::POST_TYPE, array( $this, 'save_meta' ) );
		add_action( 'post_edit_form_tag', array( $this, 'form_tag' ) );
		add_action( 'add_meta_boxes_' . DocumentType::POST_TYPE, array( EditorBoxes::class, 'add' ) );
		add_action( 'admin_head-post.php', array( EditorBoxes::class, 'head' ) );
		add_action( 'admin_head-post-new.php', array( EditorBoxes::class, 'head' ) );
		add_action( 'admin_footer', array( EditorBoxes::class, 'footer' ) );
		add_action( 'admin_notices', array( $this, 'list_notices' ) );
		add_filter( 'manage_' . DocumentType::POST_TYPE . '_posts_columns', array( $this, 'list_columns' ) );
		add_action( 'manage_' . DocumentType::POST_TYPE . '_posts_custom_column', array( $this, 'list_cell' ), 10, 2 );
		add_action( 'load-post-new.php', array( $this, 'check_cap' ) );
		foreach ( array( 'make_current', 'remove_version' ) as $name ) {
			add_action( 'admin_post_perfdocs_' . $name, array( $this, 'handle_' . $name ) );
			add_action( 'admin_post_nopriv_perfdocs_' . $name, array( $this, 'refuse' ) );
		}
	}

	/**
	 * How a chosen file is moved: [ must be an HTTP upload, mode for Store::put ]. Tests change it.
	 *
	 * @return array{0: bool, 1: string}
	 */
	protected function upload_mode(): array {
		return array( true, 'upload' );
	}

	/**
	 * Let the form carry a file.
	 */
	public function form_tag(): void {
		if ( DocumentType::POST_TYPE === get_post_type() ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * Whether this request came from our meta boxes: our nonce and the capability.
	 *
	 * @param int $id Document ID.
	 */
	private function verified( int $id ): bool {
		$nonce = isset( $_POST['perfdocs_editor_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['perfdocs_editor_nonce'] ) ) : '';
		return $id > 0 && '' !== $nonce && current_user_can( DocumentType::capability() ) && false !== wp_verify_nonce( $nonce, 'perfdocs_editor_' . $id );
	}

	/**
	 * A posted text field, cleaned.
	 *
	 * @param string $name   Field name.
	 * @param int    $length Most characters.
	 */
	private function text( string $name, int $length ): string {
		$value = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		return mb_substr( $value, 0, $length );
	}

	/**
	 * The save, in the order of SPEC F1: the file, then the publishing rules.
	 *
	 * @param array<string,mixed> $data    Post data about to be saved.
	 * @param array<string,mixed> $postarr What was passed to wp_insert_post().
	 * @return array<string,mixed>
	 */
	public function filter_data( $data, $postarr = array() ) {
		$status = (string) ( $data['post_status'] ?? '' );
		if ( DocumentType::POST_TYPE !== ( $data['post_type'] ?? '' ) || 'auto-draft' === $status || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return $data;
		}
		$id       = (int) ( $postarr['ID'] ?? 0 );
		$from_box = $this->verified( $id );
		$messages = array();
		$added    = false;
		if ( $from_box ) {
			if ( isset( $_POST['perfdocs_description'] ) && is_string( $_POST['perfdocs_description'] ) ) {
				// wp_insert_post() unslashes the result of this filter, so keep it slashed.
				$data['post_content'] = wp_slash( wp_unslash( (string) $_POST['perfdocs_description'] ) );
				$data                 = DocumentType::clean_description( $data );
			}
			$added = $this->add_file( $id, $data, $messages );
		}
		$status = (string) $data['post_status'];
		if ( in_array( $status, array( 'publish', 'future' ), true ) ) {
			$data = $this->publishing_rules( $id, $data, $added, $messages );
		}
		$data = $this->visibility_rules( $data, $messages );
		$this->queue( $messages, $from_box ? 'editor' : 'list' );
		return $data;
	}

	/**
	 * Handle a chosen file; fills the excerpt, queues its message. True when a version was added.
	 *
	 * @param int                             $id       Document ID.
	 * @param array<string,mixed>             $data     Post data, excerpt set on success.
	 * @param array<int,array<string,string>> $messages Messages so far (added to).
	 */
	private function add_file( int $id, array &$data, array &$messages ): bool {
		$file = $_FILES['perfdocs_file'] ?? null;
		if ( ! is_array( $file ) || UPLOAD_ERR_NO_FILE === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return false;
		}
		list( $is_upload, $mode ) = $this->upload_mode();
		$checked                  = Upload::check_uploaded( $file, $is_upload );
		$version                  = is_wp_error( $checked ) ? $checked : Documents::add_version(
			$id,
			$checked,
			array(
				'label' => $this->text( 'perfdocs_label', 40 ),
				'date'  => $this->text( 'perfdocs_date', 10 ),
				'note'  => $this->text( 'perfdocs_note', 200 ),
			),
			$mode
		);
		if ( is_wp_error( $version ) ) {
			$messages[] = array(
				'type' => 'error',
				'text' => $version->get_error_message(),
			);
			return false;
		}
		$row                  = (array) Versions::get( $version );
		$data['post_excerpt'] = trim( (string) ( $row['file_name'] ?? '' ) . ' ' . (string) ( $row['label'] ?? '' ) );

		$messages[] = array(
			'type' => 'success',
			/* translators: %d: the version number. */
			'text' => sprintf( __( 'Version %d added.', 'performant-document-library' ), (int) ( $row['number'] ?? 0 ) ),
		);
		return true;
	}

	/**
	 * No publishing without a title or a kept version.
	 *
	 * @param int                             $id       Document ID.
	 * @param array<string,mixed>             $data     Post data.
	 * @param bool                            $added    Whether a version was just added.
	 * @param array<int,array<string,string>> $messages Messages so far (added to).
	 * @return array<string,mixed>
	 */
	private function publishing_rules( int $id, array $data, bool $added, array &$messages ): array {
		if ( '' === trim( (string) $data['post_title'] ) ) {
			$data['post_status'] = 'draft';
			$messages[]          = array(
				'type' => 'error',
				'text' => __( 'Enter a title.', 'performant-document-library' ),
			);
		}
		if ( $added ) {
			return $data;
		}
		$kept = Versions::kept_count( $id );
		if ( is_wp_error( $kept ) || $kept < 1 ) {
			$data['post_status'] = 'draft';
			$messages[]          = array(
				'type' => 'error',
				'text' => is_wp_error( $kept ) ? __( "The versions can't be read right now.", 'performant-document-library' ) : __( 'Add a file before publishing.', 'performant-document-library' ),
			);
		}
		return $data;
	}

	/**
	 * A password protects nothing and `private` is not ours: access is "Who can download".
	 *
	 * @param array<string,mixed>             $data     Post data.
	 * @param array<int,array<string,string>> $messages Messages so far (added to).
	 * @return array<string,mixed>
	 */
	private function visibility_rules( array $data, array &$messages ): array {
		$changed = '' !== (string) ( $data['post_password'] ?? '' ) || 'private' === $data['post_status'];
		if ( $changed ) {
			$data['post_password'] = '';
			if ( 'private' === $data['post_status'] ) {
				$data['post_status'] = 'draft';
			}
			$messages[] = array(
				'type' => 'error',
				'text' => __( "Use 'Who can download' to limit a document.", 'performant-document-library' ),
			);
		}
		return $data;
	}

	/**
	 * Save what isn't a post field: access and the current version's label, date and note.
	 *
	 * @param int $post_id Document ID.
	 */
	public function save_meta( $post_id ): void {
		$post_id = (int) $post_id;
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! $this->verified( $post_id ) ) {
			return;
		}
		$access = $this->text( 'perfdocs_access', 10 );
		$this->save_access( $post_id, $access );
		$this->save_extra( $post_id );
		$this->save_expiry( $post_id );
		$version = absint( $_POST['perfdocs_current_id'] ?? 0 );
		$row     = $version ? Versions::get( $version ) : null;
		if ( ! $row || is_wp_error( $row ) || (int) ( (array) $row )['doc_id'] !== $post_id || 'removed' === ( (array) $row )['state'] ) {
			return;
		}
		Versions::update_meta( $version, $this->text( 'perfdocs_current_label', 40 ), $this->text( 'perfdocs_current_date', 10 ), $this->text( 'perfdocs_current_note', 200 ) );
		Documents::sync_post( $post_id );
	}

	/**
	 * The notice for "Chosen roles" with no role ticked.
	 *
	 * @return array<string,string>
	 */
	public static function choose_a_role(): array {
		return array(
			'type' => 'error',
			'text' => __( 'Choose at least one role.', 'performant-document-library' ),
		);
	}

	/**
	 * Store who can download; "roles" with no valid role keeps what was there and says so.
	 *
	 * @param int    $post_id Document ID.
	 * @param string $access  The posted choice.
	 */
	private function save_access( int $post_id, string $access ): void {
		if ( $post_id < 1 ) {
			return;
		}
		if ( 'roles' === $access ) {
			$slugs = Access::clean_posted( $_POST['perfdocs_roles'] ?? array(), Access::roles( $post_id ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each slug is matched against a strict pattern.
			if ( ! $slugs ) {
				$this->queue( array( self::choose_a_role() ), 'editor' );
				return;
			}
			update_post_meta( $post_id, DocumentType::META_ACCESS, 'roles' );
			delete_post_meta( $post_id, DocumentType::META_ROLE );
			foreach ( $slugs as $slug ) {
				add_post_meta( $post_id, DocumentType::META_ROLE, $slug );
			}
		} elseif ( in_array( $access, array( 'public', 'members' ), true ) ) {
			update_post_meta( $post_id, DocumentType::META_ACCESS, $access );
			delete_post_meta( $post_id, DocumentType::META_ROLE );
		}
	}

	/**
	 * Store the end date: empty clears it, an unreal date clears it with an error, a past date is kept with a warning.
	 *
	 * @param int $post_id Document ID.
	 */
	private function save_expiry( int $post_id ): void {
		if ( $post_id < 1 || ! isset( $_POST['perfdocs_expires'] ) || ! is_string( $_POST['perfdocs_expires'] ) ) {
			return;
		}
		$raw   = trim( sanitize_text_field( wp_unslash( $_POST['perfdocs_expires'] ) ) );
		$date  = Expiry::clean( $raw );
		$notes = array();
		if ( '' === $date ) {
			delete_post_meta( $post_id, DocumentType::META_EXPIRES );
			if ( '' !== $raw ) {
				$notes[] = array(
					'type' => 'error',
					'text' => __( "That end date isn't a real date.", 'performant-document-library' ),
				);
			}
		} else {
			update_post_meta( $post_id, DocumentType::META_EXPIRES, $date );
			if ( $date < Expiry::today() ) {
				$notes[] = array(
					'type' => 'warning',
					'text' => __( "This date has passed: visitors can't download this document.", 'performant-document-library' ),
				);
			}
		}
		$this->queue( $notes, 'editor' );
	}

	/**
	 * Store the posted extra details: the first five rows, cleaned by ExtraDetails.
	 *
	 * @param int $post_id Document ID.
	 */
	private function save_extra( int $post_id ): void {
		if ( ! isset( $_POST['perfdocs_extra'] ) || ! is_array( $_POST['perfdocs_extra'] ) ) {
			return;
		}
		$rows = array_slice( array_values( wp_unslash( $_POST['perfdocs_extra'] ) ), 0, ExtraDetails::MAX_ROWS ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- ExtraDetails::clean() strips and cuts.
		ExtraDetails::write( $post_id, $rows );
	}

	/**
	 * Queue messages for the next load.
	 *
	 * @param array<int,array<string,string>> $messages Messages, in order.
	 * @param string                          $where    'editor' (our meta box) or 'list' (WordPress's document list).
	 */
	public function queue( array $messages, string $where ): void {
		$user = get_current_user_id();
		if ( ! $messages || ! $user ) {
			return;
		}
		$all = get_transient( self::NOTICE_KEY . $user );
		$all = is_array( $all ) ? $all : array();
		foreach ( $messages as $message ) {
			$all[] = $message + array( 'where' => $where );
		}
		set_transient( self::NOTICE_KEY . $user, $all, 60 );
	}

	/**
	 * Read the queued messages for one place, once; the others stay.
	 *
	 * @param string $where 'editor' or 'list'.
	 * @return array<int,array<string,string>>
	 */
	public static function take_notices( string $where ): array {
		$user = get_current_user_id();
		$all  = $user ? get_transient( self::NOTICE_KEY . $user ) : false;
		if ( ! is_array( $all ) ) {
			return array();
		}
		$mine = array_values( array_filter( $all, static fn( $m ) => ( $m['where'] ?? '' ) === $where ) );
		$rest = array_values( array_filter( $all, static fn( $m ) => ( $m['where'] ?? '' ) !== $where ) );
		if ( $rest ) {
			set_transient( self::NOTICE_KEY . $user, $rest, 60 );
		} else {
			delete_transient( self::NOTICE_KEY . $user );
		}
		return $mine;
	}

	/**
	 * The list's columns: ours go after WordPress's two taxonomy columns, the date stays last (SPEC F6).
	 *
	 * @param array<string,string> $columns WordPress's columns.
	 * @return array<string,string>
	 */
	public function list_columns( $columns ) {
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['perfdocs_access']    = __( 'Who can download', 'performant-document-library' );
		$columns['perfdocs_expires']   = __( 'Available until', 'performant-document-library' );
		$columns['perfdocs_version']   = __( 'Current version', 'performant-document-library' );
		$columns['perfdocs_file']      = __( 'File', 'performant-document-library' );
		$columns['perfdocs_downloads'] = __( 'Downloads', 'performant-document-library' );
		if ( null !== $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * One cell of ours. The two reads cover the page's documents and are kept for its other cells.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Document ID.
	 */
	public function list_cell( $column, $post_id ): void {
		static $reads = null;
		if ( 0 !== strpos( (string) $column, 'perfdocs_' ) ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( 'perfdocs_access' === $column ) {
			echo esc_html( EditorBoxes::access_text( $post_id ) );
			return;
		}
		if ( null === $reads || ! isset( $reads['seen'][ $post_id ] ) ) {
			$posts = isset( $GLOBALS['wp_query']->posts ) ? (array) $GLOBALS['wp_query']->posts : array();
			$ids   = array_unique( array_merge( array( $post_id ), array_map( static fn( $p ) => (int) ( $p->ID ?? $p ), $posts ) ) );
			$reads = array(
				'current' => Versions::current_for( $ids ),
				'totals'  => Versions::totals_for( $ids ),
				'seen'    => array_flip( $ids ),
			);
		}
		if ( 'perfdocs_expires' === $column ) {
			echo esc_html( EditorBoxes::expiry_text( $post_id, true ) );
			return;
		}
		$dash = '—';
		if ( 'perfdocs_downloads' === $column ) {
			echo esc_html( is_wp_error( $reads['totals'] ) ? $dash : number_format_i18n( (int) ( $reads['totals'][ $post_id ] ?? 0 ) ) );
			return;
		}
		if ( is_wp_error( $reads['current'] ) ) {
			echo esc_html( $dash );
			return;
		}
		$row = isset( $reads['current'][ $post_id ] ) ? (array) $reads['current'][ $post_id ] : null;
		if ( 'perfdocs_file' === $column ) {
			echo esc_html( $row ? LibraryTable::file( $row ) : __( 'No file', 'performant-document-library' ) );
			return;
		}
		echo esc_html( $row ? (string) $row['label'] : $dash );
		if ( $row && ! empty( $row['version_date'] ) ) {
			echo '<br>' . esc_html( (string) mysql2date( get_option( 'date_format' ), (string) $row['version_date'] ) );
		}
	}

	/**
	 * After Quick Edit or Bulk Edit: show the messages once, at the top of the document list.
	 */
	public function list_notices(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . DocumentType::POST_TYPE !== $screen->id ) {
			return;
		}
		foreach ( self::take_notices( 'list' ) as $message ) {
			printf( '<div class="notice notice-%1$s" data-perfdocs-notice><p>%2$s</p></div>', esc_attr( 'success' === $message['type'] ? 'success' : 'error' ), esc_html( $message['text'] ) );
		}
	}

	/**
	 * "Add New" at the cap shows no editor.
	 */
	public function check_cap(): void {
		if ( DocumentType::POST_TYPE !== ( $_GET['post_type'] ?? '' ) || ! DocumentType::at_cap() ) {
			return;
		}
		$list = esc_url( admin_url( 'edit.php?post_type=' . DocumentType::POST_TYPE ) );
		/* translators: %s: the most documents allowed, such as 2,000. */
		$limit = sprintf( __( '%s documents is the limit. Trashed documents count until the trash is emptied.', 'performant-document-library' ), number_format_i18n( DocumentType::max_documents() ) );
		wp_die(
			'<p>' . esc_html( $limit ) . '</p><p>' . esc_html__( 'A developer can raise it with the perfdocs_max_documents filter.', 'performant-document-library' ) . '</p><p><a href="' . $list . '">' . esc_html__( 'Back to the documents', 'performant-document-library' ) . '</a></p>', // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html__( 'Document Library', 'performant-document-library' ),
			array(
				'response'  => 200,
				'back_link' => false,
			)
		);
	}

	/**
	 * The 403 for a request that isn't allowed.
	 */
	public function refuse(): void {
		wp_die( esc_html__( 'You are not allowed to do this.', 'performant-document-library' ), '', 403 );
	}

	/**
	 * Make current: run it, then go back to the edit screen.
	 */
	public function handle_make_current(): void {
		wp_safe_redirect( $this->run_action( 'make_current' ) );
		exit;
	}

	/**
	 * Remove file: run it, then go back to the edit screen.
	 */
	public function handle_remove_version(): void {
		wp_safe_redirect( $this->run_action( 'remove_version' ) );
		exit;
	}

	/**
	 * Check the capability and nonce, do the action, queue its message; returns where to go.
	 *
	 * @param string $kind make_current or remove_version.
	 */
	public function run_action( string $kind ): string {
		$doc     = absint( $_POST['document'] ?? 0 );
		$version = absint( $_POST['version'] ?? 0 );
		$nonce   = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( DocumentType::capability() ) || ! $version || false === wp_verify_nonce( $nonce, 'perfdocs_version_' . $version ) ) {
			$this->refuse();
		}
		$edit = add_query_arg(
			array(
				'post'   => $doc,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
		if ( 'remove_version' === $kind && empty( $_POST['confirm'] ) ) {
			return add_query_arg( 'perfdocs_confirm', $version, $edit );
		}
		$done = 'make_current' === $kind ? Documents::make_current( $doc, $version ) : Documents::remove_file( $doc, $version );
		$row  = is_wp_error( $done ) ? null : (array) Versions::get( $version );
		if ( is_wp_error( $done ) ) {
			$text = $done->get_error_message();
		} elseif ( 'make_current' === $kind ) {
			/* translators: %d: the version number. */
			$text = sprintf( __( 'Version %d is now current.', 'performant-document-library' ), (int) ( $row['number'] ?? 0 ) );
		} else {
			/* translators: %d: the version number. */
			$text = sprintf( __( 'The file of version %d was removed.', 'performant-document-library' ), (int) ( $row['number'] ?? 0 ) );
		}
		$this->queue(
			array(
				array(
					'type' => is_wp_error( $done ) ? 'error' : 'success',
					'text' => $text,
				),
			),
			'editor'
		);
		return $edit;
	}
}
