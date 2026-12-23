<?php
/**
 * Activation, per-site set-up, migrations, multisite hooks and the privacy text (SPEC §11, §13, §14).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_Site;

/**
 * Nothing here makes a request, shows a notice or throws: a failure is only what
 * perfdocs_state['table_error'] and Store::ensure() say, which our screen shows.
 */
class Lifecycle {

	/**
	 * The schema number, separate from the plugin version; migrations are keyed on it (CORE C12).
	 */
	const DB_VERSION = 1;

	const PRIVACY_TEXT = "This site's document library counts how many times each file is requested. It stores nothing about who requested it.";

	/**
	 * Hook the lifecycle parts that run after activation.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'run_migrations' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_text' ) );
		add_action( 'wp_initialize_site', array( self::class, 'initialize_site' ), 20 );
		add_action( 'wp_uninitialize_site', array( self::class, 'remove_store' ), 5 );
		add_filter( 'wpmu_drop_tables', array( self::class, 'drop_tables' ), 10, 2 );
	}

	/**
	 * Activation. Network activation sets up the main site only; the rest are set up lazily (SPEC §11).
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			$main = get_main_site_id();
			switch_to_blog( $main );
			self::set_up_site();
			restore_current_blog();
			return;
		}
		self::set_up_site();
	}

	/**
	 * Deactivation keeps every option, table and file and unschedules the clean-up on every site (SPEC §14).
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			Core\Jobs::unschedule( 'cleanup' );
			return;
		}
		for ( $offset = 0; ; $offset += 100 ) {
			$sites = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			if ( empty( $sites ) ) {
				return;
			}
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				Core\Jobs::unschedule( 'cleanup' );
				restore_current_blog();
			}
		}
	}

	/**
	 * Set up the current site, in order. Safe to run any number of times.
	 */
	public static function set_up_site(): void {
		$made = Versions::create_table();
		Store::ensure();
		Core\Jobs::schedule_daily( 'cleanup' );
		add_option( 'perfdocs_db_version', (string) self::DB_VERSION, '', true );
		add_option( 'perfdocs_state', self::default_state(), '', false );

		$state = get_option( 'perfdocs_state' );
		$state = is_array( $state ) ? $state : self::default_state();
		$error = true === $made ? '' : (string) $made;
		if ( ( $state['table_error'] ?? null ) !== $error ) {
			$state['table_error'] = $error;
			update_option( 'perfdocs_state', $state, false );
		}
	}

	/**
	 * Set the current site up when it never was (a site that existed before network activation).
	 */
	public static function maybe_set_up_site(): void {
		if ( false === get_option( 'perfdocs_db_version' ) ) {
			self::set_up_site();
		}
	}

	/**
	 * The starting value of perfdocs_state (SPEC §9).
	 *
	 * @return array<string, mixed>
	 */
	public static function default_state(): array {
		return array(
			'protection'         => 'unchecked',
			'protection_checked' => 0,
			'missing'            => array(),
			'table_error'        => '',
			'cleanup_held'       => array(),
		);
	}

	/**
	 * The admin_init entry: migrate to the current schema.
	 */
	public static function run_migrations(): void {
		self::migrate( self::DB_VERSION );
	}

	/**
	 * Run each migration after the stored schema number, up to the target, in order.
	 *
	 * @param int $target The schema number to reach.
	 */
	public static function migrate( int $target = self::DB_VERSION ): void {
		$stored = get_option( 'perfdocs_db_version' );
		if ( false === $stored ) {
			return; // Not set up here yet: maybe_set_up_site() does that.
		}
		$stored = (int) $stored;
		if ( $stored >= $target ) {
			return;
		}
		/**
		 * Migrations keyed by the schema number they bring the site to; each is a callable.
		 *
		 * @param array<int, callable> $migrations Registry, empty in v0.1.
		 */
		$migrations = apply_filters( 'perfdocs_migrations', array() );
		for ( $version = $stored + 1; $version <= $target; $version++ ) {
			if ( isset( $migrations[ $version ] ) ) {
				call_user_func( $migrations[ $version ] );
			}
			update_option( 'perfdocs_db_version', (string) $version, true );
		}
	}

