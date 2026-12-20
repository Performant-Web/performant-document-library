<?php
/**
 * Covers Upload: checks 1 to 5, the allowed and never-allowed types, the cleaned name (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Upload;
use WP_UnitTestCase;

/**
 * Files are copied to a temp dir first, so a test never touches a fixture.
 */
class UploadTest extends WP_UnitTestCase {

	private function fixture( string $fixture ): string {
		$dir = trailingslashit( get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		copy( __DIR__ . '/fixtures/' . $fixture, $dir . '/' . $fixture );
		return $dir . '/' . $fixture;
	}

	private function make( string $name, string $content ): string {
		$path = wp_tempnam( $name );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $path, $content );
		return $path;
	}

	private function entry( string $path, string $name, int $error = UPLOAD_ERR_OK ): array {
		return array(
			'name'     => $name,
			'tmp_name' => $path,
			'error'    => $error,
			'size'     => (int) filesize( $path ),
		);
	}

	private function no_file( int $error ): array {
		return array(
			'name'     => 'a.pdf',
			'tmp_name' => '',
			'error'    => $error,
		);
	}

	private function with_filter( array $add ): void {
		add_filter(
			'perfdocs_allowed_types',
			static function ( $types ) use ( $add ) {
				return array_merge( $types, $add );
			}
		);
	}

	public function tear_down() {
		remove_all_filters( 'perfdocs_allowed_types' );
		parent::tear_down();
	}

	public function test_a_real_pdf_passes() {
		$path   = $this->fixture( 'AB-1234-datasheet.pdf' );
		$result = Upload::check_uploaded( $this->entry( $path, 'AB-1234-datasheet.pdf' ), false );

		$this->assertIsArray( $result );
		$this->assertSame( 'pdf', $result['ext'] );
		$this->assertSame( 'application/pdf', $result['mime'] );
		$this->assertSame( 'AB-1234-datasheet.pdf', $result['file_name'] );
		$this->assertSame( filesize( $path ), $result['size'] );
		$this->assertSame( hash_file( 'sha256', $path ), $result['sha256'] );
	}

	public function test_png_and_docx_pass() {
		$png = Upload::check_local( $this->fixture( 'pixel.png' ) );
		$this->assertIsArray( $png );
		$this->assertSame( 'image/png', $png['mime'] );

		$docx = Upload::check_uploaded( $this->entry( $this->fixture( 'sample.docx' ), 'sample.docx' ), false );
		$this->assertIsArray( $docx, is_wp_error( $docx ) ? $docx->get_error_message() : '' );
	}

	public function test_php_source_named_pdf_is_a_content_mismatch() {
		$path   = $this->make( 'evil.pdf', "<?php echo 'x'; ?>\n" );
		$result = Upload::check_uploaded( $this->entry( $path, 'evil.pdf' ), false );

		$this->assertWPError( $result );
		$this->assertSame( 'content_mismatch', $result->get_error_code() );
		$this->assertSame( "The file's content doesn't match its name (.pdf).", $result->get_error_message() );
	}

	public function test_php_extension_is_not_allowed() {
		$path   = $this->make( 'page.php', '<?php' );
		$result = Upload::check_uploaded( $this->entry( $path, 'page.php' ), false );

		$this->assertSame( 'type_not_allowed', $result->get_error_code() );
		$this->assertSame( "This file type isn't allowed: .php", $result->get_error_message() );
	}

	public function test_a_name_without_a_dot_is_not_allowed() {
		$path   = $this->fixture( 'AB-1234-datasheet.pdf' );
		$result = Upload::check_uploaded( $this->entry( $path, 'README' ), false );
		$this->assertSame( "This file type isn't allowed: .", $result->get_error_message() );
	}

	public function test_empty_file() {
		$path   = $this->make( 'empty.pdf', '' );
		$result = Upload::check_uploaded( $this->entry( $path, 'empty.pdf' ), false );

		$this->assertSame( 'empty', $result->get_error_code() );
		$this->assertSame( 'The file is empty.', $result->get_error_message() );
	}

	public function test_php_size_error_is_too_large_with_the_limit() {
		$result = Upload::check_uploaded( $this->no_file( UPLOAD_ERR_INI_SIZE ), false );

		$this->assertSame( 'too_large', $result->get_error_code() );
		$this->assertStringContainsString( size_format( wp_max_upload_size() ), $result->get_error_message() );
	}

	public function test_other_php_errors_and_non_uploads_are_incomplete() {
		$partial = Upload::check_uploaded( $this->no_file( UPLOAD_ERR_PARTIAL ), false );
		$this->assertSame( 'upload_incomplete', $partial->get_error_code() );
		$this->assertSame( "The upload didn't finish. Try again.", $partial->get_error_message() );

		$path = $this->fixture( 'AB-1234-datasheet.pdf' );
		$real = Upload::check_uploaded( $this->entry( $path, 'a.pdf' ) );
		$this->assertSame( 'upload_incomplete', $real->get_error_code() );
	}

