<?php
/**
 * Covers Rest: the public GET /documents route (SPEC §9, F4).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Counter;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Versions;
use WP_REST_Request;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * The route.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		// DROP/CREATE TABLE commits the suite's transaction, so an earlier test's state can remain: start from none.
		delete_option( Status::OPTION );
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		delete_option( 'perfdocs_lab' );
		perfdocs_lab_hooks( false );
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	/**
	 * Call the route.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 * @return \WP_REST_Response
	 */
	private function get( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/performant-docs/v1/documents' );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}

	public function test_logged_out_and_subscriber() {
		perfdocs_fixture_small();
		$response = $this->get();
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 8, $data['total'] );
		$this->assertSame( 1, $data['pages'] );
		$this->assertSame( 8, substr_count( $data['html'], '<tr' ) - 1 );
		foreach ( array( 'Valve dealer sheet', 'Draft one', 'Draft two', 'Trashed one' ) as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $data['html'] );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 9, $this->get()->get_data()['total'] );
	}

	public function test_filters() {
		perfdocs_fixture_small();
		$pumps = get_term_by( 'name', 'Pumps', DocumentType::CATEGORY );
		$this->assertSame( 5, $this->get( array( 'cat' => (string) $pumps->term_id ) )->get_data()['total'] );
		$this->assertSame( 1, $this->get( array( 's' => 'ab-1234' ) )->get_data()['total'] );
		$this->assertSame( 8, $this->get( array( 'cat' => '999999' ) )->get_data()['total'] );
	}

	public function test_details_is_a_known_column() {
		perfdocs_fixture_small();
		$this->assertSame( 200, $this->get( array( 'columns' => 'details' ) )->get_status() );
		$response = $this->get( array( 'columns' => 'nope' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'columns', $response->get_data()['data']['param'] );
	}

	public function test_bad_requests() {
		perfdocs_fixture_small();
		$cases = array(
			's'        => str_repeat( 'a', 101 ),
			'per_page' => '5',
			'sort'     => 'bogus',
			'columns'  => 'title',
			'cat'      => 'abc',
		);
		foreach ( $cases as $name => $value ) {
			$response = $this->get( array( $name => $value ) );
			$this->assertSame( 400, $response->get_status(), $name );
			$this->assertSame( 'perfdocs_bad_request', $response->get_data()['code'] );
			$this->assertSame( $name, $response->get_data()['data']['param'] );
		}
		$this->assertSame( 400, $this->get( array( 'per_page' => '101' ) )->get_status() );
		$this->assertSame( 400, $this->get( array( 'categories' => 'pumps' ) )->get_status() );
	}

	public function test_zip_checkboxes_point_at_the_given_form() {
		perfdocs_fixture_small();
		$data = $this->get(
			array(
				'zip'      => '1',
				'zip_form' => '2',
			)
		)->get_data();
		$this->assertSame( 8, substr_count( $data['html'], 'form="perfdocs-zip-2"' ) );
		$this->assertStringNotContainsString( '<form', $data['html'] );
		foreach ( array( 'x', '0', '-1' ) as $bad ) {
			$response = $this->get(
				array(
					'zip'      => '1',
					'zip_form' => $bad,
				)
			);
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'zip_form', $response->get_data()['data']['param'] );
		}
		$this->assertStringNotContainsString( 'perfdocs_zip', $this->get()->get_data()['html'] );
	}

	public function test_title_links_point_at_the_page() {
		perfdocs_fixture_small();
		$page = home_url( '/library/?x=1&dl_s=old' );
		$data = $this->get(
			array(
				'detail' => '1',
				'from'   => $page,
			)
		)->get_data();
		$this->assertStringContainsString( 'href="' . home_url( '/library/' ) . '?x=1&#038;dl_sort=title&#038;dl_doc=', $data['html'] );
		$this->assertStringNotContainsString( 'wp-json', $data['html'] );
		$off = $this->get( array( 'from' => $page ) )->get_data();
		$this->assertStringNotContainsString( 'dl_doc=', $off['html'] );
		$this->assertSame( 400, $this->get( array( 'doc' => 'x' ) )->get_status() );
	}

	public function test_grid_layout_and_its_bad_values() {
		perfdocs_fixture_small();
		$response = $this->get(
			array(
				'layout'       => 'grid',
				'grid_columns' => '2',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 8, substr_count( $response->get_data()['html'], '<li class="perfdocs-card">' ) );
		foreach ( array(
			'layout'       => 'nope',
			'card'         => 'nope',
			'grid_columns' => 'two',
		) as $name => $value ) {
			$response = $this->get( array( $name => $value ) );
			$this->assertSame( 400, $response->get_status(), $name );
			$this->assertSame( $name, $response->get_data()['data']['param'] );
		}
	}

	public function test_empty_card_items_are_skipped_and_unknown_ones_refused() {
		perfdocs_fixture_small();
		foreach ( array( '', 'file,,date' ) as $card ) {
			$this->assertSame( 200, $this->get( array( 'card' => $card ) )->get_status(), $card );
		}
		$response = $this->get( array( 'card' => 'file,nope' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'card', $response->get_data()['data']['param'] );
	}

	public function test_per_choice() {
		perfdocs_fixture_large( 60 );
		foreach ( array( '500', 'abc' ) as $value ) {
			$response = $this->get( array( 'per' => $value ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'per', $response->get_data()['data']['param'] );
		}
		$data = $this->get(
			array(
				'per'             => '50',
				'per_page_choice' => '1',
			)
		)->get_data();
		$this->assertSame( 2, $data['pages'] );
	}

	public function test_budget_and_no_stored_names() {
		perfdocs_fixture_large( 30 );
		wp_cache_flush();
		global $wpdb;
		$before = $wpdb->num_queries;
		$data   = $this->get( array( 'per_page' => '25' ) )->get_data();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertSame( 25, substr_count( $data['html'], '<tr' ) - 1 );
		$flat = wp_json_encode( $data );
		$this->assertSame( 0, preg_match( '/[0-9a-f]{32}/', (string) $flat ) );
	}

	/**
	 * Call the managers' status route.
	 *
	 * @return \WP_REST_Response
	 */
	private function status() {
		return rest_do_request( new WP_REST_Request( 'GET', '/performant-docs/v1/status' ) );
	}

	public function test_status_refuses_logged_out_and_subscriber() {
		wp_set_current_user( 0 );
		$response = $this->status();
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->status()->get_status() );
	}

	public function test_status_answers_an_administrator() {
		perfdocs_fixture_small();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->status();
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$keys = array_keys( $data );
		sort( $keys );
		$this->assertSame( array( 'counts', 'downloads', 'header', 'missing', 'protection' ), $keys );
		$this->assertSame(
			array(
				'published' => 9,
				'drafts'    => 2,
				'members'   => 1,
				'expired'   => 0,
			),
			$data['counts']
		);
		$this->assertSame( 0, $data['downloads'] );
		$this->assertSame( 'green', $data['header']['colour'] );
		$this->assertSame(
			array(
				'state'   => 'unchecked',
				'checked' => null,
			),
			$data['protection']
		);
		$this->assertSame( 0, $data['missing'] );
		$this->assertSame( array(), $data['header']['links'] );
		$this->assertSame( 0, preg_match( '/[0-9a-f]{32}/', (string) wp_json_encode( $data ) ) );
	}

	public function test_status_counts_an_expired_published_document() {
		perfdocs_fixture_small();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		foreach ( array( 'publish', 'draft' ) as $status ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => DocumentType::POST_TYPE,
					'post_status' => $status,
				)
			);
			update_post_meta( $id, DocumentType::META_EXPIRES, $yesterday );
		}
		$data = $this->status()->get_data();
		$this->assertSame( 1, $data['counts']['expired'] );
	}

	public function test_status_counts_downloads_and_missing() {
		$ids = perfdocs_fixture_small();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$current = Versions::current( $ids['series_a_datasheet'] );
		for ( $i = 0; $i < 3; $i++ ) {
			Counter::count( $ids['series_a_datasheet'], (int) $current->id );
		}
		$data = $this->status()->get_data();
		$this->assertSame( 3, $data['downloads'] );
		$this->assertSame( 'green', $data['header']['colour'] );

		$this->assertTrue( Status::add_missing( (int) $current->id ) );
		$data = $this->status()->get_data();
		$this->assertSame( 1, $data['missing'] );
		$this->assertSame( 'amber', $data['header']['colour'] );

		$json = (string) wp_json_encode( $data );
		$this->assertSame( 0, preg_match( '/[0-9a-f]{32}/', $json ) );
		foreach ( perfdocs_fixture_plan() as $doc ) {
			foreach ( $doc[6] as $version ) {
				// The JSON-escaped form of the name, so quotes and non-ASCII match what would be sent.
				$needle = trim( (string) wp_json_encode( $version[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), '"' );
				$this->assertStringNotContainsString( $needle, $json );
			}
		}
	}

	public function test_status_downloads_is_null_when_the_sum_fails() {
		perfdocs_fixture_small();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		perfdocs_lab_hooks( true );
		update_option( 'perfdocs_lab', array( 'fail_query' => 'SUM(downloads)' ), false );
		$response = $this->status();
		delete_option( 'perfdocs_lab' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( $response->get_data()['downloads'] );
	}

	public function test_route_and_script() {
		$routes = rest_get_server()->get_routes();
		$route  = $routes['/performant-docs/v1/documents'];
		$this->assertCount( 1, $route );
		$this->assertSame( array( 'GET' => true ), $route[0]['methods'] );
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/library.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$gz = gzencode( $js, 9 );
		$this->assertLessThanOrEqual( 3072, strlen( (string) $gz ) );
	}
}
