<?php
/**
 * Covers Lifecycle: set-up, migrations, multisite (SPEC §11, §14).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use Performant\DocumentLibrary\Lifecycle;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Activation is idempotent and never fatal; migrations run once; sites get their own set-up.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->reset();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_filters( 'perfdocs_migrations' );
		$this->reset();
		parent::tear_down();
	}

	private function reset() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perfdocs_db_version' );
		delete_option( 'perfdocs_state' );
		foreach ( array( 'index.php', '.htaccess' ) as $file ) {
			wp_delete_file( Store::dir() . '/' . $file );
		}
	}

	public function test_activation_sets_everything_up() {
		Lifecycle::activate();
		$this->assertTrue( Versions::exists() );
		$this->assertFileExists( Store::dir() . '/index.php' );
		$this->assertFileExists( Store::dir() . '/.htaccess' );
		$this->assertSame( '1', get_option( 'perfdocs_db_version' ) );
		$this->assertSame( Lifecycle::default_state(), get_option( 'perfdocs_state' ) );
		$autoload = wp_load_alloptions();
		$this->assertArrayHasKey( 'perfdocs_db_version', $autoload );
		$this->assertArrayNotHasKey( 'perfdocs_state', $autoload );
	}

	public function test_activation_schedules_the_cleanup_and_deactivation_removes_it() {
		Lifecycle::activate();
		$this->assertNotFalse( wp_next_scheduled( 'perfdocs_job_cleanup' ) );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( 'perfdocs_job_cleanup' ) );
	}

	public function test_second_activation_changes_nothing() {
		Lifecycle::activate();
		$htaccess = md5_file( Store::dir() . '/.htaccess' );
		Lifecycle::activate();
		$this->assertSame( '1', get_option( 'perfdocs_db_version' ) );
		$this->assertSame( Lifecycle::default_state(), get_option( 'perfdocs_state' ) );
		$this->assertSame( $htaccess, md5_file( Store::dir() . '/.htaccess' ) );
	}

	public function test_failed_table_is_recorded_not_thrown() {
		add_filter(
			'query',
			static function ( $sql ) {
				return 0 === stripos( ltrim( $sql ), 'CREATE TABLE' ) ? 'CREATE TABLE' : $sql;
			}
		);
		Lifecycle::activate();
		$this->assertFalse( Versions::exists() );
		$state = get_option( 'perfdocs_state' );
		$this->assertNotSame( '', $state['table_error'] );
	}

	public function test_migration_runs_once() {
		Lifecycle::activate();
		$ran = 0;
		add_filter(
			'perfdocs_migrations',
			static function ( $m ) use ( &$ran ) {
				$m[2] = static function () use ( &$ran ) {
					++$ran;
				};
				return $m;
			}
		);
		Lifecycle::migrate( 2 );
		Lifecycle::migrate( 2 );
		$this->assertSame( 1, $ran );
		$this->assertSame( '2', get_option( 'perfdocs_db_version' ) );
	}

	public function test_upgrade_from_v01_runs_no_migration_and_keeps_every_document() {
		Lifecycle::activate();
		// v0.1 documents: the access meta only, none of the v0.2 meta.
		$public  = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'publish',
				'meta_input'  => array( DocumentType::META_ACCESS => 'public' ),
			)
		);
		$members = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'publish',
				'meta_input'  => array( DocumentType::META_ACCESS => 'members' ),
			)
		);
		$ran     = 0;
		add_filter(
			'perfdocs_migrations',
			static function ( $m ) use ( &$ran ) {
				++$ran;
				return $m;
			}
		);

		Lifecycle::run_migrations(); // The admin_init entry, as an upgraded site runs it.

		$this->assertSame( 0, $ran, 'no migration ran' );
		$this->assertSame( '1', get_option( 'perfdocs_db_version' ), 'the schema number is unchanged' );
		$this->assertSame( 'members', DocumentType::access( $members ), 'a members document is still members' );
		$this->assertSame( 'public', DocumentType::access( $public ) );
		foreach ( array( $public, $members ) as $id ) {
			$this->assertFalse( Expiry::is_expired( $id ) );
			$this->assertSame( array(), Access::roles( $id ) );
			$this->assertSame( '', get_post_meta( $id, DocumentType::META_EXTRA, true ) );
		}

		$member = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$this->assertTrue( Access::allows( $public, null ) );
		$this->assertFalse( Access::allows( $members, null ) );
		$this->assertTrue( Access::allows( $public, $member ) );
		$this->assertTrue( Access::allows( $members, $member ) );

		$listed = static fn( $user ) => get_posts(
			array(
				'post_type'      => DocumentType::POST_TYPE,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					Expiry::meta_clause(),
					Access::meta_clause( $user ),
				),
			)
		);
		$this->assertEqualsCanonicalizing( array( $public ), $listed( null ), 'a visitor is listed the public one' );
		$this->assertEqualsCanonicalizing( array( $public, $members ), $listed( $member ), 'a member is listed both' );
	}

	public function test_privacy_text_is_added() {
		set_current_screen( 'dashboard' );
		if ( ! class_exists( 'WP_Privacy_Policy_Content' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		}
		remove_all_actions( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook; keeps core's update checks out of the test.
		Lifecycle::init(); // Registers the real hook, so the test covers the wiring as well as the text.
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		$ours = array_filter(
			(array) \WP_Privacy_Policy_Content::get_suggested_policy_text(),
			function ( $entry ) {
				return 'Performant Document Library' === ( $entry['plugin_name'] ?? '' );
			}
		);
		$this->assertCount( 1, $ours, 'Core should hold exactly one suggestion from this plugin.' );
		$this->assertStringContainsString( Lifecycle::PRIVACY_TEXT, (string) reset( $ours )['policy_text'] );
	}

	/**
	 * A site created while the plugin is network-active.
	 *
	 * @group ms-required
	 */
	public function test_new_site_gets_its_own_table_and_store_and_loses_them() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFDOCS_FILE ) => time() ) );
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$this->assertTrue( Versions::exists() );
		$this->assertFileExists( Store::dir() . '/.htaccess' );
		$this->assertNotFalse( wp_next_scheduled( 'perfdocs_job_cleanup' ) );
		$table = Versions::table();
		$dir   = Store::dir();
		restore_current_blog();

		wpmu_delete_blog( $id, true );
		global $wpdb;
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ); // phpcs:ignore WordPress.DB
		$this->assertDirectoryDoesNotExist( $dir );
	}

	/**
	 * A site that existed before network activation.
	 *
	 * @group ms-required
	 */
	public function test_existing_site_is_set_up_lazily() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		delete_option( 'perfdocs_db_version' );
		delete_option( 'perfdocs_state' );
		$this->assertFalse( get_option( 'perfdocs_db_version' ) );
		Lifecycle::maybe_set_up_site();
		$this->assertTrue( Versions::exists() );
		$this->assertSame( '1', get_option( 'perfdocs_db_version' ) );
		restore_current_blog();
	}
}