	/**
	 * The privacy-policy suggestion (SPEC §13).
	 */
	public static function add_privacy_text(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Performant Document Library', self::PRIVACY_TEXT );
		}
	}

	/**
	 * A new site gets its own table and store when the plugin is network-active.
	 *
	 * @param WP_Site $site The new site.
	 */
	public static function initialize_site( WP_Site $site ): void {
		if ( ! self::network_active() ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::set_up_site();
		restore_current_blog();
	}

	/**
	 * A deleted site loses its store folder, before WordPress removes its uploads.
	 *
	 * @param WP_Site $site The site being deleted.
	 */
	public static function remove_store( WP_Site $site ): void {
		switch_to_blog( (int) $site->blog_id );
		Store::remove_all();
		restore_current_blog();
	}

	/**
	 * Uninstall: every site, 100 at a time on multisite, each honouring its own "Keep data" (SPEC §14).
	 */
	public static function uninstall(): void {
		if ( function_exists( 'set_time_limit' ) && false === strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- one request deletes everything and can't be resumed (SPEC §14).
		}
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		for ( $offset = 0; ; $offset += 100 ) {
			$sites = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			if ( empty( $sites ) ) {
				return;
			}
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
		}
	}

	/**
	 * Uninstall the current site. A failed read of "Keep data" deletes nothing (SPEC Must never 4).
	 */
	public static function uninstall_site(): void {
		global $wpdb;
		// get_option() hides a database error, so read the row directly and look at last_error.
		$keep = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'perfdocs_keep_data' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '' !== $wpdb->last_error ) {
			Core\Events::failure( 'uninstall_read_failed' );
			return;
		}
		if ( '1' !== $keep ) {
			self::delete_library();
		}
		delete_option( 'perfdocs_state' );
		self::delete_notices();
		Core\Jobs::unschedule( 'cleanup' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'perfdocs' );
		}
		delete_option( 'perfdocs_jobs' ); // Last: unschedule() saves the jobs' progress back to it.
	}

	/**
	 * The queued editor notices (perfdocs_notice_* transients): each through delete_transient() so a cached copy goes too.
	 */
	private static function delete_notices(): void {
		global $wpdb;
		$prefix = '_transient_perfdocs_notice_';
		$names  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $names as $name ) {
			delete_transient( substr( (string) $name, strlen( '_transient_' ) ) );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%', $wpdb->esc_like( '_transient_timeout_perfdocs_notice_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete the documents with their files, then the terms, the table, the folder and the kept options.
	 * Files go before their posts and the table before the folder, so a cut-short run leaves rows naming files.
	 */
	private static function delete_library(): void {
		global $wpdb;
		DocumentType::register(); // The plugin's hooks don't run during uninstall; wp_delete_term() needs the taxonomies.
		$last = 0;
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID > %d ORDER BY ID ASC LIMIT 100", DocumentType::POST_TYPE, $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $ids as $id ) {
				$last = (int) $id;
				self::delete_document( $last );
			}
			$full = 100 === count( $ids );
		} while ( $full );

		foreach ( array( DocumentType::CATEGORY, DocumentType::TYPE ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
				wp_delete_term( (int) $term_id, $taxonomy );
			}
			delete_option( $taxonomy . '_children' ); // WordPress's cache of a hierarchical taxonomy's tree.
		}
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- our own table name.
		Store::remove_all();
		foreach ( array( 'perfdocs_db_version', 'perfdocs_keep_data', 'perfdocs_events' ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Delete one document's stored files, then the post. An unreadable table leaves the files to the folder removal.
	 *
	 * @param int $id Document ID.
	 */
	private static function delete_document( int $id ): void {
		$rows = Versions::for_document( $id );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( ! empty( $row->stored_name ) ) {
					Store::delete( (string) $row->stored_name );
				}
			}
		}
		wp_delete_post( $id, true );
	}

	/**
	 * Let WordPress drop the site's versions table with its own.
	 *
	 * @param string[] $tables  Tables to drop.
	 * @param int      $site_id The site.
	 * @return string[]
	 */
	public static function drop_tables( array $tables, $site_id ) {
		global $wpdb;
		$tables[] = $wpdb->get_blog_prefix( (int) $site_id ) . 'perfdocs_versions';
		return $tables;
	}

	/**
	 * Whether the plugin is active for the whole network.
	 */
	private static function network_active(): bool {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active_for_network( plugin_basename( PERFDOCS_FILE ) );
	}
}
