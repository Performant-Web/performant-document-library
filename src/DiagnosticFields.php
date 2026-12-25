<?php
/**
 * The plugin's own lines of Copy diagnostics (SPEC F6): counts, versions, the store, the protection, the caps.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * Only numbers, states and dates: no titles, file names or stored names. A failed read says so, never "0".
 */
class DiagnosticFields {

	const UNREADABLE = "can't be read";

	/**
	 * Every line, in order: the environment, then ours.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$state  = Status::state();
		$status = self::status_word( $state );
		return array_merge(
			Core\Diagnostics::environment(),
			array(
				'Documents' => self::documents(),
			),
			self::counted(),
			array(
				'Store'             => self::store(),
				'Folder protection' => self::protection( $state ),
				'Missing files'     => Status::missing_count_label(),
				'Upload limit'      => (string) size_format( wp_max_upload_size() ),
				'Zip limit'         => round( Front\ZipDownload::limit() / MB_IN_BYTES ) . ' MB',
				'max_file_uploads'  => (string) ini_get( 'max_file_uploads' ),
				'fileinfo'          => extension_loaded( 'fileinfo' ) ? 'loaded' : 'missing',
				'Caps'              => sprintf( 'documents %d, kept versions per document %d, version numbers 200', DocumentType::max_documents(), Documents::max_versions() ),
				'Status'            => $status,
				'Recent events'     => Core\Diagnostics::events( 20 ),
			)
		);
	}

	/**
	 * The Site Health → Info section: the same fields, all safe to share.
	 *
	 * @param mixed $info Site Health's sections.
	 * @return array<mixed>
	 */
	public static function site_health( $info ): array {
		$info   = (array) $info;
		$fields = array();
		foreach ( Status::diagnostics() as $label => $value ) {
			$fields[ $label ] = array(
				'label'   => $label,
				'value'   => $value,
				'private' => false,
			);
		}
		$info['performant-document-library'] = array(
			'label'  => __( 'Document Library', 'performant-document-library' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Run a grouped read quietly (the database's text is never shown); null when it failed.
	 *
	 * @param string $sql Prepared SQL.
	 * @return array<int, array<string, string>>|null
	 */
	private static function read( string $sql ): ?array {
		global $wpdb;
		$quiet            = $wpdb->suppress_errors( true );
		$wpdb->last_error = '';
		$rows             = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared by the caller; uncached on purpose.
		$failed           = self::failed();
		$wpdb->suppress_errors( $quiet );
		return $failed || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * Whether the last query failed.
	 *
	 * @phpstan-impure
	 */
	private static function failed(): bool {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * Published, draft (SPEC's sense: draft, pending, scheduled, private) and trashed documents; the count WordPress caches for the header.
	 */
	private static function documents(): string {
		$by = array_map( 'intval', (array) wp_count_posts( DocumentType::POST_TYPE ) );
		$n  = static fn( array $keys ): int => (int) array_sum( array_map( static fn( $k ) => $by[ $k ] ?? 0, $keys ) );
		return sprintf( '%d published, %d draft, %d trashed', $n( array( 'publish' ) ), $n( array( 'draft', 'pending', 'future', 'private' ) ), $n( array( 'trash' ) ) );
	}

	/**
	 * The Access and Versions lines. One read (the screen's query budget, SPEC §10), so when it fails all three say so.
	 *
	 * @return array<string, string>
	 */
	private static function counted(): array {
		global $wpdb;
		$rows = self::read(
			$wpdb->prepare(
				"SELECT 'a' AS t, CASE m.meta_value WHEN 'public' THEN 'public' WHEN 'roles' THEN 'roles' ELSE 'members' END AS k, COUNT(*) AS n, 0 AS s FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft' ) GROUP BY k UNION ALL SELECT 'v' AS t, state AS k, COUNT(*) AS n, SUM(size) AS s FROM " . Versions::table() . " GROUP BY state UNION ALL SELECT 'e' AS t, 'x' AS k, COUNT(*) AS n, COALESCE( SUM( e.meta_value < %s ), 0 ) AS s FROM {$wpdb->posts} q INNER JOIN {$wpdb->postmeta} e ON e.post_id = q.ID AND e.meta_key = %s WHERE q.post_type = %s AND q.post_status NOT IN ( 'trash', 'auto-draft' ) AND e.meta_value <> ''", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- our own table name.
				DocumentType::META_ACCESS,
				DocumentType::POST_TYPE,
				Expiry::today(),
				DocumentType::META_EXPIRES,
				DocumentType::POST_TYPE
			)
		);
		if ( null === $rows ) {
			return array(
				'Access'                     => self::UNREADABLE,
				'Documents with an end date' => self::UNREADABLE,
				'Expired documents'          => self::UNREADABLE,
				'Versions'                   => self::UNREADABLE,
				'Kept files size'            => self::UNREADABLE,
			);
		}
		$n = array();
		$s = array();
		foreach ( $rows as $row ) {
			$n[ $row['t'] . $row['k'] ] = (int) $row['n'];
			$s[ $row['t'] . $row['k'] ] = (int) $row['s'];
		}
		return array(
			'Access'                     => sprintf( '%d Everyone, %d Logged-in users only, %d Chosen roles', $n['apublic'] ?? 0, $n['amembers'] ?? 0, $n['aroles'] ?? 0 ),
			'Documents with an end date' => (string) ( $n['ex'] ?? 0 ),
			'Expired documents'          => (string) ( $s['ex'] ?? 0 ),
			'Versions'                   => sprintf( '%d current, %d superseded, %d removed', $n['vcurrent'] ?? 0, $n['vsuperseded'] ?? 0, $n['vremoved'] ?? 0 ),
			'Kept files size'            => (string) size_format( ( $s['vcurrent'] ?? 0 ) + ( $s['vsuperseded'] ?? 0 ) ),
		);
	}

	/**
	 * The store's path relative to the uploads folder, and whether it can be written.
	 */
	private static function store(): string {
		$uploads  = wp_upload_dir( null, false );
		$relative = ltrim( substr( Store::dir(), strlen( $uploads['basedir'] ) ), '/\\' ) . '/';
		return $relative . ' ' . ( wp_is_writable( Store::dir() ) ? 'writable' : 'not writable' );
	}

	/**
	 * The stored protection state and its date.
	 *
	 * @param array<string, mixed> $state The run state.
	 */
	private static function protection( array $state ): string {
		$checked = (int) $state['protection_checked'];
		if ( 'unchecked' === $state['protection'] || $checked <= 0 ) {
			return 'unchecked';
		}
		return sanitize_key( (string) $state['protection'] ) . ' ' . gmdate( 'Y-m-d H:i', $checked ) . ' UTC';
	}

	/**
	 * The header's condition as one word, never its text.
	 *
	 * @param array<string, mixed> $state The run state.
	 */
	private static function status_word( array $state ): string {
		if ( '' !== (string) $state['table_error'] ) {
			return 'table_error';
		}
		if ( ! Store::ensure() ) {
			return 'store_unwritable';
		}
		if ( is_array( $state['cleanup_held'] ) && $state['cleanup_held'] ) {
			return 'cleanup_held';
		}
		if ( $state['missing'] ) {
			return 'missing';
		}
		// The counts WordPress already cached for the header, so no second query (SPEC §10).
		$counts = (array) wp_count_posts( DocumentType::POST_TYPE );
		unset( $counts['auto-draft'] );
		if ( array_sum( array_map( 'intval', $counts ) ) >= DocumentType::max_documents() ) {
			return 'cap';
		}
		unset( $counts['trash'] );
		return array_sum( array_map( 'intval', $counts ) ) > 0 ? 'ok' : 'empty';
	}
}
