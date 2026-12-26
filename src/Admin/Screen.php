<?php
/**
 * Media → Document Library: one server-rendered screen (SPEC F6, §9 Admin UI).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\Core;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Lifecycle;
use Performant\DocumentLibrary\ProtectionCheck;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Versions;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- save_keep_data() and handle_check() check the capability and nonce first; the one value is compared, not stored raw.

/**
 * No tabs, no settings, no script. Nothing is printed outside this screen.
 */
class Screen {

	const SLUG = 'performant-document-library';

	const KEEP_ACTION = 'perfdocs_keep_data';

	const KEEP_OPTION = 'perfdocs_keep_data';

	const CHECK_ACTION = 'perfdocs_check_protection';

	/**
	 * Add the submenu, the "Keep data" action and the "Check now" action.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::KEEP_ACTION, array( self::class, 'handle_keep_data' ) );
		add_action( 'admin_post_nopriv_' . self::KEEP_ACTION, array( self::class, 'refuse' ) );
		add_action( 'admin_post_' . self::CHECK_ACTION, array( self::class, 'handle_check' ) );
		add_action( 'admin_post_nopriv_' . self::CHECK_ACTION, array( self::class, 'refuse' ) );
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
		$uid = get_current_user_id();
		// One read for the options this screen reads, so later reads cost no query (SPEC §10).
		wp_prime_option_caches( array( 'perfdocs_state', 'perfdocs_events', 'perfdocs_keep_data', '_transient_perfdocs_notice_' . $uid, '_transient_timeout_perfdocs_notice_' . $uid, 'stylesheet_root' ) );
		if ( is_multisite() ) {
			// The network settings Copy diagnostics and the upload limit read, in one query.
			wp_prime_site_option_caches( array( 'fileupload_maxk', 'upload_space_check_disabled', 'active_sitewide_plugins', '_site_transient_theme_roots', '_site_transient_timeout_theme_roots' ) );
		}
		self::prepare();
		echo '<div class="wrap"><h1>' . esc_html__( 'Document Library', 'performant-document-library' ) . '</h1>';
		Status::render_header();
		self::render_notices();
		self::render_documents();
		self::render_protection();
		echo '<h2>' . esc_html__( 'Add several at once', 'performant-document-library' ) . '</h2>';
		BulkAdd::render_form();
		MediaImport::render();
		self::render_most_downloaded();
		self::render_foot();
		echo '</div>';
	}

	/**
	 * The 403 for anyone who isn't allowed, and for a logged-out request.
	 */
	public static function refuse(): void {
		wp_die( esc_html__( 'You are not allowed to do this.', 'performant-document-library' ), '', 403 );
	}

