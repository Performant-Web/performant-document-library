<?php
/**
 * The status header's line and the run state in the option perfdocs_state (SPEC F6, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * The header never fails because of what it reports on: a table that can't be read leaves out the downloads part.
 */
class Status {

	const OPTION = 'perfdocs_state';

	const MISSING_MAX = 50;

	/**
	 * The state, merged over the defaults, so a missing or damaged option reads as the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$defaults = Lifecycle::default_state();
		$stored   = get_option( self::OPTION );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$state = array_merge( $defaults, $stored );
		if ( ! is_array( $state['missing'] ) ) {
			$state['missing'] = array();
		}
		return $state;
	}

	/**
	 * Change some keys of the state.
	 *
	 * @param array<string, mixed> $changes Keys and new values.
	 */
	public static function update( array $changes ): void {
		update_option( self::OPTION, array_merge( self::state(), $changes ), false );
	}

	/**
	 * Version ids whose file is missing.
	 *
	 * @return int[]
	 */
	public static function missing(): array {
		return array_values( array_map( 'intval', self::state()['missing'] ) );
	}

	/**
	 * Enter a version in the missing list; true only when newly entered.
	 *
	 * @param int $version_id Version id.
	 */
	public static function add_missing( int $version_id ): bool {
		$missing = self::missing();
		if ( in_array( $version_id, $missing, true ) || count( $missing ) >= self::MISSING_MAX ) {
			return false;
		}
		$missing[] = $version_id;
		self::update( array( 'missing' => $missing ) );
		return true;
	}

	/**
	 * Replace the missing list; only the first MISSING_MAX ids are kept.
	 *
	 * @param int[] $version_ids Version ids, in the order to keep them.
	 */
	public static function replace_missing( array $version_ids ): void {
		$ids = array_slice( array_values( array_unique( array_map( 'intval', $version_ids ) ) ), 0, self::MISSING_MAX );
		if ( self::missing() !== $ids ) {
			self::update( array( 'missing' => $ids ) );
		}
	}

	/**
	 * Take versions out of the missing list.
	 *
	 * @param int|int[] $version_ids One id or several.
	 */
	public static function remove_missing( $version_ids ): void {
		$ids     = array_map( 'intval', (array) $version_ids );
		$missing = self::missing();
		$kept    = array_values( array_diff( $missing, $ids ) );
		if ( $kept !== $missing ) {
			self::update( array( 'missing' => $kept ) );
		}
	}

	/**
	 * The count for the header: "50 or more" once the list is full.
	 */
	public static function missing_count_label(): string {
		$count = count( self::missing() );
		return $count >= self::MISSING_MAX ? __( '50 or more', 'performant-document-library' ) : number_format_i18n( $count );
	}

	/**
	 * The header's first matching line.
	 *
	 * @return array{colour: string, text: string, links?: array<int, array{title: string, url: string}>}
	 */
	public static function header(): array {
		$error = (string) self::state()['table_error'];
		if ( '' !== $error ) {
			/* translators: %s: the database's error text. */
			return self::line( 'red', sprintf( __( "The plugin's table could not be created: %s", 'performant-document-library' ), $error ) );
		}
		if ( ! Store::ensure() ) {
			return self::line( 'red', __( "The documents folder can't be written. Ask your host to make the uploads folder writable.", 'performant-document-library' ) );
		}
		$amber = self::amber();
		if ( null !== $amber ) {
			return $amber;
		}
		$counts = (array) wp_count_posts( DocumentType::POST_TYPE );
		unset( $counts['trash'], $counts['auto-draft'] );
		if ( array_sum( array_map( 'intval', $counts ) ) > 0 ) {
			return self::line( 'green', self::green_text( (int) ( $counts['publish'] ?? 0 ) ) );
		}
		return self::line( 'grey', __( 'No documents yet. Add one, or add several files at once.', 'performant-document-library' ) );
	}

	/**
	 * The first amber line that applies: clean-up held, files missing, document cap.
	 *
	 * @return array{colour: string, text: string, links?: array<int, array{title: string, url: string}>}|null
	 */
	private static function amber(): ?array {
		$held = self::held_text();
		if ( null !== $held ) {
			return self::line( 'amber', $held );
		}
		$missing = self::missing();
		if ( $missing ) {
			$count = count( $missing );
			/* translators: %s: number of files, or "50 or more". */
			$text = sprintf( _n( "%s file is missing from the documents folder. Open each document, upload the file again as a new version, then remove the version marked 'File missing'.", "%s files are missing from the documents folder. Open each document, upload the file again as a new version, then remove the version marked 'File missing'.", $count, 'performant-document-library' ), self::missing_count_label() );
			return self::line( 'amber', $text, self::missing_links( array_slice( $missing, 0, 10 ) ) );
		}
		if ( DocumentType::at_cap() ) {
			$max = DocumentType::max_documents();
			/* translators: %s: the document limit. */
			$text = sprintf( _n( '%s document is the limit.', '%s documents is the limit.', $max, 'performant-document-library' ), number_format_i18n( $max ) );
			return self::line( 'amber', $text . ' ' . __( 'Trashed documents count until the trash is emptied.', 'performant-document-library' ) . ' ' . __( 'A developer can raise it with the `perfdocs_max_documents` filter.', 'performant-document-library' ) );
		}
		return null;
	}

