<?php
/**
 * Covers the zip request and its writer (SPEC F11).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Front\Answer;
use Performant\DocumentLibrary\Front\ZipDownload;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Every line of F11's table, and the bytes of the zip.
 */
class ZipDownloadTest extends WP_UnitTestCase {

	/**
	 * Temp files.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		Events::clear();
		delete_option( Status::OPTION );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		remove_all_filters( 'perfdocs_zip_max_bytes' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		foreach ( (array) glob( Store::dir() . '/*.bin' ) as $f ) {
			unlink( $f );
		}
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	private function doc( string $name = 'a.pdf', string $status = 'publish', string $access = 'public', string $body = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
			)
		);
		update_post_meta( $id, DocumentType::META_ACCESS, $access );
		$dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$path   = $dir . '/' . $name;
		$source = (string) file_get_contents( __DIR__ . '/fixtures/AB-1234-datasheet.pdf' );
		file_put_contents( $path, $source . ( '' === $body ? wp_generate_password( 50, false ) : $body ) );
		$this->temp[] = $path;
		$file         = Upload::check_local( $path );
		$this->assertIsArray( $file );
		$this->assertIsInt( Documents::add_version( $id, $file, array(), 'copy' ) );
		return $id;
	}

	private function ask( array $ids, string $method = 'GET', string $role = 'none', array $extra = array() ): Answer {
		$user = 'none' === $role ? null : get_user_by( 'id', self::factory()->user->create( array( 'role' => $role ) ) );
		return ZipDownload::decide( array_merge( array( 'perfdocs_zip' => $ids ), $extra ), $method, $user );
	}

	private function strs( array $ids ): array {
		return array_map( 'strval', $ids );
	}

	private function body( Answer $a ): string {
		ob_start();
		ZipDownload::write( $a->entries, false );
		return (string) ob_get_clean();
	}

	/**
	 * Read a zip by hand: name, flags, crc and bytes of each entry.
	 *
	 * @param string $zip The bytes.
	 * @return array<int,array<string,mixed>>
	 */
	private function parse( string $zip ): array {
		$end = unpack( 'Vsig/vdisk/vdisk2/vn/vn2/Vsize/Voffset/vcomment', substr( $zip, -22 ) );
		$this->assertSame( 0x06054b50, $end['sig'] );
		$out = array();
		$pos = $end['offset'];
		for ( $i = 0; $i < $end['n']; $i++ ) {
			$c     = unpack( 'Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/vxlen/vclen/vdisk/vint/Vext/Vlocal', substr( $zip, $pos, 46 ) );
			$name  = substr( $zip, $pos + 46, $c['nlen'] );
			$start = $c['local'] + 30 + $c['nlen'];
			$out[] = array(
				'name'  => $name,
				'flags' => $c['flags'],
				'crc'   => $c['crc'],
				'bytes' => substr( $zip, $start, $c['size'] ),
			);
			$pos  += 46 + $c['nlen'];
		}
		$this->assertSame( $end['offset'] + $end['size'] + 22, strlen( $zip ) );
		return $out;
	}

	private function downloads( int $doc ): int {
		return (int) ( (array) Versions::current( $doc ) )['downloads'];
	}

	public function test_three_public_documents_make_an_exact_zip() {
		$docs = array( $this->doc( 'one.pdf' ), $this->doc( 'two.pdf' ), $this->doc( 'three.pdf' ) );
		$a    = $this->ask( $this->strs( $docs ) );
		$this->assertSame( 200, $a->status );
		$this->assertSame( 'application/zip', $a->headers['Content-Type'] );
		$this->assertSame( 'attachment; filename="documents.zip"', $a->headers['Content-Disposition'] );
		$this->assertSame( 'nosniff', $a->headers['X-Content-Type-Options'] );
		$this->assertSame( 'noindex', $a->headers['X-Robots-Tag'] );
		$this->assertSame( 'none', $a->headers['Accept-Ranges'] );
		$this->assertArrayNotHasKey( 'ETag', $a->headers );
		$zip = $this->body( $a );
		$this->assertSame( (string) strlen( $zip ), $a->headers['Content-Length'] );
		$files = $this->parse( $zip );
		$this->assertSame( array( 'one.pdf', 'two.pdf', 'three.pdf' ), array_column( $files, 'name' ) );
		foreach ( $files as $i => $f ) {
			$row = (array) Versions::current( $docs[ $i ] );
			$raw = (string) file_get_contents( (string) Store::path( (string) $row['stored_name'] ) );
			$this->assertSame( $raw, $f['bytes'] );
			$this->assertSame( hexdec( hash( 'crc32b', $raw ) ), $f['crc'] );
		}
		if ( class_exists( 'ZipArchive' ) ) {
			$tmp = wp_tempnam( 'zip' );
			file_put_contents( $tmp, $zip );
			$this->temp[] = $tmp;
			$za           = new \ZipArchive();
			$this->assertTrue( $za->open( $tmp ) );
			$this->assertSame( 3, $za->count() );
		}
	}

