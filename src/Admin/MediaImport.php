<?php
/**
 * Import from the Media Library: the section of our screen and its admin-post.php handler (SPEC F15).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Admin;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Importer;
use Performant\DocumentLibrary\Upload;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the nonce and capability are checked first in run(); every value is cleaned where it is read.

/**
 * Copies Media Library files into documents. The attachments are never changed.
 */
class MediaImport {

	const ACTION = 'perfdocs_import_media';

	const PER_PAGE = 20;

	/**
	 * Hook the handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'refuse' ) );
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
		wp_safe_redirect( $this->run(), 303 );
		exit;
	}

	/**
	 * Check, import the ticked files, queue the result; returns where to go.
	 */
	public function run(): string {
		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! current_user_can( DocumentType::capability() ) || '' === $nonce || false === wp_verify_nonce( $nonce, self::ACTION ) ) {
			$this->refuse();
		}
		$ids   = $this->posted_ids();
		$roles = Access::clean_posted( $_POST['perfdocs_roles'] ?? array() );
		$wants = isset( $_POST['perfdocs_access'] ) && 'roles' === $_POST['perfdocs_access'];
		$error = $this->input_error( $ids, $wants, $roles );
		$where = admin_url( 'upload.php?page=' . Screen::SLUG );
		if ( '' !== $error ) {
			( new DocumentEditor() )->queue( array( self::message( 'error', $error ) ), 'screen' );
			return $where;
		}
		$access  = $wants ? 'roles' : ( isset( $_POST['perfdocs_access'] ) && 'members' === $_POST['perfdocs_access'] ? 'members' : 'public' );
		$terms   = $this->posted_terms();
		$publish = ! empty( $_POST['perfdocs_publish'] );
		$added   = 0;
		$refused = array();
		foreach ( $ids as $id ) {
			$done = Importer::from_attachment( $id, $terms, $access, $roles, $publish );
			if ( is_wp_error( $done ) ) {
				$refused[] = self::message( 'error', get_the_title( $id ) . ': ' . $done->get_error_message() );
			} else {
				++$added;
			}
		}
		/* translators: 1: files added, 2: files refused. */
		$summary = sprintf( __( '%1$s added, %2$s refused.', 'performant-document-library' ), number_format_i18n( $added ), number_format_i18n( count( $refused ) ) );
		( new DocumentEditor() )->queue( array_merge( array( self::message( $refused ? 'error' : 'success', $summary ) ), $refused ), 'screen' );
		return $where;
	}

	/**
	 * Why nothing may be imported, or ''.
	 *
	 * @param int[]    $ids   The ticked attachments.
	 * @param bool     $wants Whether "Chosen roles" was picked.
	 * @param string[] $roles The valid ticked roles.
	 */
	private function input_error( array $ids, bool $wants, array $roles ): string {
		if ( count( $ids ) > self::PER_PAGE ) {
			return __( 'Choose up to 20 files at a time.', 'performant-document-library' );
		}
		if ( ! $ids ) {
			return __( 'Tick at least one file.', 'performant-document-library' );
		}
		return $wants && ! $roles ? __( 'Choose at least one role.', 'performant-document-library' ) : '';
	}

	/**
	 * A screen notice.
	 *
	 * @param string $type 'error' or 'success'.
	 * @param string $text The text.
	 * @return array<string,string>
	 */
	private static function message( string $type, string $text ): array {
		return array(
			'type' => $type,
			'text' => $text,
		);
	}

	/**
	 * The ticked attachment IDs, in the order posted, without repeats.
	 *
	 * @return int[]
	 */
	private function posted_ids(): array {
		$posted = $_POST['perfdocs_media'] ?? array();
		$ids    = is_array( $posted ) ? array_map( 'absint', array_filter( $posted, 'is_scalar' ) ) : array();
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * The ticked categories and types, as term IDs by taxonomy.
	 *
	 * @return array<string,int[]>
	 */
	private function posted_terms(): array {
		$posted = isset( $_POST['tax_input'] ) && is_array( $_POST['tax_input'] ) ? $_POST['tax_input'] : array();
		$terms  = array();
		foreach ( array( DocumentType::CATEGORY, DocumentType::TYPE ) as $taxonomy ) {
			$terms[ $taxonomy ] = isset( $posted[ $taxonomy ] ) && is_array( $posted[ $taxonomy ] ) ? array_map( 'absint', $posted[ $taxonomy ] ) : array();
		}
		return $terms;
	}

	/**
	 * One page of attachments of an allowed type, newest first; one more than a page is read to know if there is a next.
	 *
	 * @param string $search The search words.
	 * @param int    $page   The page, from 1.
	 * @return \WP_Post[]
	 */
	public static function find( string $search, int $page ): array {
		$mimes = array();
		foreach ( array_keys( Upload::allowed_types() ) as $ext ) {
			$mime = wp_check_filetype( 'file.' . $ext )['type'];
			if ( $mime ) {
				$mimes[ $mime ] = true;
			}
		}
		$query = new \WP_Query(
			array(
				'post_type'           => 'attachment',
				'post_status'         => 'inherit',
				'post_mime_type'      => $mimes ? array_keys( $mimes ) : 'application/x-none',
				'orderby'             => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'posts_per_page'      => self::PER_PAGE + 1,
				'offset'              => ( max( 1, $page ) - 1 ) * self::PER_PAGE,
				's'                   => $search,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);
		return array_values( array_filter( (array) $query->posts, static fn( $post ): bool => $post instanceof \WP_Post ) );
	}

	/**
	 * The section: the list with its search and form, or the state that replaces it.
	 */
	public static function render(): void {
		$search = isset( $_GET['perfdocs_media_s'] ) && is_string( $_GET['perfdocs_media_s'] ) ? sanitize_text_field( wp_unslash( $_GET['perfdocs_media_s'] ) ) : '';
		$page   = isset( $_GET['perfdocs_media_page'] ) ? max( 1, absint( $_GET['perfdocs_media_page'] ) ) : 1;
		$posts  = self::find( $search, $page );
		echo '<h2>' . esc_html__( 'Import from the Media Library', 'performant-document-library' ) . '</h2>';
		if ( ! $posts && '' === $search && 1 === $page ) {
			echo '<p>' . esc_html__( 'No files in the Media Library can be imported.', 'performant-document-library' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( "Files are copied. The original stays in the Media Library, where anyone who knows its address can still open it. Delete it there once you've checked the copy.", 'performant-document-library' ) . '</p>';
		self::render_search( $search );
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'No files match.', 'performant-document-library' ) . '</p>';
			return;
		}
		$action = add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
		echo '<form id="perfdocs-media-import" method="post" action="' . esc_url( $action ) . '"><ul>';
		foreach ( array_slice( $posts, 0, self::PER_PAGE ) as $post ) {
			echo '<li><label><input type="checkbox" name="perfdocs_media[]" value="' . esc_attr( (string) $post->ID ) . '"> ' . esc_html( get_the_title( $post ) ) . '</label> <span>' . esc_html( self::describe( $post->ID ) ) . '</span></li>';
		}
		echo '</ul>';
		BulkAdd::render_choices();
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Copy to the library', 'performant-document-library' ) . '</button></p></form>';
		self::render_paging( $search, $page, count( $posts ) > self::PER_PAGE );
	}

	/**
	 * The extension in capitals and the size, "—" when the file can't be read.
	 *
	 * @param int $id The attachment.
	 */
	private static function describe( int $id ): string {
		$file = get_attached_file( $id );
		$size = $file ? @filesize( $file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- an unreadable file is shown as a dash.
		$ext  = strtoupper( pathinfo( (string) $file, PATHINFO_EXTENSION ) );
		return $ext . ', ' . ( false === $size ? '—' : size_format( $size ) );
	}

	/**
	 * The search box: a GET form back to our screen.
	 *
	 * @param string $search The current words.
	 */
	private static function render_search( string $search ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'upload.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( Screen::SLUG ) . '">';
		echo '<input type="search" name="perfdocs_media_s" value="' . esc_attr( $search ) . '" aria-label="' . esc_attr__( 'Search the Media Library', 'performant-document-library' ) . '"> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Search', 'performant-document-library' ) . '</button></form>';
	}

	/**
	 * "Previous" and "Next".
	 *
	 * @param string $search The current words.
	 * @param int    $page   The current page.
	 * @param bool   $more   Whether there is a next page.
	 */
	private static function render_paging( string $search, int $page, bool $more ): void {
		$link = static fn( int $to, string $text ): string => '<a href="' . esc_url(
			add_query_arg(
				array(
					'page'                => Screen::SLUG,
					'perfdocs_media_s'    => $search,
					'perfdocs_media_page' => $to,
				),
				admin_url( 'upload.php' )
			)
		) . '">' . esc_html( $text ) . '</a> ';
		echo '<p>';
		echo $page > 1 ? $link( $page - 1, __( 'Previous', 'performant-document-library' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $link.
		echo $more ? $link( $page + 1, __( 'Next', 'performant-document-library' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $link.
		echo '</p>';
	}
}
