<?php
/**
 * Covers DocumentType (SPEC F1, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
use WP_UnitTestCase;

/**
 * Post type, taxonomies, caps, access, description, restore and the cap.
 */
class DocumentTypeTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		DocumentType::init();
		DocumentType::register();
	}

	private function doc( array $args = array() ): int {
		return self::factory()->post->create( $args + array( 'post_type' => DocumentType::POST_TYPE ) );
	}

	public function test_post_type_is_private() {
		$o = get_post_type_object( DocumentType::POST_TYPE );
		$this->assertFalse( $o->public );
		$this->assertFalse( $o->publicly_queryable );
		$this->assertFalse( $o->show_in_menu );
		$this->assertFalse( $o->show_in_rest );
		$this->assertTrue( $o->show_ui );
		$this->assertSame( array( 'title' ), array_keys( array_filter( get_all_post_type_supports( DocumentType::POST_TYPE ) ) ) );
	}

	public function test_taxonomies() {
		$this->assertTrue( is_taxonomy_hierarchical( DocumentType::CATEGORY ) );
		$this->assertFalse( is_taxonomy_hierarchical( DocumentType::TYPE ) );
		$this->assertFalse( get_taxonomy( DocumentType::TYPE )->public );
	}

	public function test_capabilities() {
		$id = $this->doc();
		foreach ( array(
			'subscriber'    => false,
			'editor'        => false,
			'administrator' => true,
		) as $role => $can ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( $can, current_user_can( 'edit_post', $id ), $role );
			$this->assertSame( $can, current_user_can( 'delete_post', $id ), $role );
			$this->assertSame( $can, current_user_can( 'publish_posts' ) && current_user_can( get_post_type_object( DocumentType::POST_TYPE )->cap->publish_posts ), $role );
		}
	}

	public function test_capability_filter() {
		add_filter( 'perfdocs_capability', static fn() => 'edit_pages' );
		DocumentType::register();
		$id = $this->doc();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( current_user_can( 'edit_post', $id ) );
	}

	public function test_access_defaults_to_public_on_creation() {
		$id = $this->doc();
		$this->assertSame( 'public', get_post_meta( $id, DocumentType::META_ACCESS, true ) );
	}

	public function test_access_reads_members_unless_exactly_public() {
		$id = $this->doc();
		delete_post_meta( $id, DocumentType::META_ACCESS );
		$this->assertSame( 'members', DocumentType::access( $id ) );
		foreach ( array( 'members', 'Public', 'public ' ) as $v ) {
			update_post_meta( $id, DocumentType::META_ACCESS, $v );
			$this->assertSame( 'members', DocumentType::access( $id ), $v );
		}
		update_post_meta( $id, DocumentType::META_ACCESS, 'public' );
		$this->assertSame( 'public', DocumentType::access( $id ) );
	}

	public function test_description_is_stripped_and_cut() {
		$id = $this->doc( array( 'post_content' => '<b>' . str_repeat( 'a', 1200 ) . '</b>' ) );
		$c  = get_post( $id )->post_content;
		$this->assertSame( 1000, mb_strlen( $c ) );
		$this->assertStringNotContainsString( '<', $c );
	}

	public function test_untrash_restores_status() {
		$id = $this->doc( array( 'post_status' => 'publish' ) );
		wp_trash_post( $id );
		wp_untrash_post( $id );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_count_and_cap() {
		$this->doc( array( 'post_status' => 'draft' ) );
		$t = $this->doc( array( 'post_status' => 'publish' ) );
		wp_trash_post( $t );
		$this->doc( array( 'post_status' => 'auto-draft' ) );
		$this->assertSame( 2, DocumentType::count_documents() );
		add_filter( 'perfdocs_max_documents', static fn() => 0 );
		$this->assertSame( 1, DocumentType::max_documents() );
		$this->assertTrue( DocumentType::at_cap() );
	}
}
