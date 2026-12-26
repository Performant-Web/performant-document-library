<?php
/**
 * Covers Import from the Media Library (SPEC F15).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security, WordPress.DB -- the tests drive $_POST and real files on purpose.

use Performant\DocumentLibrary\Admin\DocumentEditor;
use Performant\DocumentLibrary\Admin\MediaImport;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * Each case drives the handler with $_GET and $_POST set.
 */
class MediaImportTest extends WP_UnitTestCase {

	/**
	 * Files this test put in the uploads folder.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		Versions::create_table();
		perfdocs_fixture_clear();
		$this->delete_attachments();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST = array();
		$_GET  = array( '_wpnonce' => wp_create_nonce( 'perfdocs_import_media' ) );
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'died ' . ( $args['response'] ?? 0 ) );
			}
		);
		add_filter(
			'pre_http_request',
			static function () {
				throw new \RuntimeException( 'an outside request was made' );
			}
		);
	}

	public function tear_down() {
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		perfdocs_fixture_clear();
		$this->delete_attachments();
		$_POST = array();
		$_GET  = array();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		parent::tear_down();
	}

	/**
	 * This test commits its rows (the versions table is real), so it clears every attachment itself.
	 */
	private function delete_attachments(): void {
		foreach ( get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		) as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * An attachment whose file really is in the uploads folder.
	 *
	 * @param string $name  Fixture to copy, or '' for a made-up .svg.
	 * @param string $title The attachment's title.
	 */
	private function attachment( string $name, string $title = 'A file' ): int {
		$dir = wp_upload_dir()['path'];
		wp_mkdir_p( $dir );
		$to   = $dir . '/' . wp_unique_filename( $dir, '' !== $name ? $name : 'logo.svg' );
		$from = dirname( __DIR__ ) . '/fixtures/documents/files/' . $name;
		$name ? copy( $from, $to ) : file_put_contents( $to, '<svg xmlns="http://www.w3.org/2000/svg"/>' );
		$this->temp[] = $to;
		return self::factory()->attachment->create(
			array(
				'file'           => $to,
				'post_title'     => $title,
				'post_mime_type' => (string) ( wp_check_filetype( $to )['type'] ? wp_check_filetype( $to )['type'] : 'application/octet-stream' ),
			)
		);
	}

	private function notices(): string {
		return wp_json_encode( DocumentEditor::take_notices( 'screen' ) );
	}

	private function docs(): array {
		return get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
			)
		);
	}

	public function test_two_files_are_copied_and_the_svg_refused_and_originals_stay() {
		$term = self::factory()->term->create(
			array(
				'taxonomy' => DocumentType::CATEGORY,
				'name'     => 'Pumps',
			)
		);
		$pdf  = $this->attachment( 'AB-1234-datasheet.pdf' );
		$doc  = $this->attachment( 'install-manual.docx' );
		$svg  = $this->attachment( '' );
		$meta = get_post_meta( $pdf );
		$file = get_attached_file( $pdf );
		$hash = md5_file( $file );
		$bins = $this->bin_count();

		$_POST = array(
			'perfdocs_media'   => array( (string) $pdf, (string) $doc, (string) $svg ),
			'tax_input'        => array( DocumentType::CATEGORY => array( $term ) ),
			'perfdocs_publish' => '1',
		);
		( new MediaImport() )->run();

		$docs = $this->docs();
		$this->assertCount( 2, $docs );
		$stored = array();
		foreach ( $docs as $d ) {
			$this->assertSame( 'publish', $d->post_status );
			$this->assertSame( array( $term ), wp_get_object_terms( $d->ID, DocumentType::CATEGORY, array( 'fields' => 'ids' ) ) );
			foreach ( Versions::for_document( $d->ID ) as $row ) {
				$stored[] = substr( (string) $row->stored_name, 0, 32 );
			}
		}
		$notes = $this->notices();
		$this->assertStringContainsString( '2 added, 1 refused.', $notes );
		$this->assertStringContainsString( "This file type isn't allowed: .svg", $notes );
		$this->assertSame( 'attachment', get_post_type( $pdf ) );
		$this->assertSame( $meta, get_post_meta( $pdf ) );
		$this->assertSame( $hash, md5_file( $file ) );

		$this->assertCount( 2, $stored );
		$html = $this->render_section();
		foreach ( $stored as $hex ) {
			$this->assertStringNotContainsString( $hex, $notes );
			$this->assertStringNotContainsString( $hex, $html );
		}
		$this->assertSame( $bins + 2, $this->bin_count() );
		foreach ( (array) scandir( Store::dir() ) as $name ) {
			if ( in_array( $name, array( '.', '..', '.htaccess', 'index.php' ), true ) ) {
				continue;
			}
			$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}\.bin$/D', (string) $name );
		}
	}

	/**
	 * How many .bin files the store holds now (0 before the folder exists).
	 */
	private function bin_count(): int {
		return is_dir( Store::dir() ) ? count( (array) glob( Store::dir() . '/*.bin' ) ) : 0;
	}

	/**
	 * The Media Library section as the screen prints it.
	 */
	private function render_section(): string {
		ob_start();
		MediaImport::render();
		return (string) ob_get_clean();
	}

	public function test_a_file_outside_uploads_or_inside_our_store_is_refused() {
		$outside = $this->attachment( 'AB-1234-datasheet.pdf' );
		update_post_meta( $outside, '_wp_attached_file', '../../../../../../etc/hostname' );
		$inside = $this->attachment( 'AB-1234-datasheet.pdf' );
		Store::ensure();
		$stored = Store::dir() . '/inside.pdf';
		copy( dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', $stored );
		$this->temp[] = $stored;
		update_attached_file( $inside, $stored );
		$post = self::factory()->post->create();

		foreach ( array( $outside, $inside, $post ) as $id ) {
			$result = \Performant\DocumentLibrary\Importer::from_attachment( $id, array(), 'public', array(), false );
			$this->assertWPError( $result );
			$this->assertSame( "This file isn't in the uploads folder.", $result->get_error_message() );
		}
		$this->assertCount( 0, $this->docs() );
	}

	public function test_the_request_states() {
		$ids = array();
		for ( $i = 0; $i < 21; ++$i ) {
			$ids[] = (string) ( 1000 + $i );
		}
		$_POST = array( 'perfdocs_media' => $ids );
		( new MediaImport() )->run();
		$this->assertStringContainsString( 'Choose up to 20 files at a time.', $this->notices() );

		$_POST = array();
		( new MediaImport() )->run();
		$this->assertStringContainsString( 'Tick at least one file.', $this->notices() );

		$_POST = array(
			'perfdocs_media'  => array( (string) $this->attachment( 'AB-1234-datasheet.pdf' ) ),
			'perfdocs_access' => 'roles',
		);
		( new MediaImport() )->run();
		$this->assertStringContainsString( 'Choose at least one role.', $this->notices() );
		$this->assertCount( 0, $this->docs() );
	}

	public function test_only_the_allowed_may_run_it() {
		$id    = $this->attachment( 'AB-1234-datasheet.pdf' );
		$_POST = array( 'perfdocs_media' => array( (string) $id ) );
		$cases = array(
			'subscriber' => static fn() => wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) ),
			'logged out' => static fn() => wp_set_current_user( 0 ),
			'no nonce'   => static function () {
				$_GET = array();
			},
		);
		foreach ( $cases as $name => $change ) {
			$change();
			try {
				( new MediaImport() )->run();
				$this->fail( $name . ' was let in' );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'died 403', $e->getMessage(), $name );
			}
			$this->assertCount( 0, $this->docs(), $name );
		}
	}

	public function test_the_section_says_what_it_has() {
		$render = static function (): string {
			ob_start();
			MediaImport::render();
			return (string) ob_get_clean();
		};
		$this->attachment( '' );
		$this->assertStringContainsString( 'No files in the Media Library can be imported.', $render() );

		$this->attachment( 'AB-1234-datasheet.pdf', 'Pump sheet' );
		$html = $render();
		$this->assertStringContainsString( 'Files are copied. The original stays in the Media Library', $html );
		$this->assertStringContainsString( 'PDF, ', $html );

		$_GET['perfdocs_media_s'] = 'zzzz';
		$html                     = $render();
		$this->assertStringContainsString( 'No files match.', $html );
		$this->assertStringContainsString( 'name="perfdocs_media_s"', $html );
	}

	public function test_the_screen_with_25_attachments_lists_20_within_the_budget() {
		for ( $i = 0; $i < 25; ++$i ) {
			$this->attachment( 'AB-1234-datasheet.pdf' );
		}
		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		MediaImport::render();
		$html = (string) ob_get_clean();
		$this->assertSame( 20, substr_count( $html, 'name="perfdocs_media[]"' ) );
		$this->assertStringContainsString( '>Next</a>', $html );
		$this->assertLessThanOrEqual( 14, $wpdb->num_queries - $before );
	}
}
