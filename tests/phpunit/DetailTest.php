<?php
/**
 * Covers Front\Detail (SPEC F10 A document's own view).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Front\Detail;
use Performant\DocumentLibrary\Front\Embed;
use Performant\DocumentLibrary\Front\Library;
use Performant\DocumentLibrary\Front\Query;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * The view.
 */
class DetailTest extends WP_UnitTestCase {

	/**
	 * Fixture ids by key.
	 *
	 * @var array<string, int>
	 */
	private array $ids = array();

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		wp_set_current_user( 0 );
		$this->ids = perfdocs_fixture_small();
		Query::forget();
	}

	public function tear_down() {
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		$_SERVER['REQUEST_URI'] = '/';
		parent::tear_down();
	}

	/**
	 * The library for settings and address values.
	 *
	 * @param array<string, mixed> $get Address values.
	 * @param array<string, mixed> $raw Settings.
	 */
	private function html( array $get, array $raw = array( 'detail' => '1' ) ): string {
		$settings = Query::settings( $raw );
		return Library::render( $settings, Query::request( $get, $settings ) );
	}

	/**
	 * The view of a document.
	 *
	 * @param string $key Fixture key.
	 */
	private function view( string $key ): string {
		return $this->html( array( 'dl_doc' => (string) $this->ids[ $key ] ) );
	}

	public function test_view_shows_the_current_version_only() {
		wp_update_post(
			array(
				'ID'           => $this->ids['series_a_datasheet'],
				'post_content' => "Line one\nLine two",
			)
		);
		$html = $this->view( 'series_a_datasheet' );
		$this->assertStringContainsString( '<h2>Series A pump datasheet</h2>', $html );
		$this->assertStringContainsString( 'Line one<br />', $html );
		$this->assertStringContainsString( 'Series A', $html );
		$this->assertStringContainsString( 'PDF', $html );
		$this->assertStringContainsString( 'perfdocs_doc=' . $this->ids['series_a_datasheet'], $html );
		$this->assertStringContainsString( '>Download</a>', $html );
		$this->assertStringContainsString( 'Back to the list', $html );
		$this->assertStringNotContainsString( 'datasheet-v1', $html );
		$this->assertStringNotContainsString( 'datasheet-v2', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}

	public function test_previews() {
		$png = $this->view( 'valves_spec_a' );
		$this->assertMatchesRegularExpression( '#<img src="[^"]*view=1"#', $png );
		$pdf = $this->view( 'series_a_datasheet' );
		$this->assertStringContainsString( '>Open</a>', $pdf );
		foreach ( array( '<img', '<iframe', '<embed', '<object' ) as $tag ) {
			$this->assertStringNotContainsString( $tag, $pdf );
		}
		$docx = $this->view( 'pumps_install' );
		$this->assertStringNotContainsString( 'perfdocs-detail__preview', $docx );
	}

	/**
	 * Document ids that are not listed for a logged-out visitor.
	 *
	 * @return array<string, int>
	 */
	private function unlisted(): array {
		$roles = $this->ids['valves_manual'];
		update_post_meta( $roles, DocumentType::META_ACCESS, 'roles' );
		add_post_meta( $roles, DocumentType::META_ROLE, 'editor' );
		$expired = $this->ids['pumps_prices'];
		update_post_meta( $expired, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '-1 day' ) ) );
		Query::forget();
		return array(
			'draft'   => $this->ids['draft_1'],
			'trashed' => $this->ids['trashed_1'],
			'expired' => $expired,
			'members' => $this->ids['members_doc'],
			'roles'   => $roles,
		);
	}

	public function test_not_available_is_the_same_for_every_reason() {
		foreach ( $this->unlisted() as $reason => $id ) {
			$post = get_post( $id );
			$html = $this->html( array( 'dl_doc' => (string) $id ) );
			$this->assertStringContainsString( '<p>This document is not available.</p>', $html, $reason );
			$this->assertStringContainsString( 'Back to the list', $html, $reason );
			$this->assertStringNotContainsString( $post->post_title, $html, $reason );
			$this->assertStringNotContainsString( 'perfdocs_doc=', $html, $reason );
			$this->assertStringNotContainsString( '<article', $html, $reason );
		}
	}

	public function test_roles_document_is_not_available_to_a_subscriber() {
		$ids = $this->unlisted();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringContainsString( 'This document is not available.', $this->html( array( 'dl_doc' => (string) $ids['roles'] ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringContainsString( '<article', $this->html( array( 'dl_doc' => (string) $ids['roles'] ) ) );
	}

	/**
	 * What WordPress would print as the robots directives.
	 *
	 * @return array<string, mixed>
	 */
	private function robots(): array {
		return (array) apply_filters( 'wp_robots', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	public function test_noindex_for_every_unlisted_document() {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:performant/document-library /-->',
			)
		);
		foreach ( $this->unlisted() as $reason => $id ) {
			remove_all_filters( 'wp_robots' );
			$this->go_to( get_permalink( $page ) );
			$_GET['dl_doc'] = (string) $id;
			Detail::maybe_noindex();
			$this->assertArrayHasKey( 'noindex', $this->robots(), $reason );
		}
		remove_all_filters( 'wp_robots' );
		$this->go_to( get_permalink( $page ) );
		$_GET['dl_doc'] = (string) $this->ids['series_a_datasheet'];
		Detail::maybe_noindex();
		$this->assertArrayNotHasKey( 'noindex', $this->robots() );
		unset( $_GET['dl_doc'] );
	}

	public function test_back_link_title_links_and_edge_cases() {
		$id   = $this->ids['series_a_datasheet'];
		$html = $this->html(
			array(
				'dl_doc'  => (string) $id,
				'dl_s'    => 'pump',
				'dl_page' => '2',
			)
		);
		preg_match( '#perfdocs-detail__back"><a href="([^"]*)"#', $html, $m );
		$this->assertStringContainsString( 'dl_s=pump', $m[1] );
		$this->assertStringContainsString( 'dl_page=2', $m[1] );
		$this->assertStringNotContainsString( 'dl_doc', $m[1] );

		$list = $this->html( array( 'dl_s' => 'datasheet' ) );
		$this->assertStringContainsString( '<a href="', substr( $list, (int) strpos( $list, '<td' ), 120 ) );
		$this->assertStringContainsString( 'dl_doc=' . $id, $list );

		$off = $this->html( array( 'dl_doc' => (string) $id ), array() );
		$this->assertStringContainsString( 'perfdocs-table', $off );
		$this->assertStringNotContainsString( 'dl_doc=', $off );
		$this->assertStringContainsString( 'perfdocs-table', $this->html( array( 'dl_doc' => 'abc' ) ) );
		$this->assertStringContainsString( 'perfdocs-table', $this->html( array( 'dl_doc' => (string) get_option( 'page_on_front', 999999 ) ) ) );
		$both = $this->html(
			array(
				'dl_doc' => (string) $id,
				'dl_cat' => '1',
			)
		);
		$this->assertStringContainsString( '<article', $both );
	}

	public function test_title_is_escaped() {
		$id = $this->ids['series_a_curves'];
		// wp_update_post would strip the tags (kses); a title can still hold them from other paths.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_title' => '<script>alert(1)</script>' ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		$html = $this->html( array( 'dl_doc' => (string) $id ) );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_view_budget_and_no_script() {
		wp_deregister_script( Embed::SCRIPT );
		wp_dequeue_script( Embed::SCRIPT );
		$_GET['dl_doc'] = (string) $this->ids['valves_spec_a'];
		$before         = $GLOBALS['wpdb']->num_queries;
		$html           = Embed::render_shortcode( array( 'detail' => 'true' ) );
		$queries        = $GLOBALS['wpdb']->num_queries - $before;
		unset( $_GET['dl_doc'] );
		$this->assertStringContainsString( '<article', $html );
		$this->assertLessThanOrEqual( 8, $queries );
		$this->assertFalse( wp_script_is( Embed::SCRIPT, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Library::STYLE, 'enqueued' ) );
	}
}
