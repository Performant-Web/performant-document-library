<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfdocs_like  = '%' . $wpdb->esc_like( 'perfdocs' ) . '%';
$perfdocs_found = array();
$perfdocs_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfdocs_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfdocs_found[] = $where . ':' . $name;
	}
};

$perfdocs_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfdocs_sites as $perfdocs_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfdocs_site );
	}
	$perfdocs_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfdocs_like ) );
	$perfdocs_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfdocs_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfdocs_hooks ) {
		foreach ( array_keys( (array) $perfdocs_hooks ) as $perfdocs_hook ) {
			if ( false !== strpos( (string) $perfdocs_hook, 'perfdocs' ) ) {
				$perfdocs_found[] = 'cron:' . $perfdocs_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfdocs_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfdocs' ) . '%' ) );
	$perfdocs_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfdocs_groups ) ) ) ) {
		$perfdocs_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfdocs_groups} WHERE slug LIKE %s", $perfdocs_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfdocs_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfdocs_like ) );
}
$perfdocs_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfdocs_like ) );
foreach ( $perfdocs_sites as $perfdocs_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfdocs_site );
	}
	$perfdocs_uploads = wp_upload_dir( null, false )['basedir'];
	foreach ( (array) glob( $perfdocs_uploads . '/*perfdocs*' ) as $perfdocs_path ) {
		$perfdocs_found[] = 'uploads:' . basename( (string) $perfdocs_path );
	}
	// The store folder (Store::FOLDER), named in readme.txt.
	if ( is_dir( $perfdocs_uploads . '/performant-document-library' ) ) {
		$perfdocs_found[] = 'uploads:performant-document-library';
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}

$perfdocs_found = array_values( array_unique( $perfdocs_found ) );
sort( $perfdocs_found );
echo wp_json_encode( $perfdocs_found );
