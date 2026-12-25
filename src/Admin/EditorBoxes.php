<?php
/**
 * What the document edit screen shows: the "Document" and "File and versions" meta boxes (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;

// phpcs:disable WordPress.Security.NonceVerification -- reading the confirmation link only draws a question; the change itself is a nonced POST.

/**
 * Draws only. Saving and the version actions are DocumentEditor's. Everything stored is escaped on output.
 */
class EditorBoxes {

	/**
	 * Action forms, printed after the edit form (a form can't sit inside a form).
	 *
	 * @var string[]
	 */
	private static array $forms = array();

	/**
	 * Add the two boxes.
	 */
	public static function add(): void {
		add_meta_box( 'perfdocs-document', __( 'Document', 'performant-document-library' ), array( self::class, 'document_box' ), DocumentType::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'perfdocs-versions', __( 'File and versions', 'performant-document-library' ), array( self::class, 'versions_box' ), DocumentType::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * The stable link of a document, with a version when given.
	 *
	 * @param int $id     Document ID.
	 * @param int $number Version number, or 0.
	 */
	public static function link( int $id, int $number = 0 ): string {
		$args = array( 'perfdocs_doc' => $id );
		if ( $number ) {
			$args['v'] = $number;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * The "Document" box: description, who can download, the stable link.
	 *
	 * @param \WP_Post $post The document.
	 */
	public static function document_box( $post ): void {
		wp_nonce_field( 'perfdocs_editor_' . $post->ID, 'perfdocs_editor_nonce' );
		echo '<p><label for="perfdocs-description"><strong>' . esc_html__( 'Description', 'performant-document-library' ) . '</strong></label></p>';
		printf(
			'<textarea id="perfdocs-description" name="perfdocs_description" rows="4" maxlength="%1$d" class="large-text">%2$s</textarea>',
			(int) DocumentType::DESCRIPTION_MAX,
			esc_textarea( (string) $post->post_content )
		);
		$access = DocumentType::access( (int) $post->ID );
		echo '<p><strong>' . esc_html__( 'Who can download', 'performant-document-library' ) . '</strong></p>';
		printf( '<p><label><input type="radio" name="perfdocs_access" value="public"%s> %s</label><br>', checked( 'public', $access, false ), esc_html__( 'Everyone', 'performant-document-library' ) );
		printf( '<label><input type="radio" name="perfdocs_access" value="members"%s> %s</label><br>', checked( 'members', $access, false ), esc_html__( 'Logged-in users only', 'performant-document-library' ) );
		printf( '<label><input type="radio" name="perfdocs_access" value="roles"%s> %s</label></p>', checked( 'roles', $access, false ), esc_html__( 'Chosen roles', 'performant-document-library' ) );
		self::role_fieldset( Access::roles( (int) $post->ID ), 'roles' !== $access );
		self::expiry_field( (int) $post->ID );
		self::extra_rows( (int) $post->ID );
		if ( 'auto-draft' !== $post->post_status ) {
			echo '<p><label for="perfdocs-link"><strong>' . esc_html__( 'Link to this document', 'performant-document-library' ) . '</strong></label></p>';
			printf( '<p><input type="text" id="perfdocs-link" class="large-text" readonly value="%s"> <button type="button" class="button" data-perfdocs-copy="perfdocs-link">%s</button></p>', esc_attr( self::link( (int) $post->ID ) ), esc_html__( 'Copy', 'performant-document-library' ) );
		}
	}

	/**
	 * The role checkboxes, always printed so they work without JavaScript; the inline script hides them.
	 *
	 * @param string[] $stored Slugs stored on the document (ticked).
	 * @param bool     $hidden Whether to start hidden.
	 */
	public static function role_fieldset( array $stored, bool $hidden ): void {
		printf( '<fieldset data-perfdocs-roles%s><legend>%s</legend>', $hidden ? ' hidden' : '', esc_html__( 'Roles', 'performant-document-library' ) );
		foreach ( Access::role_choices( $stored ) as $slug => $label ) {
			printf( '<label><input type="checkbox" name="perfdocs_roles[]" value="%s"%s> %s</label><br>', esc_attr( $slug ), checked( in_array( $slug, $stored, true ), true, false ), esc_html( $label ) );
		}
		echo '</fieldset>';
	}

	/**
	 * The list column text: Everyone, Logged-in users only, or the chosen roles.
	 *
	 * @param int $doc_id Document ID.
	 */
	public static function access_text( int $doc_id ): string {
		$access = DocumentType::access( $doc_id );
		if ( 'public' === $access ) {
			return __( 'Everyone', 'performant-document-library' );
		}
		if ( 'roles' !== $access ) {
			return __( 'Logged-in users only', 'performant-document-library' );
		}
		$stored  = Access::roles( $doc_id );
		$choices = Access::role_choices( $stored );
		/* translators: %s: role names, comma-separated. */
		return sprintf( __( 'Roles: %s', 'performant-document-library' ), implode( ', ', array_intersect_key( $choices, array_flip( $stored ) ) ) );
	}

	/**
	 * The "Available until" field and what it means right now.
	 *
	 * @param int $doc_id Document ID.
	 */
	private static function expiry_field( int $doc_id ): void {
		printf(
			'<p><label for="perfdocs-expires"><strong>%1$s</strong></label><br><input type="date" name="perfdocs_expires" id="perfdocs-expires" value="%2$s"><br><span class="description">%3$s</span></p>',
			esc_html__( 'Available until', 'performant-document-library' ),
			esc_attr( Expiry::date( $doc_id ) ),
			esc_html( self::expiry_text( $doc_id, false ) )
		);
	}

	/**
	 * "No end date" (or "No end" in the list), the date, or "Expired <date>".
	 *
	 * @param int  $doc_id Document ID.
	 * @param bool $short  True for the list column.
	 */
	public static function expiry_text( int $doc_id, bool $short ): string {
		$date = Expiry::date( $doc_id );
		if ( '' === $date ) {
			return $short ? __( 'No end', 'performant-document-library' ) : __( 'No end date', 'performant-document-library' );
		}
		$shown = (string) mysql2date( (string) get_option( 'date_format' ), $date );
		if ( ! Expiry::is_expired( $doc_id ) ) {
			return $short ? $shown : '';
		}
		/* translators: %s: a date. */
		return sprintf( __( 'Expired %s', 'performant-document-library' ), $shown );
	}

	/**
	 * The "Extra details" rows: five of name and value.
	 *
	 * @param int $doc_id Document ID.
	 */
	private static function extra_rows( int $doc_id ): void {
		$details = ExtraDetails::read( $doc_id );
		echo '<p><strong>' . esc_html__( 'Extra details', 'performant-document-library' ) . '</strong></p>';
		for ( $i = 0; $i < ExtraDetails::MAX_ROWS; $i++ ) {
			$n = $i + 1;
			printf(
				'<p><input type="text" name="perfdocs_extra[%1$d][name]" maxlength="%2$d" value="%3$s" aria-label="%4$s"> <input type="text" name="perfdocs_extra[%1$d][value]" maxlength="%5$d" class="regular-text" value="%6$s" aria-label="%7$s"></p>',
				(int) $i,
				(int) ExtraDetails::NAME_MAX,
				esc_attr( $details[ $i ]['name'] ?? '' ),
				/* translators: %d: row number 1 to 5. */
				esc_attr( sprintf( __( 'Detail %d name', 'performant-document-library' ), $n ) ),
				(int) ExtraDetails::VALUE_MAX,
				esc_attr( $details[ $i ]['value'] ?? '' ),
				/* translators: %d: row number 1 to 5. */
				esc_attr( sprintf( __( 'Detail %d value', 'performant-document-library' ), $n ) )
			);
		}
	}

	/**
	 * The "File and versions" box.
	 *
	 * @param \WP_Post $post The document.
	 */
	public static function versions_box( $post ): void {
		foreach ( DocumentEditor::take_notices( 'editor' ) as $message ) {
			printf( '<div class="notice notice-%1$s inline" data-perfdocs-notice><p>%2$s</p></div>', esc_attr( in_array( $message['type'], array( 'success', 'warning' ), true ) ? $message['type'] : 'error' ), esc_html( $message['text'] ) );
		}
		$rows = Versions::for_document( (int) $post->ID );
		if ( is_wp_error( $rows ) ) {
			echo '<p>' . esc_html__( "The versions can't be read right now.", 'performant-document-library' ) . '</p>';
			return;
		}
		$rows = array_map( static fn( $r ) => (array) $r, $rows );
		foreach ( $rows as $row ) {
			if ( 'current' === $row['state'] ) {
				self::current_fields( $row );
			}
		}
		self::upload_fields();
		self::table( (int) $post->ID, $rows );
	}

	/**
	 * The current version's own label, date and note.
	 *
	 * @param array<string,mixed> $row The current version.
	 */
	private static function current_fields( array $row ): void {
		echo '<h4>' . esc_html__( 'Current version', 'performant-document-library' ) . '</h4>';
		printf( '<input type="hidden" name="perfdocs_current_id" value="%d">', (int) $row['id'] );
		printf( '<p><label>%s <input type="text" name="perfdocs_current_label" maxlength="40" value="%s"></label> ', esc_html__( 'Label', 'performant-document-library' ), esc_attr( (string) $row['label'] ) );
		printf( '<label>%s <input type="date" name="perfdocs_current_date" value="%s"></label></p>', esc_html__( 'Date', 'performant-document-library' ), esc_attr( (string) $row['version_date'] ) );
		printf( '<p><label>%s <input type="text" name="perfdocs_current_note" class="large-text" maxlength="200" value="%s"></label></p>', esc_html__( 'Note', 'performant-document-library' ), esc_attr( (string) $row['note'] ) );
	}

	/**
	 * Upload a new version.
	 */
	private static function upload_fields(): void {
		echo '<h4>' . esc_html__( 'Upload a new version', 'performant-document-library' ) . '</h4>';
		printf( '<p><input type="file" name="perfdocs_file" aria-label="%s"></p>', esc_attr__( 'File', 'performant-document-library' ) );
		printf( '<p><label>%s <input type="text" name="perfdocs_label" maxlength="40"></label> ', esc_html__( 'Label', 'performant-document-library' ) );
		printf( '<label>%s <input type="date" name="perfdocs_date" value="%s"></label></p>', esc_html__( 'Date', 'performant-document-library' ), esc_attr( (string) wp_date( 'Y-m-d' ) ) );
		printf( '<p><label>%s <input type="text" name="perfdocs_note" class="large-text" maxlength="200"></label></p>', esc_html__( 'Note', 'performant-document-library' ) );
		/* translators: %s: a size such as 2 MB. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Maximum file size: %s.', 'performant-document-library' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
	}

	/**
	 * The versions table, newest first.
	 *
	 * @param int                            $doc_id Document ID.
	 * @param array<int,array<string,mixed>> $rows   Every version.
	 */
	private static function table( int $doc_id, array $rows ): void {
		if ( ! $rows ) {
			return;
		}
		$labels  = array(
			'current'    => __( 'Current', 'performant-document-library' ),
			'superseded' => __( 'Superseded', 'performant-document-library' ),
			'removed'    => __( 'File removed', 'performant-document-library' ),
		);
		$missing = Status::missing();
		$confirm = absint( $_GET['perfdocs_confirm'] ?? 0 );
		// The wrapper lets a narrow screen scroll the table inside its box, not past the box edge.
		echo '<h4>' . esc_html__( 'Versions', 'performant-document-library' ) . '</h4><div class="perfdocs-versions-scroll"><table class="widefat striped"><thead><tr>';
		foreach ( array( '#', __( 'Label', 'performant-document-library' ), __( 'Date', 'performant-document-library' ), __( 'File', 'performant-document-library' ), __( 'Size', 'performant-document-library' ), __( 'State', 'performant-document-library' ), __( 'Downloads', 'performant-document-library' ), __( 'Actions', 'performant-document-library' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$state = isset( $labels[ $row['state'] ] ) ? $row['state'] : 'removed';
			$gone  = 'removed' !== $state && ! Store::readable( (string) $row['stored_name'] );
			self::track_missing( (int) $row['id'], $gone, $missing );
			printf(
				'<tr><td>%1$d</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s%7$s</td><td>%8$d</td><td>',
				(int) $row['number'],
				esc_html( (string) $row['label'] ),
				esc_html( (string) $row['version_date'] ),
				esc_html( (string) $row['file_name'] ),
				'removed' === $state ? '' : esc_html( (string) size_format( (int) $row['size'] ) ),
				esc_html( $labels[ $state ] ),
				$gone ? ' <strong>' . esc_html__( 'File missing', 'performant-document-library' ) . '</strong>' : '',
				(int) $row['downloads']
			);
			self::actions( $doc_id, $row, $state, $confirm );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Keep the missing list in step with what the folder holds.
	 *
	 * @param int   $id      Version ID.
	 * @param bool  $gone    Whether its file can't be read.
	 * @param int[] $missing The list now.
	 */
	private static function track_missing( int $id, bool $gone, array $missing ): void {
		if ( $gone ) {
			Status::add_missing( $id );
		} elseif ( in_array( $id, $missing, true ) ) {
			Status::remove_missing( $id );
		}
	}

	/**
	 * The buttons for one row, or the question when a removal waits for its confirmation.
	 *
	 * @param int                 $doc_id  Document ID.
	 * @param array<string,mixed> $row     The version.
	 * @param string              $state   Its state.
	 * @param int                 $confirm The version a removal waits on, or 0.
	 */
	private static function actions( int $doc_id, array $row, string $state, int $confirm ): void {
		if ( 'removed' === $state ) {
			return;
		}
		printf( '<a href="%s">%s</a>', esc_url( self::link( $doc_id, (int) $row['number'] ) ), esc_html__( 'Download', 'performant-document-library' ) );
		if ( 'superseded' !== $state ) {
			return;
		}
		echo ' ' . self::button( $doc_id, (int) $row['id'], 'make_current', __( 'Make current', 'performant-document-library' ), false ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in button().
		if ( $confirm === (int) $row['id'] ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: version number, 2: its label, 3: its size. */
					__( "Remove the file of version %1\$d (%2\$s, %3\$s)? This can't be undone.", 'performant-document-library' ),
					(int) $row['number'],
					(string) $row['label'],
					(string) size_format( (int) $row['size'] )
				)
			) . '</p>' . self::button( $doc_id, (int) $row['id'], 'remove_version', __( 'Remove file', 'performant-document-library' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput
			printf( ' <a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $doc_id, 'raw' ) ), esc_html__( 'Cancel', 'performant-document-library' ) );
		} else {
			echo ' ' . self::button( $doc_id, (int) $row['id'], 'remove_version', __( 'Remove file', 'performant-document-library' ), false ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/**
	 * A button tied (by its `form` attribute) to a form of its own, printed after the edit form.
	 *
	 * @param int    $doc_id  Document ID.
	 * @param int    $version Version ID.
	 * @param string $action  make_current or remove_version.
	 * @param string $label   Button text.
	 * @param bool   $confirm Whether this is the confirmed removal.
	 */
	private static function button( int $doc_id, int $version, string $action, string $label, bool $confirm ): string {
		$form          = 'perfdocs-' . $action . '-' . $version . ( $confirm ? '-yes' : '' );
		self::$forms[] = sprintf(
			'<form method="post" id="%1$s" action="%2$s"><input type="hidden" name="action" value="perfdocs_%3$s"><input type="hidden" name="document" value="%4$d"><input type="hidden" name="version" value="%5$d">%6$s%7$s</form>',
			esc_attr( $form ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $action ),
			$doc_id,
			$version,
			$confirm ? '<input type="hidden" name="confirm" value="1">' : '',
			wp_nonce_field( 'perfdocs_version_' . $version, '_wpnonce', false, false )
		);
		return sprintf( '<button type="submit" class="button button-small" form="%s">%s</button>', esc_attr( $form ), esc_html( $label ) );
	}

	/**
	 * Print the action forms (after the edit form).
	 */
	public static function footer(): void {
		echo implode( '', self::$forms ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts in button().
		self::$forms = array();
	}

	/**
	 * Inline CSS and the Copy button's script, on our edit screens only.
	 */
	public static function head(): void {
		$screen = get_current_screen();
		if ( ! $screen || DocumentType::POST_TYPE !== $screen->post_type ) {
			return;
		}
		echo '<style>#visibility{display:none}#perfdocs-versions td,#perfdocs-versions th{vertical-align:top}#perfdocs-versions .perfdocs-versions-scroll{overflow-x:auto}</style>';
		wp_print_inline_script_tag( "document.addEventListener('change',function(e){if(e.target.name!=='perfdocs_access'){return;}var f=document.querySelector('[data-perfdocs-roles]');if(f){f.hidden=e.target.value!=='roles';}});document.addEventListener('click',function(e){var b=e.target.closest('[data-perfdocs-copy]');if(!b||!navigator.clipboard){return;}var f=document.getElementById(b.getAttribute('data-perfdocs-copy'));f.select();navigator.clipboard.writeText(f.value);});" );
	}
}
