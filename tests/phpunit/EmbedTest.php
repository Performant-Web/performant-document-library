<?php
/**
 * Covers Front\Embed (SPEC F5): the block, both shortcodes and the enqueue rule.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * The library on a page.
 */
class EmbedTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		wp_set_current_user( 0 );
		wp_dequeue_style( 'perfdocs-library' );
		wp_deregister_style( 'perfdocs-library' );
	}

	public function tear_down() {
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	public function test_block_with_a_category() {
		perfdocs_fixture_small();
		$html = do_blocks( '<!-- wp:performant/document-library {"categories":"Valves"} /-->' );
		$this->assertSame( 3, substr_count( $html, '<tr>' ) - 1 );
		$this->assertStringContainsString( '>Valves<', $html );
		$this->assertStringNotContainsString( '>Pumps<', $html );
	}

	public function test_shortcode_columns() {
		perfdocs_fixture_small();
		$html = do_shortcode( '[performant_document_library columns="file,date"]' );
		preg_match_all( '#<th scope="col">(.*?)</th>#', $html, $found );
		$this->assertSame( array( 'Title', 'File', 'Date' ), array_slice( $found[1], 0, 3 ) );
		$this->assertStringContainsString( 'Download', $html );
		$this->assertStringNotContainsString( '>Type<', $html );
	}

	public function test_layout_settings_pass_through() {
		perfdocs_fixture_small();
		$short = do_shortcode( '[performant_document_library layout="grid" grid_columns="2" card="file,date"]' );
		$block = do_blocks( '<!-- wp:performant/document-library {"layout":"grid","grid_columns":2,"card":"file,date"} /-->' );
		foreach ( array( $short, $block ) as $html ) {
			$this->assertStringContainsString( 'perfdocs-cols-2', $html );
			$this->assertSame( 8, substr_count( $html, '<li class="perfdocs-card">' ) );
			$this->assertStringContainsString( 'perfdocs-card__file', $html );
			$this->assertStringNotContainsString( 'perfdocs-card__description', $html );
		}
	}

	public function test_per_page_choice_passes_through() {
		perfdocs_fixture_small();
		$this->assertStringContainsString( 'name="dl_per"', do_shortcode( '[performant_document_library per_page_choice="1"]' ) );
		$this->assertStringContainsString( 'name="dl_per"', do_blocks( '<!-- wp:performant/document-library {"per_page_choice":true} /-->' ) );
		$this->assertStringNotContainsString( 'dl_per', do_shortcode( '[performant_document_library]' ) );
	}

	public function test_per_page_is_capped() {
		perfdocs_fixture_large( 120 );
		$html = do_shortcode( '[performant_document_library per_page="500"]' );
		$this->assertSame( 100, substr_count( $html, '<tr>' ) - 1 );
	}

	public function test_document_link() {
		$ids  = perfdocs_fixture_small();
		$html = do_shortcode( '[performant_document id="' . $ids['valves_manual'] . '"]' );
		$this->assertSame( 1, substr_count( $html, '<a ' ) );
		$this->assertStringContainsString( 'perfdocs_doc=' . $ids['valves_manual'], $html );
		$this->assertMatchesRegularExpression( '/>Valve manual \(PDF, /', $html );
		$custom = do_shortcode( '[performant_document id="' . $ids['valves_manual'] . '" text="Datasheet"]' );
		$this->assertStringContainsString( '>Datasheet</a>', $custom );
	}

	public function test_document_link_not_listed() {
		$ids = perfdocs_fixture_small();
		$this->assertSame( '', do_shortcode( '[performant_document id="' . $ids['members_doc'] . '"]' ) );
		$this->assertSame( '', do_shortcode( '[performant_document id="' . $ids['draft_1'] . '"]' ) );
		$this->assertSame( '', do_shortcode( '[performant_document id="abc"]' ) );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertNotSame( '', do_shortcode( '[performant_document id="' . $ids['members_doc'] . '"]' ) );
	}

	public function test_expired_document_link_is_hidden_except_for_administrators() {
		perfdocs_fixture_small();
		$doc = perfdocs_fixture_document( 'Expiring sheet', 'publish', 'public', '2026-02-01' );
		perfdocs_fixture_version( $doc, dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', 'expiring.pdf', '2026-02-01' );
		update_post_meta( $doc, DocumentType::META_EXPIRES, wp_date( 'Y-m-d', strtotime( '-1 day' ) ) );
		$code = '[performant_document id="' . $doc . '"]';

		$this->assertSame( '', do_shortcode( $code ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( '', do_shortcode( $code ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 1, substr_count( do_shortcode( $code ), '<a href=' ) );

		update_post_meta( $doc, DocumentType::META_EXPIRES, wp_date( 'Y-m-d' ) );
		wp_set_current_user( 0 );
		$this->assertSame( 1, substr_count( do_shortcode( $code ), '<a href=' ) );
	}

	public function test_style_only_when_rendered() {
		perfdocs_fixture_small();
		$this->assertFalse( wp_style_is( 'perfdocs-library', 'registered' ) );
		do_shortcode( '[performant_document id="1"]' );
		do_blocks( '<p>Just a post.</p>' );
		do_shortcode( 'Just a post.' );
		$this->assertFalse( wp_style_is( 'perfdocs-library', 'registered' ) );
		do_shortcode( '[performant_document_library]' );
		$this->assertTrue( wp_style_is( 'perfdocs-library', 'enqueued' ) );
	}

	public function test_one_document_shortcode_follows_chosen_roles() {
		perfdocs_fixture_small();
		$doc = perfdocs_fixture_document( 'Editors only sheet', 'publish', 'roles', '2026-02-01' );
		add_post_meta( $doc, DocumentType::META_ROLE, 'editor' );
		perfdocs_fixture_version( $doc, dirname( __DIR__ ) . '/fixtures/documents/files/AB-1234-datasheet.pdf', 'editors.pdf', '2026-02-01' );
		$code = '[performant_document id="' . $doc . '"]';
		$this->assertSame( '', do_shortcode( $code ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( '', do_shortcode( $code ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 1, substr_count( do_shortcode( $code ), '<a href=' ) );
	}
}
