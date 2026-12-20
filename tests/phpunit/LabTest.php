<?php
/**
 * Covers the document-library lab (SPEC §12): its probe answers, REST refusal, failing query and names file.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions -- the tests work on real files on purpose.

use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_REST_Request;
use WP_UnitTestCase;

define( 'PERFDOCS_LAB_MANUAL', true );
require_once dirname( __DIR__ ) . '/e2e/fixtures/document-library-lab.php';

/**
 * The lab only acts when its option says so.
 */
class LabTest extends WP_UnitTestCase {

	/**
	 * The lab's names file.
	 *
	 * @var string
	 */
	private string $names_file = '';

	public function set_up() {
		parent::set_up();
		perfdocs_lab_hooks( true );
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		$this->names_file = WP_CONTENT_DIR . '/perfdocs-lab-names.txt';
		@unlink( $this->names_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	public function tear_down() {
		delete_option( 'perfdocs_lab' );
		@unlink( $this->names_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		foreach ( (array) glob( Store::dir() . '/*.{bin,txt}', GLOB_BRACE ) as $f ) {
			unlink( $f );
		}
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		perfdocs_lab_hooks( false );
		parent::tear_down();
	}

	private function lab( array $switches ): void {
		update_option( 'perfdocs_lab', $switches, false );
	}

	private function probe_url(): string {
		Store::ensure();
		$name = 'probe-' . bin2hex( random_bytes( 16 ) ) . '.txt';
		file_put_contents( Store::dir() . '/' . $name, 'the-token' );
		return content_url( 'uploads/' . Store::FOLDER . '/' . $name );
	}

	private function add_version(): int {
		$doc  = self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
		$file = Upload::check_local( dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf' );
		$this->assertIsArray( $file );
		$id = Documents::add_version( $doc, $file, array(), 'copy' );
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_probe_open_blocked_and_error() {
		$url = $this->probe_url();
		$this->lab( array( 'probe' => 'open' ) );
		$response = wp_remote_get( $url );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );
		$this->assertSame( 'the-token', wp_remote_retrieve_body( $response ) );

		$this->lab( array( 'probe' => 'blocked' ) );
		$this->assertSame( 403, wp_remote_retrieve_response_code( wp_remote_get( $url ) ) );

		$this->lab( array( 'probe' => 'error' ) );
		$error = wp_remote_get( $url );
		$this->assertWPError( $error );
		$this->assertSame( 'http_request_failed', $error->get_error_code() );
	}

	public function test_fail_query_makes_the_read_fail() {
		$doc = self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
		$this->lab( array( 'fail_query' => 'SELECT' ) );
		$rows = Versions::for_document( $doc );
		$this->assertWPError( $rows );
		$this->assertSame( 'read_failed', $rows->get_error_code() );
	}

	public function test_rest_refuses_logged_out_requests() {
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		add_action(
			'rest_api_init', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			static function () {
				register_rest_route(
					'performant-docs/v1',
					'/lab-throwaway',
					array(
						'methods'             => 'GET',
						'callback'            => static fn() => array( 'ok' => true ),
						'permission_callback' => '__return_true',
					)
				);
			}
		);
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		wp_set_current_user( 0 );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/performant-docs/v1/lab-throwaway' ) )->get_status() );
		$this->lab( array( 'rest_refuse_logged_out' => true ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/performant-docs/v1/lab-throwaway' ) )->get_status() );
	}

	public function test_names_file_holds_the_stored_name() {
		$id   = $this->add_version();
		$row  = (array) Versions::get( $id );
		$list = file( $this->names_file, FILE_IGNORE_NEW_LINES );
		$this->assertContains( $row['stored_name'], $list );
	}
}
