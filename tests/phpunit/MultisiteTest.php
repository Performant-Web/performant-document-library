<?php
/**
 * Multisite isolation (SPEC §11): each site keeps its own documents, table and store.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Counter;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\Front\Download;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Runs only on the multisite pass; the single-site pass reports every test as skipped.
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * Temp files.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	/**
	 * Sites made by a test.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		if ( is_multisite() ) {
			update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFDOCS_FILE ) => time() ) );
		}
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		foreach ( $this->sites as $id ) {
			if ( get_site( $id ) ) {
				$this->in_site( $id, fn() => $this->remove_stored_files() );
			}
		}
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	/**
	 * A new site, set up the way WordPress sets up a new site (wp_initialize_site).
	 */
	private function site(): int {
		$id = (int) self::factory()->blog->create();

		$this->sites[] = $id;
		return $id;
	}

	/**
	 * Run $work with $id as the current site, then switch back.
	 *
	 * @param int      $id   Site ID.
	 * @param callable $work What to run.
	 * @return mixed
	 */
	private function in_site( int $id, callable $work ) {
		switch_to_blog( $id );
		try {
			return $work();
		} finally {
			restore_current_blog();
		}
	}

	private function remove_stored_files(): void {
		foreach ( (array) glob( Store::dir() . '/*.bin' ) as $f ) {
			unlink( $f );
		}
	}

	/**
	 * Files in a folder, dot files included, sorted.
	 *
	 * @param string $dir Folder.
	 * @return string[]
	 */
	private function files_in( string $dir ): array {
		$names = array_values( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) );
		sort( $names );
		return $names;
	}

	/**
	 * Create a document on the current site.
	 *
	 * @param string $status Post status.
	 * @param string $access public or members.
	 */
	private function doc( string $status = 'publish', string $access = 'public' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
			)
		);
		update_post_meta( $id, DocumentType::META_ACCESS, $access );
		return $id;
	}

	/**
	 * A document with one version, made on another site.
	 *
	 * @param int    $site   Site ID.
	 * @param string $status Post status.
	 * @param string $access public or members.
	 */
	private function doc_on( int $site, string $status = 'publish', string $access = 'public' ): int {
		return $this->in_site(
			$site,
			function () use ( $status, $access ) {
				$doc = $this->doc( $status, $access );
				$this->add( $doc );
				return $doc;
			}
		);
	}

	/**
	 * Add a version from the fixture, on the current site.
	 *
	 * @param int    $doc   Document.
	 * @param string $extra Bytes appended to the fixture, so each version differs.
	 */
	private function add( int $doc, string $extra = '' ): int {
		$dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$path = $dir . '/a.pdf';
		file_put_contents( $path, file_get_contents( __DIR__ . '/fixtures/AB-1234-datasheet.pdf' ) . $extra );

		$this->temp[] = $path;
		$file         = Upload::check_local( $path );
		$this->assertIsArray( $file );
		$id = Documents::add_version( $doc, $file, array(), 'copy' );
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Rows in the current site's version table.
	 */
	private function version_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Versions::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB
	}

	/**
	 * The version rows and the stored files of a site, to compare before and after.
	 *
	 * @param int $site Site ID.
	 */
	private function snapshot( int $site ): array {
		return $this->in_site( $site, fn() => array( $this->version_rows(), $this->files_in( Store::dir() ) ) );
	}

	public function test_each_site_keeps_its_files_in_its_own_store() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$two   = $this->site();
		$three = $this->site();
		$this->in_site(
			$two,
			function () {
				$doc = $this->doc();
				$this->add( $doc );
				$this->add( $doc, ' two' );
			}
		);
		// Paths are resolved inside the site: Store::path() reads the current site's folder.
		$stored = $this->in_site(
			$two,
			function () {
				$names = $GLOBALS['wpdb']->get_col( 'SELECT stored_name FROM ' . Versions::table() ); // phpcs:ignore WordPress.DB
				return array(
					'dir'   => Store::dir(),
					'paths' => array_map( array( Store::class, 'path' ), array_filter( $names ) ),
				);
			}
		);
		$this->assertNotEmpty( $stored['paths'] );
		$this->assertStringContainsString( '/sites/' . $two . '/', $stored['dir'] );
		foreach ( $stored['paths'] as $path ) {
			$this->assertNotNull( $path );
			$this->assertStringStartsWith( trailingslashit( $stored['dir'] ), $path );
		}
		$this->assertSame( array( '.htaccess', 'index.php' ), $this->in_site( $three, fn() => $this->files_in( Store::dir() ) ) );
	}

	public function test_each_site_has_its_own_table() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$two   = $this->site();
		$three = $this->site();
		$this->in_site(
			$two,
			function () {
				$this->add( $this->doc() );
				$this->add( $this->doc() );
			}
		);
		$this->assertSame( 2, $this->in_site( $two, fn() => $this->version_rows() ) );
		$this->assertSame( 0, $this->in_site( $three, fn() => $this->version_rows() ) );
	}

	public function test_links_do_not_cross_sites() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$two   = $this->site();
		$three = $this->site();
		$id    = $this->doc_on( $two );
		$this->in_site(
			$three,
			function () use ( $id ) {
				$this->assertNotSame( DocumentType::POST_TYPE, get_post_type( $id ), 'Precondition: site 3 has no document with this ID.' );
				$answer = Download::decide( array( 'perfdocs_doc' => (string) $id ), 'GET', null, array() );
				$this->assertSame( 404, $answer->status );
			}
		);
	}

	public function test_members_rule_applies_to_a_non_member_who_is_logged_in() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$two     = $this->site();
		$three   = $this->site();
		$doc     = $this->doc_on( $two, 'publish', 'members' );
		$user_id = self::factory()->user->create();
		add_user_to_blog( $three, $user_id, 'subscriber' );
		$user = get_user_by( 'id', $user_id );

		$this->in_site(
			$two,
			function () use ( $doc, $user ) {
				$this->assertFalse( is_user_member_of_blog( $user->ID, get_current_blog_id() ) );
				$this->assertSame( 200, Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', $user, array() )->status );
				$this->assertSame( 302, Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', null, array() )->status );
			}
		);
	}

	public function test_super_admin_who_is_not_a_member_manages_the_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$two      = $this->site();
		$doc      = $this->doc_on( $two, 'draft' );
		$admin_id = self::factory()->user->create();
		grant_super_admin( $admin_id );
		$user = get_user_by( 'id', $admin_id );

		$this->in_site(
			$two,
			function () use ( $doc, $user ) {
				$this->assertFalse( is_user_member_of_blog( $user->ID, get_current_blog_id() ) );
				$this->assertTrue( user_can( $user, DocumentType::capability() ) );
				$answer = Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', $user, array() );
				$this->assertSame( 200, $answer->status );
				$this->assertTrue( $answer->is_manager );
				$this->assertFalse( Counter::should_count( 'GET', $answer->is_manager, 'Mozilla/5.0', $doc, $answer->version_id ) );
			}
		);
	}

	public function test_deleting_a_site_leaves_the_others_alone() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		$two    = $this->site();
		$three  = $this->site();
		$doc    = $this->doc_on( $two );
		$before = $this->snapshot( $two );
		$this->assertGreaterThan( 0, $before[0] );

		wp_delete_site( $three );
		$this->assertNull( get_site( $three ) );

		$this->assertSame( $before, $this->snapshot( $two ) );
		$this->in_site(
			$two,
			function () use ( $doc ) {
				$this->assertSame( 200, Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', null, array() )->status );
			}
		);
	}
}
