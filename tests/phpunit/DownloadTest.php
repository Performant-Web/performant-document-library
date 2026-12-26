<?php
/**
 * Covers Front\Download: every line of F2's table (SPEC F2).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Counter;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Front\Answer;
use Performant\DocumentLibrary\Front\Download;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Decisions are pure, so each is checked as logged-out, subscriber and administrator.
 */
class DownloadTest extends WP_UnitTestCase {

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
		$this->reset();
		Versions::create_table();
		Events::clear();
		delete_option( Status::OPTION );
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		$this->reset();
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	private function reset() {
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		foreach ( (array) glob( Store::dir() . '/*.bin' ) as $f ) {
			unlink( $f );
		}
	}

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

	private function add( int $doc, string $extra = '', string $name = 'a.pdf', string $fixture = 'AB-1234-datasheet.pdf' ) {
		$dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$path = $dir . '/' . $name;
		file_put_contents( $path, file_get_contents( __DIR__ . '/fixtures/' . $fixture ) . $extra );
		$this->temp[] = $path;
		$file         = Upload::check_local( $path );
		$this->assertIsArray( $file );
		$id = Documents::add_version( $doc, $file, array(), 'copy' );
		$this->assertIsInt( $id );
		return $id;
	}

	private function user( string $role ): ?\WP_User {
		return 'none' === $role ? null : get_user_by( 'id', self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function ask( int $doc, string $role = 'none', array $more = array(), string $method = 'GET', array $headers = array() ): Answer {
		return Download::decide( array_merge( array( 'perfdocs_doc' => (string) $doc ), $more ), $method, $this->user( $role ), $headers );
	}

	private function assert_no_store( Answer $a ) {
		$this->assertSame( 'private, no-cache', $a->headers['Cache-Control'] );
	}

	public function test_post_is_405() {
		$doc = $this->doc();
		$this->add( $doc );
		foreach ( array( 'none', 'subscriber', 'administrator' ) as $role ) {
			$a = $this->ask( $doc, $role, array(), 'POST' );
			$this->assertSame( 405, $a->status );
			$this->assertSame( 'GET, HEAD', $a->headers['Allow'] );
			$this->assert_no_store( $a );
		}
	}

	public function test_bad_ids_are_404() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		foreach ( array( 'abc', '0', '-1', '01', (string) $page, '99999999' ) as $id ) {
			foreach ( array( 'none', 'subscriber', 'administrator' ) as $role ) {
				$a = Download::decide( array( 'perfdocs_doc' => $id ), 'GET', $this->user( $role ), array() );
				$this->assertSame( 404, $a->status, $id );
				$this->assert_no_store( $a );
			}
		}
		$this->assertSame( 404, Download::decide( array( 'perfdocs_doc' => array( '1' ) ), 'GET', null, array() )->status );
	}

	public function test_drafts_and_trash_only_for_managers() {
		foreach ( array( 'draft', 'trash' ) as $status ) {
			$doc = $this->doc( $status );
			$this->add( $doc );
			$this->assertSame( 404, $this->ask( $doc )->status );
			$this->assertSame( 404, $this->ask( $doc, 'subscriber' )->status );
			$this->assertSame( 200, $this->ask( $doc, 'administrator' )->status );
		}
	}

	public function test_expired_document_is_404_but_kept_and_the_last_day_is_included() {
		$doc = $this->doc();
		$this->add( $doc );
		$name = (string) ( (array) Versions::current( $doc ) )['stored_name'];
		update_post_meta( $doc, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '-1 day' ) ) );
		$this->assertSame( 404, $this->ask( $doc )->status );
		$this->assertSame( 404, $this->ask( $doc, 'subscriber' )->status );
		$admin = $this->ask( $doc, 'administrator' );
		$this->assertSame( 200, $admin->status );
		$this->assertTrue( $admin->is_manager );
		$this->assertFalse( Counter::should_count( 'GET', $admin->is_manager, 'Mozilla/5.0', $doc, $admin->version_id ) );
		$this->assertSame( 'publish', get_post_status( $doc ) );
		$this->assertTrue( Store::readable( $name ) );
		update_post_meta( $doc, DocumentType::META_EXPIRES, wp_date( 'Y-m-d' ) );
		$this->assertSame( 200, $this->ask( $doc )->status );
		update_post_meta( $doc, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '-1 day' ) ) );
		delete_post_meta( $doc, DocumentType::META_EXPIRES );
		$this->assertSame( 200, $this->ask( $doc )->status );
	}

	public function test_draft_without_a_version_is_404_for_a_manager() {
		$this->assertSame( 404, $this->ask( $this->doc( 'draft' ), 'administrator' )->status );
	}

	public function test_v_is_for_managers_only_and_must_be_kept() {
		$doc = $this->doc();
		$v1  = $this->add( $doc );
		$v2  = $this->add( $doc, ' two' );
		$this->assertSame( 404, $this->ask( $doc, 'none', array( 'v' => '1' ) )->status );
		$this->assertSame( 404, $this->ask( $doc, 'subscriber', array( 'v' => '1' ) )->status );
		$a = $this->ask( $doc, 'administrator', array( 'v' => '1' ) );
		$this->assertSame( 200, $a->status );
		$this->assertSame( (int) $v1, (int) $a->version['id'] );
		$this->assertSame( 'noindex', $a->headers['X-Robots-Tag'] );
		$this->assertSame( 404, $this->ask( $doc, 'administrator', array( 'v' => '9' ) )->status );
		$this->assertSame( 404, $this->ask( $doc, 'administrator', array( 'v' => 'x' ) )->status );
		Documents::remove_file( $doc, $v1 );
		$this->assertSame( 404, $this->ask( $doc, 'administrator', array( 'v' => '1' ) )->status );
		$this->assertSame( (int) $v2, (int) $this->ask( $doc, 'administrator', array( 'v' => '2' ) )->version['id'] );
	}

	public function test_members_documents_redirect_to_login() {
		foreach ( array( 'members', 'weird' ) as $access ) {
			$doc = $this->doc( 'publish', $access );
			$this->add( $doc );
			$a = $this->ask( $doc );
			$this->assertSame( 302, $a->status );
			$this->assertSame( wp_login_url( Download::link( $doc ) ), $a->location );
			$this->assertStringContainsString( 'redirect_to=', $a->location );
			$this->assert_no_store( $a );
			$s = $this->ask( $doc, 'subscriber' );
			$this->assertSame( 200, $s->status );
			$this->assertSame( 'noindex', $s->headers['X-Robots-Tag'] );
		}
		$doc = self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
		$this->add( $doc );
		delete_post_meta( $doc, DocumentType::META_ACCESS );
		$this->assertSame( 302, $this->ask( $doc )->status );
		$this->assertSame( 200, $this->ask( $doc, 'subscriber' )->status );
	}

	public function test_chosen_roles_line_6b() {
		$doc = $this->doc( 'publish', 'roles' );
		add_post_meta( $doc, DocumentType::META_ROLE, 'editor' );
		$this->add( $doc );
		$out = $this->ask( $doc );
		$this->assertSame( 302, $out->status );
		$this->assertSame( wp_login_url( Download::link( $doc ) ), $out->location );
		$sub = $this->ask( $doc, 'subscriber' );
		$this->assertSame( 404, $sub->status );
		$this->assert_no_store( $sub );
		$editor = $this->user( 'editor' );
		$ed     = Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', $editor, array() );
		$this->assertSame( 200, $ed->status );
		$this->assertSame( 'noindex', $ed->headers['X-Robots-Tag'] );
		$admin = $this->ask( $doc, 'administrator' );
		$this->assertSame( 200, $admin->status );
		$this->assertTrue( $admin->is_manager );
		$this->assertFalse( Counter::should_count( 'GET', $admin->is_manager, 'Mozilla/5.0', $doc, $admin->version_id ) );
		remove_role( 'editor' );
		$after = Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', get_user_by( 'id', $editor->ID ), array() );
		populate_roles();
		$this->assertSame( 404, $after->status );
	}

	public function test_public_has_no_noindex() {
		$doc = $this->doc();
		$this->add( $doc );
		$this->assertArrayNotHasKey( 'X-Robots-Tag', $this->ask( $doc )->headers );
	}

	public function test_current_version_is_served_and_follows_new_versions() {
		$doc = $this->doc();
		$v1  = $this->add( $doc );
		$this->assertSame( (int) $v1, (int) $this->ask( $doc )->version['id'] );
		$v2 = $this->add( $doc, ' new' );
		$a  = $this->ask( $doc );
		$this->assertSame( (int) $v2, (int) $a->version['id'] );
		$this->assertSame( $a->version['sha256'], trim( $a->headers['ETag'], '"' ) );
	}

	public function test_etag_gives_304() {
		$doc = $this->doc();
		$this->add( $doc );
		$etag = $this->ask( $doc )->headers['ETag'];
		$a    = $this->ask( $doc, 'none', array(), 'GET', array( 'If-None-Match' => $etag ) );
		$this->assertSame( 304, $a->status );
		$this->assert_no_store( $a );
		$this->assertSame( 200, $this->ask( $doc, 'none', array(), 'GET', array( 'If-None-Match' => '"other"' ) )->status );
	}

	public function test_replaced_file_reports_its_new_size_with_the_same_etag() {
		$doc = $this->doc();
		$v   = $this->add( $doc );
		$row = Versions::get( $v );
		$old = $this->ask( $doc );
		file_put_contents( Store::path( $row->stored_name ), str_repeat( 'x', 5000 ) );
		$new = $this->ask( $doc );
		$this->assertSame( '5000', $new->headers['Content-Length'] );
		$this->assertSame( $old->headers['ETag'], $new->headers['ETag'] );
	}

	public function test_inline_only_for_viewable_types_with_view() {
		$doc = $this->doc();
		$this->add( $doc );
		$this->assertStringStartsWith( 'inline;', $this->ask( $doc, 'none', array( 'view' => '1' ) )->headers['Content-Disposition'] );
		$this->assertStringStartsWith( 'attachment;', $this->ask( $doc )->headers['Content-Disposition'] );
		$docx = $this->doc();
		$this->add( $docx, '', 'a.docx', 'sample.docx' );
		$this->assertStringStartsWith( 'attachment;', $this->ask( $docx, 'none', array( 'view' => '1' ) )->headers['Content-Disposition'] );
	}

	public function test_disposition_follows_rfc_6266() {
		$this->assertSame(
			'attachment; filename="_bersicht _ Gr__en _v2_.pdf"; filename*=UTF-8\'\'%C3%9Cbersicht%20%E2%80%93%20Gr%C3%B6%C3%9Fen%20%22v2%22.pdf',
			Download::disposition( 'Übersicht – Größen "v2".pdf', false )
		);
	}

	public function test_double_extension_is_served_as_pdf_and_headers_hide_the_stored_name() {
		$doc = $this->doc();
		$v   = $this->add( $doc, '', 'report.php.pdf' );
		$a   = $this->ask( $doc );
		$this->assertSame( 'application/pdf', $a->headers['Content-Type'] );
		$this->assertStringContainsString( 'filename="report.php.pdf"', $a->headers['Content-Disposition'] );
		$this->assertSame( 'nosniff', $a->headers['X-Content-Type-Options'] );
		$hex = substr( Versions::get( $v )->stored_name, 0, 32 );
		$this->assertStringNotContainsString( $hex, implode( "\n", $a->headers ) );
	}

	public function test_a_disallowed_extension_is_octet_stream() {
		$doc = $this->doc();
		$v   = $this->add( $doc );
		$GLOBALS['wpdb']->update( Versions::table(), array( 'ext' => 'exe' ), array( 'id' => $v ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 'application/octet-stream', $this->ask( $doc )->headers['Content-Type'] );
	}

	public function test_missing_file_is_404_and_logged_once() {
		$doc = $this->doc();
		$v   = $this->add( $doc );
		unlink( Store::path( Versions::get( $v )->stored_name ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$a = $this->ask( $doc );
			$this->assertSame( 404, $a->status );
			$this->assert_no_store( $a );
		}
		$this->assertCount( 1, Events::recent() );
		$this->assertSame( array( (int) $v ), Status::missing() );
	}

	public function test_streaming_memory_stays_flat() {
		$path = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-big-' . wp_generate_password( 6, false );
		$h    = fopen( $path, 'w' );
		for ( $i = 0; $i < 8; $i++ ) {
			fwrite( $h, str_repeat( 'a', 1024 * 1024 ) );
		}
		fclose( $h );
		$this->temp[] = $path;
		$before       = memory_get_peak_usage();
		ob_start( static fn() => '', 8192 );
		Download::stream( $path, false );
		ob_end_clean();
		$this->assertLessThan( 2 * 1024 * 1024, memory_get_peak_usage() - $before );
	}

	public function test_a_200_costs_four_queries_or_fewer() {
		$doc = $this->doc( 'publish', 'members' );
		$this->add( $doc );
		$user = $this->user( 'subscriber' );
		Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', $user, array() );
		clean_post_cache( $doc );
		$before = $GLOBALS['wpdb']->num_queries;
		$a      = Download::decide( array( 'perfdocs_doc' => (string) $doc ), 'GET', $user, array() );
		$this->assertSame( 200, $a->status );
		\Performant\DocumentLibrary\Counter::count( $doc, (int) $a->version['id'] );
		$this->assertLessThanOrEqual( 4, $GLOBALS['wpdb']->num_queries - $before );
	}

	public function test_handle_does_nothing_without_the_parameter() {
		unset( $_GET['perfdocs_doc'] );
		$before = $GLOBALS['wpdb']->num_queries;
		Download::handle();
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}
}
