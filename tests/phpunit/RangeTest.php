<?php
/**
 * Covers resumable downloads: one byte range (SPEC F12).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Front\Answer;
use Performant\DocumentLibrary\Front\Download;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * A 1,000-byte file through decide() and stream().
 */
class RangeTest extends WP_UnitTestCase {

	/**
	 * Temp files.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	/**
	 * The file's bytes.
	 *
	 * @var string
	 */
	private string $bytes = '';

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		Events::clear();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		foreach ( (array) glob( Store::dir() . '/*.bin' ) as $f ) {
			unlink( $f );
		}
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	private function doc( string $status = 'publish', string $access = 'public' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
			)
		);
		update_post_meta( $id, DocumentType::META_ACCESS, $access );
		$dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$path        = $dir . '/a.pdf';
		$fixture     = (string) file_get_contents( __DIR__ . '/fixtures/AB-1234-datasheet.pdf' );
		$this->bytes = $fixture . str_repeat( 'abcdefghij', (int) ceil( ( 1000 - strlen( $fixture ) ) / 10 ) );
		$this->bytes = substr( $this->bytes, 0, 1000 );
		file_put_contents( $path, $this->bytes );
		$this->temp[] = $path;
		$file         = Upload::check_local( $path );
		$this->assertIsArray( $file );
		$this->assertIsInt( Documents::add_version( $id, $file, array(), 'copy' ) );
		return $id;
	}

	private function ask( int $doc, array $headers, string $role = 'none' ): Answer {
		$user = 'none' === $role ? null : get_user_by( 'id', self::factory()->user->create( array( 'role' => $role ) ) );
		return Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', $user, $headers );
	}

	/**
	 * A Range header plus one more.
	 *
	 * @param string $range Range.
	 * @param string $name  Other header.
	 * @param string $value Its value.
	 * @return array<string,string>
	 */
	private function with( string $range, string $name, string $value ): array {
		return array(
			'Range' => $range,
			$name   => $value,
		);
	}

	private function body( Answer $a ): string {
		ob_start();
		Download::stream( $a->path, false, $a->offset, $a->length );
		return (string) ob_get_clean();
	}

	public function test_a_range_is_206_with_exact_bytes() {
		$doc = $this->doc();
		$a   = $this->ask( $doc, array( 'Range' => 'bytes=0-99' ) );
		$this->assertSame( 206, $a->status );
		$this->assertSame( 'bytes 0-99/1000', $a->headers['Content-Range'] );
		$this->assertSame( '100', $a->headers['Content-Length'] );
		$this->assertSame( 'bytes', $a->headers['Accept-Ranges'] );
		$this->assertSame( substr( $this->bytes, 0, 100 ), $this->body( $a ) );
		$this->assertTrue( \Performant\DocumentLibrary\Counter::range_counts( array( $a->offset, $a->offset + $a->length - 1 ), 1000 ) );

		$a = $this->ask( $doc, array( 'Range' => 'bytes=500-' ) );
		$this->assertSame( 206, $a->status );
		$this->assertSame( substr( $this->bytes, 500 ), $this->body( $a ) );
		$this->assertFalse( \Performant\DocumentLibrary\Counter::range_counts( array( $a->offset, $a->offset + $a->length - 1 ), 1000 ) );

		$this->assertSame( substr( $this->bytes, -200 ), $this->body( $this->ask( $doc, array( 'Range' => 'bytes=-200' ) ) ) );
		$this->assertSame( substr( $this->bytes, 900 ), $this->body( $this->ask( $doc, array( 'Range' => 'bytes=900-5000' ) ) ) );
		$this->assertSame( $this->bytes, $this->body( $this->ask( $doc, array( 'Range' => 'bytes=-5000' ) ) ) );
	}

	public function test_unsatisfiable_is_416() {
		$doc = $this->doc();
		foreach ( array( 'bytes=1000-', 'bytes=-0', 'bytes=99999999999999999999-' ) as $range ) {
			$a = $this->ask( $doc, array( 'Range' => $range ) );
			$this->assertSame( 416, $a->status, $range );
			$this->assertSame( 'bytes */1000', $a->headers['Content-Range'] );
			$this->assertSame( 'private, no-cache', $a->headers['Cache-Control'] );
			$this->assertSame( '', $a->path );
		}
	}

	public function test_bad_ranges_are_ignored() {
		$doc = $this->doc();
		foreach ( array( 'bytes=0-9,20-29', 'bytes=-5-3', 'bytes=abc', 'items=0-9', 'bytes=-', 'bytes=9-3' ) as $range ) {
			$a = $this->ask( $doc, array( 'Range' => $range ) );
			$this->assertSame( 200, $a->status, $range );
			$this->assertSame( 'bytes', $a->headers['Accept-Ranges'] );
			$this->assertSame( $this->bytes, $this->body( $a ) );
		}
	}

	public function test_if_range() {
		$doc  = $this->doc();
		$etag = $this->ask( $doc, array() )->headers['ETag'];
		$this->assertSame( 200, $this->ask( $doc, $this->with( 'bytes=0-9', 'If-Range', '"wrong"' ) )->status );
		$this->assertSame( 200, $this->ask( $doc, $this->with( 'bytes=0-9', 'If-Range', 'Wed, 21 Oct 2015 07:28:00 GMT' ) )->status );
		$this->assertSame( 206, $this->ask( $doc, $this->with( 'bytes=0-9', 'If-Range', $etag ) )->status );
	}

	public function test_refusals_and_304_come_before_the_range() {
		$doc  = $this->doc();
		$etag = $this->ask( $doc, array() )->headers['ETag'];
		$this->assertSame( 304, $this->ask( $doc, $this->with( 'bytes=0-9', 'If-None-Match', $etag ) )->status );
		$draft = $this->doc( 'draft' );
		$this->assertSame( 404, $this->ask( $draft, array( 'Range' => 'bytes=0-9' ) )->status );
		$members = $this->doc( 'publish', 'members' );
		$a       = $this->ask( $members, array( 'Range' => 'bytes=0-9' ) );
		$this->assertSame( 302, $a->status );
		$this->assertSame( '', $a->path );
	}

	public function test_no_stored_name_and_same_queries() {
		$doc = $this->doc();
		$this->ask( $doc, array() );
		clean_post_cache( $doc );
		$before = $GLOBALS['wpdb']->num_queries;
		$this->ask( $doc, array() );
		$whole = $GLOBALS['wpdb']->num_queries - $before;
		clean_post_cache( $doc );
		$before = $GLOBALS['wpdb']->num_queries;
		$a      = $this->ask( $doc, array( 'Range' => 'bytes=0-9' ) );
		$this->assertSame( $whole, $GLOBALS['wpdb']->num_queries - $before );
		$stored = (string) $a->version['stored_name'];
		foreach ( array( $a, $this->ask( $doc, array( 'Range' => 'bytes=5000-' ) ) ) as $answer ) {
			$this->assertStringNotContainsString( $stored, implode( "\n", $answer->headers ) );
		}
	}
}