	public function test_counting_per_version_and_who_does_not_count() {
		$docs = array( $this->doc( 'one.pdf' ), $this->doc( 'two.pdf' ) );
		$a    = $this->ask( $this->strs( $docs ) );
		ZipDownload::count( $a, 'GET', 'Mozilla/5.0' );
		$this->assertSame( 1, $this->downloads( $docs[0] ) );
		$this->assertSame( 1, $this->downloads( $docs[1] ) );

		$head = $this->ask( $this->strs( $docs ), 'HEAD' );
		$this->assertSame( 200, $head->status );
		ZipDownload::count( $head, 'HEAD', 'Mozilla/5.0' );
		$this->assertSame( 1, $this->downloads( $docs[0] ) );

		$bot = $this->ask( $this->strs( $docs ) );
		ZipDownload::count( $bot, 'GET', 'Googlebot/2.1' );
		$this->assertSame( 1, $this->downloads( $docs[0] ) );

		$admin = $this->ask( $this->strs( $docs ), 'GET', 'administrator' );
		$this->assertSame( 200, $admin->status );
		ZipDownload::count( $admin, 'GET', 'Mozilla/5.0' );
		$this->assertSame( 1, $this->downloads( $docs[0] ) );
		$this->assertSame( 1, $this->downloads( $docs[1] ) );
	}

	public function test_same_name_utf8_name_and_duplicate_id() {
		$utf8  = 'Übersicht – Größen "v2".pdf';
		$one   = $this->doc( 'same.pdf' );
		$two   = $this->doc( 'Same.pdf' );
		$three = $this->doc( 'same.pdf' );
		$four  = $this->doc( $utf8 );
		$a     = $this->ask( $this->strs( array( $one, $two, $three, $one, $four ) ) );
		$this->assertSame( 200, $a->status );
		$files = $this->parse( $this->body( $a ) );
		$this->assertCount( 4, $files );
		$this->assertSame( array( 'same.pdf', 'Same (2).pdf', 'same (3).pdf' ), array_slice( array_column( $files, 'name' ), 0, 3 ) );
		$row = (array) Versions::current( $four );
		$this->assertSame( (string) $row['file_name'], $files[3]['name'] );
		$this->assertStringContainsString( 'Übersicht', $files[3]['name'] );
		foreach ( $files as $f ) {
			$this->assertSame( 0x0800, $f['flags'] & 0x0800 );
		}
	}

