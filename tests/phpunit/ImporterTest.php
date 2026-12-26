<?php
/**
 * Covers the CSV importer (SPEC F15).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB -- the tests work on real files and tables on purpose.

use Performant\DocumentLibrary\Cli;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Importer;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * Rows go through Cli::run_import(), the way a person at the shell would.
 */
class ImporterTest extends WP_UnitTestCase {

	/**
	 * A temp folder holding the CSV and its files.
	 *
	 * @var string
	 */
	private string $dir;

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		Versions::create_table();
		perfdocs_fixture_clear();
		$this->dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-imp-' . wp_generate_password( 6, false );
		mkdir( $this->dir . '/in', 0777, true );
		copy( dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', $this->dir . '/in/a.pdf' );
		copy( dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', $this->dir . '/secret.pdf' );
	}

	public function tear_down() {
		perfdocs_fixture_clear();
		foreach ( (array) glob( $this->dir . '/{in/*,*}', GLOB_BRACE ) as $file ) {
			if ( is_link( (string) $file ) || is_file( (string) $file ) ) {
				unlink( (string) $file );
			}
		}
		rmdir( $this->dir . '/in' );
		rmdir( $this->dir );
		remove_all_filters( 'perfdocs_max_documents' );
		remove_all_filters( 'pre_http_request' );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		parent::tear_down();
	}

	private function run_csv( string $csv, array $assoc = array() ): array {
		file_put_contents( $this->dir . '/in/rows.csv', $csv );
		return ( new Cli() )->run_import( array( $this->dir . '/in/rows.csv' ), $assoc );
	}

	public function test_outside_files_are_refused_and_nothing_is_copied() {
		symlink( $this->dir . '/secret.pdf', $this->dir . '/in/link.pdf' );
		$before = DocumentType::count_documents();
		$result = $this->run_csv( "file\n../secret.pdf\n/etc/passwd\nlink.pdf\n" );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'Line 2: The file is outside the import folder.', $result['lines'][0] );
		$this->assertSame( 'Line 3: The file is outside the import folder.', $result['lines'][1] );
		$this->assertSame( 'Line 4: The file is outside the import folder.', $result['lines'][2] );
		$this->assertSame( $before, DocumentType::count_documents() );
	}

	public function test_bad_rows_are_refused_and_the_others_added() {
		wp_insert_term( 'Pumps', DocumentType::CATEGORY );
		$csv    = "file,categories,expires,access,roles\n" .
			"a.pdf,nope,,,\n" .
			"a.pdf,,2026-02-30,,\n" .
			"a.pdf,,,roles,\n" .
			"a.pdf,pumps,,,\n";
		$result = $this->run_csv( $csv );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'Line 2: Unknown category: nope', $result['lines'][0] );
		$this->assertStringContainsString( 'Line 3:', $result['lines'][1] );
		$this->assertStringContainsString( 'Line 4:', $result['lines'][2] );
		$this->assertSame( '1 added, 3 refused.', end( $result['lines'] ) );
	}

	public function test_details_and_columns_and_a_sixth_detail_is_ignored() {
		$csv    = "file,detail:Part number,detail:Pressure,detail:C,detail:D,detail:E,detail:F,bogus\n" .
			"a.pdf,AB-1,10 bar,c,d,e,f,x\n";
		$result = $this->run_csv( $csv );
		$this->assertSame( 0, $result['code'] );
		$this->assertContains( 'Column ignored: detail:F', $result['lines'] );
		$this->assertContains( 'Column ignored: bogus', $result['lines'] );
		$ids = get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'any',
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 5, ExtraDetails::read( (int) $ids[0] ) );
		$this->assertSame( 'Part number', ExtraDetails::read( (int) $ids[0] )[0]['name'] );
	}

	public function test_at_the_cap_the_row_is_refused() {
		add_filter( 'perfdocs_max_documents', static fn() => 1 );
		$result = $this->run_csv( "file\na.pdf\na.pdf\n" );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringStartsWith( 'Line 3:', $result['lines'][0] );
		$this->assertSame( '1 added, 1 refused.', $result['lines'][1] );
	}

	public function test_bom_crlf_and_a_quoted_comma_import_without_http() {
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);
		$csv    = "\xEF\xBB\xBF\"file\",\"title\",\"description\",\"publish\"\r\na.pdf,Pump,\"Big, <b>loud</b>\",1\r\n";
		$result = $this->run_csv( $csv );
		$this->assertSame( 0, $result['code'], implode( "\n", $result['lines'] ) );
		$post = get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'any',
			)
		)[0];
		$this->assertSame( 'Big, loud', $post->post_content );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertSame( 0, $requests );
		$this->assertStringNotContainsString( 'perfdocs', implode( "\n", $result['lines'] ) );
	}

	public function test_scan_counts_rows_and_refuses_missing_column() {
		$this->assertNotSame( '', Importer::scan( $this->dir . '/nope.csv' )['error'] );
		file_put_contents( $this->dir . '/in/x.csv', "title\nA\n" );
		$this->assertNotSame( '', Importer::scan( $this->dir . '/in/x.csv' )['error'] );
	}

	public function test_a_published_import_with_a_description_keeps_one_current_version() {
		$file = wp_upload_dir()['path'] . '/desc-' . wp_generate_password( 6, false ) . '.pdf';
		wp_mkdir_p( dirname( $file ) );
		copy( $this->dir . '/secret.pdf', $file );

		$id = self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_content'   => 'Pump sheet, rev B',
				'post_mime_type' => 'application/pdf',
			)
		);

		$doc = Importer::from_attachment( $id, array(), 'public', array(), true );
		$this->assertIsInt( $doc );
		$this->assertSame( 'publish', get_post_status( $doc ) );
		$this->assertSame( 'Pump sheet, rev B', get_post_field( 'post_content', $doc ) );
		$versions = Versions::for_document( $doc );
		$this->assertCount( 1, $versions );
		$this->assertSame( 'current', $versions[0]->state );
		wp_delete_post( $id, true );
	}

	public function test_an_attachment_at_the_cap_is_refused_with_the_cap_message() {
		$ids = array();
		foreach ( array( 'one', 'two' ) as $name ) {
			$file = wp_upload_dir()['path'] . '/cap-' . $name . '.pdf';
			wp_mkdir_p( dirname( $file ) );
			copy( $this->dir . '/secret.pdf', $file );
			$ids[] = self::factory()->attachment->create(
				array(
					'file'           => $file,
					'post_mime_type' => 'application/pdf',
				)
			);
		}
		add_filter( 'perfdocs_max_documents', static fn() => 1 );
		$this->assertIsInt( Importer::from_attachment( $ids[0], array(), 'public', array(), false ) );
		$result = Importer::from_attachment( $ids[1], array(), 'public', array(), false );
		$this->assertWPError( $result );
		$this->assertSame( \Performant\DocumentLibrary\Documents::cap_error()->get_error_message(), $result->get_error_message() );
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}
}
