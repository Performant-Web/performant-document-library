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
	 * Deactivation keeps every option, table and file (SPEC §14). CleanupJob adds its unscheduling here.
	 */
	public static function deactivate(): void {
	}

	/**
	 * Set up the current site, in order. Safe to run any number of times.
	 */
	public static function set_up_site(): void {
		$made = Versions::create_table();
		Store::ensure();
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
		$dir = Store::dir();
		if ( is_dir( $dir ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( WP_Filesystem() ) {
				global $wp_filesystem;
				$wp_filesystem->rmdir( $dir, true );
			}
		}
		restore_current_blog();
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