	public function test_array_fields_from_a_crafted_request_are_incomplete_without_warnings() {
		$warnings = array();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- the test records warnings on purpose.
		set_error_handler(
			static function ( $number, $message ) use ( &$warnings ) {
				$warnings[] = $message;
				return true;
			}
		);
		try {
			$result = Upload::check_uploaded(
				array(
					'error'    => array( 0 ),
					'tmp_name' => array( '/tmp/x' ),
					'name'     => array( 'a.pdf' ),
				)
			);
		} finally {
			restore_error_handler();
		}
		$this->assertSame( 'upload_incomplete', $result->get_error_code() );
		$this->assertSame( array(), $warnings );
	}

	public function test_a_file_over_the_limit_is_too_large() {
		$path   = $this->fixture( 'AB-1234-datasheet.pdf' );
		$limit  = static fn() => 1;
		add_filter( 'upload_size_limit', $limit );
		$result = Upload::check_uploaded( $this->entry( $path, 'a.pdf' ), false );
		remove_filter( 'upload_size_limit', $limit );

		$this->assertSame( 'too_large', $result->get_error_code() );
	}

	public function test_local_file_that_cannot_be_read() {
		$this->assertSame( 'unreadable', Upload::check_local( '/nonexistent/file.pdf' )->get_error_code() );
	}

	public function test_filter_cannot_add_never_allowed_or_html_types() {
		$this->with_filter(
			array(
				'svg'              => 'image/svg+xml',
				'xyz'              => 'text/html',
				'phpx'             => 'text/plain',
				'PHP5'             => 'text/plain',
				'js'               => 'text/plain',
				'abc'              => 'application/x-javascript',
				'toolongextension' => 'text/plain',
				'dwg'              => 'image/vnd.dwg',
				'pdf'              => 'text/html',
			)
		);
		$types = Upload::allowed_types();

		$this->assertSame( 'application/pdf', $types['pdf'] );
		foreach ( array( 'svg', 'xyz', 'phpx', 'php5', 'js', 'abc', 'toolongextension' ) as $ext ) {
			$this->assertArrayNotHasKey( $ext, $types, $ext );
		}
		$this->assertSame( 'image/vnd.dwg', $types['dwg'] );
		$this->assertCount( 20, $types );

		$path = $this->make( 'logo.svg', '<svg/>' );
		$this->assertSame( 'type_not_allowed', Upload::check_uploaded( $this->entry( $path, 'logo.svg' ), false )->get_error_code() );
		$this->assertSame( 'type_not_allowed', Upload::check_uploaded( $this->entry( $path, 'notes.xyz' ), false )->get_error_code() );
	}

	public function test_type_for() {
		$this->assertSame( 'application/octet-stream', Upload::type_for( 'dwg' ) );
		$this->assertSame( 'application/pdf', Upload::type_for( 'PDF' ) );
		$this->with_filter( array( 'dwg' => 'image/vnd.dwg' ) );
		$this->assertSame( 'image/vnd.dwg', Upload::type_for( 'dwg' ) );
	}

	public function test_base_list_is_the_nineteen() {
		$this->assertSame( 19, count( Upload::allowed_types() ) );
		$this->assertSame( 'image/jpeg', Upload::allowed_types()['jpeg'] );
	}

	/**
	 * Each name is cleaned as F1 says.
	 *
	 * @dataProvider names
	 * @param string $given    The name as sent.
	 * @param string $expected The cleaned name.
	 */
	public function test_clean_name( string $given, string $expected ) {
		$this->assertSame( $expected, Upload::clean_name( $given ) );
	}

	public function names(): array {
		return array(
			'path parts'      => array( '..\\..\\x/plan.pdf', 'plan.pdf' ),
			'unicode, quotes' => array( 'Übersicht – Größen "v2".pdf', 'Übersicht – Größen "v2".pdf' ),
			'double ext'      => array( 'report.php.pdf', 'report.php.pdf' ),
			'control + space' => array( "  a\x01b.pdf  ", 'ab.pdf' ),
			'nothing before'  => array( '.pdf', 'document.pdf' ),
			'delete char'     => array( "a\x7Fb.pdf", 'ab.pdf' ),
		);
	}

	public function test_clean_name_is_cut_to_191_characters() {
		$this->assertSame( 191, mb_strlen( Upload::clean_name( str_repeat( 'ü', 296 ) . '.pdf' ) ) );
	}

	public function test_extension_of_a_double_extension_name_is_the_last() {
		$this->assertSame( 'pdf', Upload::extension_of( 'report.php.pdf' ) );
	}
}
