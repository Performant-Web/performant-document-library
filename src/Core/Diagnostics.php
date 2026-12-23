<?php
/**
 * Copy diagnostics (CORE C8): the environment lines, the block's text and its screen part.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Core;

/**
 * Versions and counts only: nothing personal, no titles, no file names, nothing about a visitor.
 */
class Diagnostics {

	/**
	 * The generic lines: WordPress, PHP, database, server, site, plugins and theme.
	 *
	 * @return array<string, string>
	 */
	public static function environment(): array {
		global $wpdb;
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$home   = wp_parse_url( home_url() );
		$site   = ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' );
		return array(
			'WordPress'      => get_bloginfo( 'version' ),
			'PHP'            => PHP_VERSION,
			'Database'       => sanitize_text_field( (string) $wpdb->db_server_info() ),
			'Web server'     => '' !== $server ? $server : 'unknown',
			'Site'           => $site,
			'Multisite'      => is_multisite() ? 'yes' : 'no',
			'Plugin version' => defined( 'PERFDOCS_VERSION' ) ? (string) PERFDOCS_VERSION : 'unknown',
			'Keep data'      => '1' === get_option( 'perfdocs_keep_data' ) ? 'on' : 'off',
			'Schema version' => (string) get_option( 'perfdocs_db_version', 'unknown' ),
			'Active plugins' => self::plugins(),
			'Theme'          => self::theme(),
			'Job runner'     => Jobs::runner(),
			'Next clean-up'  => self::next( Jobs::next_run( 'cleanup' ) ),
		);
	}

	/**
	 * The active plugins' names and versions.
	 */
	private static function plugins(): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$list = array();
		foreach ( array_unique( $active ) as $file ) {
			$path = WP_PLUGIN_DIR . '/' . $file;
			if ( is_string( $file ) && is_readable( $path ) ) {
				$data   = get_plugin_data( $path, false, false );
				$list[] = sanitize_text_field( $data['Name'] ) . ' ' . sanitize_text_field( $data['Version'] );
			}
		}
		sort( $list );
		return $list ? implode( ', ', $list ) : 'none';
	}

	/**
	 * The theme's name and version.
	 */
	private static function theme(): string {
		$theme = wp_get_theme();
		return sanitize_text_field( (string) $theme->get( 'Name' ) ) . ' ' . sanitize_text_field( (string) $theme->get( 'Version' ) );
	}

	/**
	 * A time in UTC, or "not scheduled".
	 *
	 * @param int $time Unix time, 0 for none.
	 */
	private static function next( int $time ): string {
		return $time > 0 ? gmdate( 'Y-m-d H:i', $time ) . ' UTC' : 'not scheduled';
	}

	/**
	 * The last entries of our own log, one line each.
	 *
	 * @param int $limit How many.
	 */
	public static function events( int $limit = 20 ): string {
		$lines = array();
		foreach ( Events::recent( $limit ) as $entry ) {
			$parts = array( gmdate( 'Y-m-d H:i', (int) ( $entry['time'] ?? 0 ) ), (string) ( $entry['type'] ?? '' ), (string) ( $entry['code'] ?? '' ) );
			foreach ( (array) ( $entry['context'] ?? array() ) as $key => $value ) {
				$parts[] = $key . '=' . ( is_scalar( $value ) ? $value : '' );
			}
			$lines[] = implode( ' ', array_filter( $parts, static fn( string $part ): bool => '' !== $part ) );
		}
		return $lines ? "\n  " . implode( "\n  ", $lines ) : 'none';
	}

	/**
	 * The block: one `Label: value` line per field.
	 *
	 * @param array<string, string> $fields Label and value.
	 */
	public static function text( array $fields ): string {
		$lines = array();
		foreach ( $fields as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Print the heading, the textarea and the Copy button. The textarea works without JavaScript.
	 *
	 * @param string $text The block.
	 */
	public static function render( string $text ): void {
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-document-library' ) . '</h2>';
		echo '<p>' . esc_html__( "Paste this in a support request. It holds versions and counts, never your documents' titles or files.", 'performant-document-library' ) . '</p>';
		echo '<p><label for="perfdocs-diagnostics" class="screen-reader-text">' . esc_html__( 'Diagnostics to copy', 'performant-document-library' ) . '</label>';
		echo '<textarea id="perfdocs-diagnostics" rows="12" class="large-text code" readonly>' . esc_textarea( $text ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfdocs-copy-diagnostics" hidden>' . esc_html__( 'Copy', 'performant-document-library' ) . '</button> ';
		echo '<span id="perfdocs-copy-done" role="status" aria-live="polite"></span></p>';
		$done = wp_json_encode( __( 'Copied.', 'performant-document-library' ) );
		echo '<script>( function () { var b = document.getElementById( "perfdocs-copy-diagnostics" ), t = document.getElementById( "perfdocs-diagnostics" ), s = document.getElementById( "perfdocs-copy-done" );';
		echo 'b.hidden = false; b.addEventListener( "click", function () { var ok = function () { s.textContent = ' . $done . '; }; t.select();'; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_json_encode().
		echo 'if ( navigator.clipboard && navigator.clipboard.writeText ) { navigator.clipboard.writeText( t.value ).then( ok, function () { document.execCommand( "copy" ); ok(); } ); } else { document.execCommand( "copy" ); ok(); } } ); }() );</script>';
	}
}
