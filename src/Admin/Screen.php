<?php
/**
 * Media → Document Library: one server-rendered screen (SPEC F6, §9 Admin UI).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Lifecycle;
use Performant\DocumentLibrary\ProtectionCheck;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Versions;

/**
 * No tabs, no settings, no script. Nothing is printed outside this screen.
 */
class Screen {

	const SLUG = 'performant-document-library';

	const CHECK_ACTION = 'perfdocs_check_protection';

	/**
	 * Add the submenu.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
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
		self::prepare();
		echo '<div class="wrap"><h1>' . esc_html__( 'Document Library', 'performant-document-library' ) . '</h1>';
		Status::render_header();
		self::render_notices();
		self::render_documents();
		self::render_protection();
		echo '<h2>' . esc_html__( 'Add several at once', 'performant-document-library' ) . '</h2>';
		BulkAdd::render_form();
		self::render_most_downloaded();
		echo '</div>';
	}

	/**
	 * The 403 for a request that isn't allowed.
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
		$counts    = (array) wp_count_posts( DocumentType::POST_TYPE );
		$published = (int) ( $counts['publish'] ?? 0 );
		$drafts    = (int) ( $counts['draft'] ?? 0 ) + (int) ( $counts['pending'] ?? 0 ) + (int) ( $counts['future'] ?? 0 ) + (int) ( $counts['private'] ?? 0 );
		$members   = self::members_only_count();
		echo '<h2>' . esc_html__( 'Documents', 'performant-document-library' ) . '</h2><p>';
		/* translators: 1: published documents, 2: drafts, 3: documents for logged-in users only. */
		$line = __( '%1$s, %2$s, %3$s.', 'performant-document-library' );
		echo esc_html(
			sprintf(
				$line,
				/* translators: %s: number of documents. */
				sprintf( _n( '%s published', '%s published', $published, 'performant-document-library' ), number_format_i18n( $published ) ),
				/* translators: %s: number of documents. */
				sprintf( _n( '%s draft', '%s drafts', $drafts, 'performant-document-library' ), number_format_i18n( $drafts ) ),
				/* translators: %s: number of documents. */
				sprintf( _n( '%s for logged-in users only', '%s for logged-in users only', $members, 'performant-document-library' ), number_format_i18n( $members ) )
			)
		);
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
	 * Published documents whose access is not exactly public; a missing value counts as members (SPEC F1).
	 */
	private static function members_only_count(): int {
		global $wpdb;
		// One COUNT joined to postmeta; an uncached count is wanted on this screen.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'publish' AND ( m.meta_value IS NULL OR m.meta_value <> 'public' )",
				DocumentType::META_ACCESS,
				DocumentType::POST_TYPE
			)
		);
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
}