	/**
	 * The clean-up-held line, or null when it was not held. A damaged value reads as the general read failure.
	 */
	private static function held_text(): ?string {
		$held = self::state()['cleanup_held'] ?? null;
		if ( ! is_array( $held ) || ! $held ) {
			return null;
		}
		$reasons = array(
			'table_missing'   => __( "the plugin's table is missing", 'performant-document-library' ),
			'read_failed'     => __( "the plugin's table could not be read", 'performant-document-library' ),
			'table_untrusted' => __( "the plugin's table has no current version for a document that had one", 'performant-document-library' ),
		);
		$reason  = (string) ( $held['reason'] ?? '' );
		$reason  = $reasons[ $reason ] ?? $reasons['read_failed'];
		$time    = isset( $held['time'] ) && is_numeric( $held['time'] ) ? (int) $held['time'] : time();
		/* translators: 1: date, 2: the reason. */
		return sprintf( __( "The daily clean-up deleted nothing on %1\$s: %2\$s. No file will be deleted until the table can be read and matches the documents again. Restore the plugin's table from a backup, or ask your host.", 'performant-document-library' ), wp_date( get_option( 'date_format' ), $time ), $reason );
	}

	/**
	 * One link per document for the first missing versions; none when the table can't be read.
	 *
	 * @param int[] $version_ids Version IDs.
	 * @return array<int, array{title: string, url: string}>
	 */
	private static function missing_links( array $version_ids ): array {
		$map = Versions::documents_for( $version_ids );
		if ( is_wp_error( $map ) ) {
			return array();
		}
		$doc_ids = array();
		foreach ( $version_ids as $id ) {
			if ( isset( $map[ $id ] ) ) {
				$doc_ids[ $map[ $id ] ] = $map[ $id ];
			}
		}
		_prime_post_caches( array_values( $doc_ids ), false, false );
		$links = array();
		foreach ( $doc_ids as $doc_id ) {
			$url = get_edit_post_link( $doc_id, 'raw' );
			if ( $url ) {
				$links[] = array(
					'title' => get_the_title( $doc_id ),
					'url'   => $url,
				);
			}
		}
		return $links;
	}

	/**
	 * The Documents counts, shared by the screen and GET /status: published, drafts, and published documents not public.
	 *
	 * @return array{published: int, drafts: int, members: int, expired: int}
	 */
	public static function counts(): array {
		$counts = (array) wp_count_posts( DocumentType::POST_TYPE );
		return array(
			'published' => (int) ( $counts['publish'] ?? 0 ),
			'drafts'    => (int) ( $counts['draft'] ?? 0 ) + (int) ( $counts['pending'] ?? 0 ) + (int) ( $counts['future'] ?? 0 ) + (int) ( $counts['private'] ?? 0 ),
			'members'   => self::members_only_count(),
			'expired'   => self::expired_count(),
		);
	}

	/**
	 * Published documents whose end date is earlier than today (SPEC F13): one COUNT with a meta join.
	 */
	public static function expired_count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_value <> '' AND m.meta_value < %s",
				DocumentType::META_EXPIRES,
				DocumentType::POST_TYPE,
				Expiry::today()
			)
		);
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
	 * The green line's text.
	 *
	 * @param int $published Published documents.
	 */
	private static function green_text( int $published ): string {
		/* translators: %s: number of documents. */
		$text      = sprintf( _n( '%s document published.', '%s documents published.', $published, 'performant-document-library' ), number_format_i18n( $published ) );
		$downloads = Versions::total_downloads();
		if ( is_wp_error( $downloads ) ) {
			return $text;
		}
		/* translators: %s: number of downloads. */
		return $text . ' ' . sprintf( _n( '%s download counted.', '%s downloads counted.', $downloads, 'performant-document-library' ), number_format_i18n( $downloads ) );
	}

	/**
	 * One header line.
	 *
	 * @param string                                        $colour red, amber, green or grey.
	 * @param string                                        $text   The text.
	 * @param array<int, array{title: string, url: string}> $links  Links printed after the text.
	 * @return array{colour: string, text: string, links?: array<int, array{title: string, url: string}>}
	 */
	private static function line( string $colour, string $text, array $links = array() ): array {
		$line = array(
			'colour' => $colour,
			'text'   => $text,
		);
		if ( $links ) {
			$line['links'] = $links;
		}
		return $line;
	}

	/**
	 * The fields of Copy diagnostics and Site Health → Info, in order (SPEC F6, CORE C8).
	 *
	 * @return array<string, string>
	 */
	public static function diagnostics(): array {
		return DiagnosticFields::all();
	}

	/**
	 * Print the header, inside our screen only.
	 */
	public static function render_header(): void {
		$header  = self::header();
		$classes = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
			'grey'  => 'notice-info',
		);
		$links   = array();
		foreach ( $header['links'] ?? array() as $link ) {
			$links[] = '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['title'] ) . '</a>';
		}
		printf(
			'<div class="notice %1$s inline perfdocs-status perfdocs-status-%2$s"><p>%3$s</p>%4$s</div>',
			esc_attr( $classes[ $header['colour'] ] ?? 'notice-info' ),
			esc_attr( $header['colour'] ),
			esc_html( $header['text'] ),
			$links ? '<p>' . implode( ', ', $links ) . '</p>' : '' // phpcs:ignore WordPress.Security.EscapeOutput -- each link is escaped above.
		);
	}
}
