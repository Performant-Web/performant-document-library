<?php
/**
 * Covers Store: the documents folder (SPEC §9 Files).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Store;
use WP_UnitTestCase;

/**
 * Guard files, random names, and refusing every name we did not make.
 */
class StoreTest extends WP_UnitTestCase {

	const HTACCESS = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";

	/**
	 * The uploads base the store is pointed at in one test, or null.
	 *
	 * @var string|null
	 */
	private $uploads_base = null;

	public function set_up() {
		parent::set_up();
		$this->wipe();
	}

	public function tear_down() {
		remove_filter( 'upload_dir', array( $this, 'use_uploads_base' ) );
		if ( null !== $this->uploads_base ) {
			unlink( $this->uploads_base );
			$this->uploads_base = null;
		}
		$this->wipe();
		parent::tear_down();
	}

	private function wipe() {
		$dir = Store::dir();
		if ( is_dir( $dir ) ) {
			chmod( $dir, 0755 );
			foreach ( glob( $dir . '/{,.}*', GLOB_BRACE ) as $f ) {
				if ( is_file( $f ) ) {
					unlink( $f );
				}
			}
			rmdir( $dir );
		}
	}

	private function source( $content = 'hello' ) {
		$path = wp_tempnam( 'src' );
		file_put_contents( $path, $content );
		return $path;
	}

	public function test_ensure_creates_folder_and_guard_files() {
		$this->assertTrue( Store::ensure() );
		$this->assertSame( self::HTACCESS, file_get_contents( Store::dir() . '/.htaccess' ) );
		$this->assertSame( "<?php // Silence is golden.\n", file_get_contents( Store::dir() . '/index.php' ) );
	}

	public function test_ensure_restores_a_missing_guard_file_and_leaves_the_other() {
		Store::ensure();
		unlink( Store::dir() . '/index.php' );
		file_put_contents( Store::dir() . '/.htaccess', 'custom' );
		Store::ensure();
		$this->assertFileExists( Store::dir() . '/index.php' );
		$this->assertSame( 'custom', file_get_contents( Store::dir() . '/.htaccess' ) );

		unlink( Store::dir() . '/.htaccess' );
		Store::ensure();
		$this->assertSame( self::HTACCESS, file_get_contents( Store::dir() . '/.htaccess' ) );
	}

	/**
	 * Point the store under a regular file, so the folder can't be created for any user, root included.
	 */
	private function store_under_a_file() {
		$this->uploads_base = wp_tempnam( 'blocker' );
		add_filter( 'upload_dir', array( $this, 'use_uploads_base' ) );
	}

	public function use_uploads_base( $dirs ) {
		$dirs['basedir'] = $this->uploads_base;
		return $dirs;
	}

	public function test_unwritable_folder_fails_ensure_and_put() {
		$this->store_under_a_file();
		$this->assertFalse( Store::ensure() );
		$result = Store::put( $this->source(), 'copy' );
		$this->assertWPError( $result );
		$this->assertSame( 'store_not_writable', $result->get_error_code() );
		$this->assertSame( 'store_not_writable', $result->get_error_message() );
	}

	public function test_put_copies_under_a_random_name_with_the_same_content() {
		$src  = $this->source( 'abc' );
		$name = Store::put( $src, 'copy' );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}\.bin$/', $name );
		$this->assertSame( hash_file( 'sha256', $src ), hash_file( 'sha256', Store::path( $name ) ) );
		$this->assertTrue( Store::readable( $name ) );
	}

	public function test_two_puts_give_different_names() {
		$src = $this->source();
		$this->assertNotSame( Store::put( $src, 'copy' ), Store::put( $src, 'copy' ) );
	}

	public function test_a_failed_move_is_move_failed_without_names_or_paths() {
		$result = Store::put( '/nonexistent/file', 'upload' );
		$this->assertWPError( $result );
		$this->assertSame( 'move_failed', $result->get_error_code() );
		$this->assertSame( 'move_failed', $result->get_error_message() );
		$this->assertStringNotContainsString( Store::dir(), $result->get_error_message() );
	}

	public function test_delete_refuses_names_it_did_not_make() {
		Store::ensure();
		file_put_contents( Store::dir() . '/notes.txt', 'x' );
		$upper = 'ABCDEF0123456789ABCDEF0123456789.bin';
		file_put_contents( Store::dir() . '/' . $upper, 'x' );
		foreach ( array( '', '.htaccess', 'index.php', '../x.bin', $upper, 'notes.txt' ) as $name ) {
			$this->assertFalse( Store::delete( $name ), $name );
			$this->assertNull( Store::path( $name ), $name );
		}
		$this->assertFileExists( Store::dir() . '/.htaccess' );
		$this->assertFileExists( Store::dir() . '/index.php' );
		$this->assertFileExists( Store::dir() . '/notes.txt' );
		$this->assertFileExists( Store::dir() . '/' . $upper );
	}

	public function test_names_with_a_trailing_newline_are_not_valid() {
		$hex = str_repeat( 'a1', 16 );
		$this->assertFalse( Store::is_valid_name( $hex . ".bin\n" ) );
		$this->assertFalse( Store::is_valid_name( 'probe-' . $hex . ".txt\n" ) );
	}

	public function test_delete_keeps_a_file_named_with_a_trailing_newline() {
		Store::ensure();
		$hex   = str_repeat( 'a1', 16 );
		$names = array( $hex . ".bin\n", 'probe-' . $hex . ".txt\n" );
		foreach ( $names as $name ) {
			file_put_contents( Store::dir() . '/' . $name, 'x' );
			$this->assertFalse( Store::delete( $name ), $name );
			$this->assertFileExists( Store::dir() . '/' . $name );
		}
	}

	public function test_delete_removes_a_valid_bin_and_a_probe() {
		$name = Store::put( $this->source(), 'copy' );
		$this->assertTrue( Store::delete( $name ) );
		$this->assertFileDoesNotExist( Store::dir() . '/' . $name );

		$probe = 'probe-' . str_repeat( 'a1', 16 ) . '.txt';
		file_put_contents( Store::dir() . '/' . $probe, 'x' );
		$this->assertTrue( Store::delete( $probe ) );
		$this->assertFileDoesNotExist( Store::dir() . '/' . $probe );
	}

	public function test_write_probe_writes_a_random_named_file_with_a_token() {
		$probe = Store::write_probe();
		$this->assertIsArray( $probe );
		$this->assertMatchesRegularExpression( '/^probe-[0-9a-f]{32}\.txt$/', $probe['name'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $probe['token'] );
		$this->assertSame( $probe['token'], file_get_contents( Store::dir() . '/' . $probe['name'] ) );
		$this->assertTrue( Store::delete( $probe['name'] ) );
		$this->assertFileDoesNotExist( Store::dir() . '/' . $probe['name'] );
	}
}