	public function test_one_refused_document_refuses_the_whole_zip() {
		$ok = $this->doc( 'ok.pdf' );
		foreach ( array( array( 'draft', 'public' ), array( 'trash', 'public' ), array( 'publish', 'roles' ) ) as $case ) {
			$bad = $this->doc( 'bad.pdf', $case[0], $case[1] );
			$a   = $this->ask( $this->strs( array( $ok, $bad ) ), 'GET', 'subscriber' );
			$this->assertSame( 404, $a->status, implode( '/', $case ) );
		}
		$expired = $this->doc( 'old.pdf' );
		update_post_meta( $expired, DocumentType::META_EXPIRES, gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) );
		$this->assertSame( 404, $this->ask( $this->strs( array( $ok, $expired ) ) )->status );
		$this->assertSame( 200, $this->ask( $this->strs( array( $ok, $expired ) ), 'GET', 'administrator' )->status );
		$this->assertSame( 0, $this->downloads( $ok ) );
	}

	public function test_logged_out_members_goes_to_login_but_a_draft_wins() {
		$ok      = $this->doc( 'ok.pdf' );
		$members = $this->doc( 'm.pdf', 'publish', 'members' );
		$draft   = $this->doc( 'd.pdf', 'draft' );
		$a       = $this->ask( $this->strs( array( $ok, $members ) ) );
		$this->assertSame( 302, $a->status );
		$this->assertStringContainsString( 'wp-login.php', $a->location );
		$this->assertSame( 404, $this->ask( $this->strs( array( $draft, $members ) ) )->status );
		$this->assertSame( 200, $this->ask( $this->strs( array( $ok, $members ) ), 'GET', 'subscriber' )->status );
	}

	public function test_bad_requests_are_404_or_405() {
		$docs = array();
		for ( $i = 0; $i < 11; $i++ ) {
			$docs[] = $this->doc( 'f' . $i . '.pdf' );
		}
		$this->assertSame( 404, $this->ask( $this->strs( $docs ) )->status );
		$this->assertSame( 200, $this->ask( $this->strs( array_slice( $docs, 0, 10 ) ) )->status );
		$this->assertSame( 404, $this->ask( array() )->status );
		$this->assertSame( 404, $this->ask( array( '0' ) )->status );
		$this->assertSame( 404, $this->ask( array( (string) $docs[0], 'x' ) )->status );
		$page = self::factory()->post->create();
		$this->assertSame( 404, $this->ask( array( (string) $page ) )->status );
		$this->assertSame( 404, $this->ask( $this->strs( array( $docs[0] ) ), 'GET', 'none', array( 'v' => '1' ) )->status );
		$a = $this->ask( $this->strs( array( $docs[0] ) ), 'POST' );
		$this->assertSame( 405, $a->status );
		$this->assertSame( 'GET, HEAD', $a->headers['Allow'] );
		$this->assertSame( 'private, no-cache', $a->headers['Cache-Control'] );
		$comma = ZipDownload::decide( array( 'perfdocs_zip' => $docs[0] . ',' . $docs[1] ), 'GET', null );
		$this->assertSame( 200, $comma->status );
	}

	public function test_the_limit_is_clamped_and_enforced() {
		$docs = array( $this->doc( 'a.pdf', 'publish', 'public', str_repeat( 'x', 700000 ) ), $this->doc( 'b.pdf', 'publish', 'public', str_repeat( 'y', 700000 ) ) );
		$this->assertSame( 500 * MB_IN_BYTES, ZipDownload::limit() );
		add_filter( 'perfdocs_zip_max_bytes', '__return_zero' );
		$this->assertSame( MB_IN_BYTES, ZipDownload::limit() );
		$this->assertSame( 404, $this->ask( $this->strs( $docs ) )->status );
		remove_all_filters( 'perfdocs_zip_max_bytes' );
		add_filter(
			'perfdocs_zip_max_bytes',
			static function () {
				return 5000 * MB_IN_BYTES;
			}
		);
		$this->assertSame( 1000 * MB_IN_BYTES, ZipDownload::limit() );
	}

	public function test_a_file_removed_by_hand_is_404_and_recorded_once() {
		$docs = array( $this->doc( 'a.pdf' ), $this->doc( 'b.pdf' ) );
		$row  = (array) Versions::current( $docs[1] );
		unlink( (string) Store::path( (string) $row['stored_name'] ) );
		$this->assertSame( 404, $this->ask( $this->strs( $docs ) )->status );
		$this->assertSame( 404, $this->ask( $this->strs( $docs ) )->status );
		$this->assertSame( array( (int) $row['id'] ), array_map( 'intval', Status::missing() ) );
		$this->assertSame( 0, $this->downloads( $docs[0] ) );
	}

	public function test_no_stored_name_and_the_query_budget() {
		$docs = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$docs[] = $this->doc( 'f' . $i . '.pdf' );
		}
		foreach ( $docs as $d ) {
			clean_post_cache( $d );
		}
		$before = $GLOBALS['wpdb']->num_queries;
		$a      = $this->ask( $this->strs( $docs ), 'GET', 'none' );
		ZipDownload::count( $a, 'GET', 'Mozilla/5.0' );
		$this->assertLessThanOrEqual( 14, $GLOBALS['wpdb']->num_queries - $before );
		$this->assertSame( 200, $a->status );
		$zip = $this->body( $a );
		foreach ( $docs as $d ) {
			$stored = (string) ( (array) Versions::current( $d ) )['stored_name'];
			$hex    = substr( $stored, 0, 32 );
			$this->assertStringNotContainsString( $hex, implode( "\n", $a->headers ) );
			$this->assertStringNotContainsString( $hex, implode( "\n", array_column( $this->parse( $zip ), 'name' ) ) );
		}
	}

	public function test_a_request_without_the_parameter_adds_no_queries() {
		unset( $_GET['perfdocs_zip'] );
		$before = $GLOBALS['wpdb']->num_queries;
		ZipDownload::handle();
		$this->assertSame( 0, $GLOBALS['wpdb']->num_queries - $before );
	}
}