	/**
	 * "Check now": run the folder check, queue its result, go back to our screen.
	 */
	public static function handle_check(): void {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( DocumentType::capability() ) || '' === $nonce || false === wp_verify_nonce( $nonce, self::CHECK_ACTION ) ) {
			self::refuse();
		}
		$result = ProtectionCheck::run();
		$notice = array();
		if ( 'unwritable' === $result['state'] ) {
			$notice[] = array(
				'type'  => 'error',
				'text'  => __( "The documents folder can't be written. Ask your host to make the uploads folder writable.", 'performant-document-library' ),
				'where' => 'screen',
			);
		} elseif ( 'unknown' === $result['state'] ) {
			$notice[] = array(
				'type'  => 'error',
				'text'  => $result['error'],
				'where' => 'protection',
			);
		}
		( new DocumentEditor() )->queue( $notice, 'screen' );
		wp_safe_redirect( admin_url( 'upload.php?page=' . self::SLUG ), 303 );
		exit;
	}

	/**
	 * The Folder protection section: the stored state's line and the "Check now" form.
	 */
	private static function render_protection(): void {
		$state = Status::state();
		/* translators: %s: the date and time of the last check. */
		$when = $state['protection_checked'] ? sprintf( __( 'Checked %s.', 'performant-document-library' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $state['protection_checked'] ) ) : '';
		echo '<h2>' . esc_html__( 'Folder protection', 'performant-document-library' ) . '</h2><div class="perfdocs-protection" data-state="' . esc_attr( (string) $state['protection'] ) . '">';
		switch ( $state['protection'] ) {
			case 'blocked':
				echo '<p>' . esc_html( __( 'Your web server refuses direct requests to the documents folder.', 'performant-document-library' ) . ' ' . $when ) . '</p>';
				break;
			case 'open':
				echo '<p>' . esc_html__( "Your web server would hand over a file from the documents folder to someone who knew its exact address. Those addresses are random, 32 characters long and never shown, so documents can still only be reached through their links. To close this as well, add this rule to your server's configuration:", 'performant-document-library' ) . '</p>';
				echo '<pre>' . esc_html( ProtectionCheck::rule() ) . '</pre><p>' . esc_html( $when ) . '</p>';
				break;
			case 'unknown':
				$errors = DocumentEditor::take_notices( 'protection' );
				$error  = $errors ? (string) $errors[0]['text'] : '';
				/* translators: %s: the transport error's code and message. */
				$line = '' !== $error ? sprintf( __( 'The check could not reach this site from itself: %s. Try again, or ask your host.', 'performant-document-library' ), $error ) : __( 'The check could not reach this site from itself. Try again, or ask your host.', 'performant-document-library' );
				echo '<p>' . esc_html( $line ) . '</p>';
				break;
			default:
				echo '<p>' . esc_html__( 'Not checked yet.', 'performant-document-library' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::CHECK_ACTION ) . '">';
		wp_nonce_field( self::CHECK_ACTION );
		echo '<button type="submit" class="button">' . esc_html__( 'Check now', 'performant-document-library' ) . '</button></form></div>';
	}

	/**
	 * The result of "Add several at once", shown once.
	 */
	private static function render_notices(): void {
		foreach ( DocumentEditor::take_notices( 'screen' ) as $message ) {
			printf( '<div class="notice notice-%1$s" data-perfdocs-notice><p>%2$s</p></div>', esc_attr( 'success' === $message['type'] ? 'success' : 'error' ), esc_html( $message['text'] ) );
		}
	}

	/**
	 * The Documents section: counts and the four buttons.
	 */
	private static function render_documents(): void {
		$counts    = Status::counts();
		$published = $counts['published'];
		$drafts    = $counts['drafts'];
		$members   = $counts['members'];
		$expired   = $counts['expired'];
		echo '<h2>' . esc_html__( 'Documents', 'performant-document-library' ) . '</h2><p>';
		/* translators: 1: published documents, 2: drafts, 3: documents for logged-in users only. */
		$line = __( '%1$s, %2$s, %3$s.', 'performant-document-library' );
		$text = sprintf(
			$line,
			/* translators: %s: number of documents. */
			sprintf( _n( '%s published', '%s published', $published, 'performant-document-library' ), number_format_i18n( $published ) ),
			/* translators: %s: number of documents. */
			sprintf( _n( '%s draft', '%s drafts', $drafts, 'performant-document-library' ), number_format_i18n( $drafts ) ),
			/* translators: %s: number of documents. */
				sprintf( _n( '%s for logged-in users only', '%s for logged-in users only', $members, 'performant-document-library' ), number_format_i18n( $members ) )
		);
		if ( $expired > 0 ) {
			/* translators: %s: number of documents past their end date. */
			$text = rtrim( $text, '.' ) . sprintf( __( ', %s expired', 'performant-document-library' ), number_format_i18n( $expired ) ) . '.';
		}
		echo esc_html( $text );
		echo '</p><p>';
		$buttons = array(
			array( 'edit.php?post_type=' . DocumentType::POST_TYPE, __( 'All documents', 'performant-document-library' ), '' ),
			array( 'post-new.php?post_type=' . DocumentType::POST_TYPE, __( 'Add document', 'performant-document-library' ), ' button-primary' ),
			array( 'edit-tags.php?taxonomy=perfdocs_category&post_type=' . DocumentType::POST_TYPE, __( 'Categories', 'performant-document-library' ), '' ),
			array( 'edit-tags.php?taxonomy=perfdocs_type&post_type=' . DocumentType::POST_TYPE, __( 'Document types', 'performant-document-library' ), '' ),
		);
		foreach ( $buttons as $button ) {
			printf( '<a class="button%1$s" href="%2$s">%3$s</a> ', esc_attr( $button[2] ), esc_url( admin_url( $button[0] ) ), esc_html( $button[1] ) );
		}
		echo '</p>';
	}

	/**
	 * The ten published documents with the most downloads.
	 */
	private static function render_most_downloaded(): void {
		echo '<h2>' . esc_html__( 'Most downloaded', 'performant-document-library' ) . '</h2>';
		$rows = Versions::most_downloaded( 10 );
		if ( is_wp_error( $rows ) ) {
			echo '<p>' . esc_html__( "The download counts can't be read right now.", 'performant-document-library' ) . '</p>';
			return;
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No downloads counted yet.', 'performant-document-library' ) . '</p>';
			return;
		}
		_prime_post_caches( array_column( $rows, 'doc_id' ), false, false );
		echo '<table class="widefat striped perfdocs-most-downloaded"><thead><tr><th>' . esc_html__( 'Document', 'performant-document-library' ) . '</th><th>' . esc_html__( 'Downloads', 'performant-document-library' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			printf(
				'<tr><td><a href="%1$s">%2$s</a></td><td>%3$s</td></tr>',
				esc_url( (string) get_edit_post_link( $row['doc_id'], 'raw' ) ),
				esc_html( get_the_title( $row['doc_id'] ) ),
				esc_html( number_format_i18n( $row['total'] ) )
			);
		}
		echo '</tbody></table><p>' . esc_html__( 'Counts are requests for a file, not people. Nothing about a visitor is stored.', 'performant-document-library' ) . '</p>';
	}

	/**
	 * The "Keep data" box at the foot: uninstall keeps documents and files only when it is ticked (SPEC F6).
	 */
	public static function render_foot(): void {
		echo '<h2>' . esc_html__( 'When the plugin is deleted', 'performant-document-library' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::KEEP_ACTION ) . '">';
		wp_nonce_field( self::KEEP_ACTION );
		printf(
			'<p><label><input type="checkbox" name="keep_data" value="1"%1$s> %2$s</label></p>',
			checked( '1' === get_option( self::KEEP_OPTION ), true, false ),
			esc_html__( 'Keep documents and files when the plugin is deleted', 'performant-document-library' )
		);
		echo '<p class="description">' . esc_html__( 'When this is off, deleting the plugin deletes every document and every uploaded file.', 'performant-document-library' ) . '</p>';
		submit_button( __( 'Save', 'performant-document-library' ), 'secondary' );
		echo '</form>';
		Core\Diagnostics::render( Core\Diagnostics::text( Status::diagnostics() ) );
	}

	/**
	 * Save the box, then go back to our screen.
	 */
	public static function handle_keep_data(): void {
		wp_safe_redirect( self::save_keep_data() );
		exit;
	}

	/**
	 * Check the capability and nonce, store '1' or '0' (never autoloaded), queue "Saved."; returns where to go.
	 */
	public static function save_keep_data(): string {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( DocumentType::capability() ) || '' === $nonce || false === wp_verify_nonce( $nonce, self::KEEP_ACTION ) ) {
			self::refuse();
		}
		// Uninstall reads anything but '1' as off, so only an exact tick stores '1'.
		$ticked = isset( $_POST['keep_data'] ) && is_string( $_POST['keep_data'] ) && '1' === wp_unslash( $_POST['keep_data'] );
		update_option( self::KEEP_OPTION, $ticked ? '1' : '0', false );
		$saved = array(
			'type' => 'success',
			'text' => __( 'Saved.', 'performant-document-library' ),
		);
		( new DocumentEditor() )->queue( array( $saved ), 'screen' );
		return admin_url( 'upload.php?page=' . self::SLUG );
	}
}
