<?php
/**
 * Covers Access (SPEC F9): the five rows of the table, against each stored access value.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\DocumentType;
use WP_UnitTestCase;
use WP_User;

/**
 * Who may have a document.
 */
class AccessTest extends WP_UnitTestCase {

	public function tear_down() {
		if ( ! wp_roles()->is_role( 'editor' ) ) {
			populate_roles();
		}
		remove_role( 'perfdocs_gone' );
		parent::tear_down();
	}

	private function doc( string $access, array $roles = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $id, DocumentType::META_ACCESS, $access );
		foreach ( $roles as $role ) {
			add_post_meta( $id, DocumentType::META_ROLE, $role );
		}
		return $id;
	}

	private function user( string $role ): ?WP_User {
		return 'none' === $role ? null : get_user_by( 'id', self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * F9's table: who, the stored roles, then the answer for public, members and roles.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function rows(): array {
		return array(
			'administrator'       => array( 'administrator', array( 'editor' ), array( true, true, true ) ),
			'logged out'          => array( 'none', array( 'editor' ), array( true, false, false ) ),
			'editor, editor kept' => array( 'editor', array( 'editor' ), array( true, true, true ) ),
			'subscriber'          => array( 'subscriber', array( 'editor' ), array( true, true, false ) ),
			'no role stored'      => array( 'editor', array(), array( true, true, false ) ),
		);
	}

	/**
	 * Each row against each access value.
	 *
	 * @dataProvider rows
	 *
	 * @param string $who      Role of the requester, or none.
	 * @param array  $roles    Stored role slugs.
	 * @param array  $expected Answers for public, members, roles.
	 */
	public function test_table( string $who, array $roles, array $expected ) {
		$user = $this->user( $who );
		foreach ( array( 'public', 'members', 'roles' ) as $i => $access ) {
			$this->assertSame( $expected[ $i ], Access::allows( $this->doc( $access, $roles ), $user ), $access );
		}
	}

	public function test_a_removed_role_no_longer_counts() {
		add_role( 'perfdocs_gone', 'Gone', array( 'read' => true ) );
		$user = $this->user( 'perfdocs_gone' );
		$doc  = $this->doc( 'roles', array( 'perfdocs_gone' ) );
		$this->assertTrue( Access::allows( $doc, $user ) );
		remove_role( 'perfdocs_gone' );
		$this->assertFalse( Access::allows( $doc, get_user_by( 'id', $user->ID ) ) );
		$this->assertTrue( Access::allows( $doc, $this->user( 'administrator' ) ) );
	}

	public function test_a_network_user_who_is_not_a_member_has_no_roles() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$user = $this->user( 'editor' );
		$doc  = $this->doc( 'roles', array( 'editor' ) );
		remove_user_from_blog( $user->ID, get_current_blog_id() );
		$user = new WP_User( $user->ID );
		$this->assertFalse( Access::allows( $doc, $user ) );
		$this->assertTrue( Access::allows( $this->doc( 'members' ), $user ) );
	}

	public function test_roles_keeps_good_slugs_in_order_once() {
		$doc = $this->doc( 'roles', array( 'editor', 'bad slug!', 'author', 'editor' ) );
		$this->assertSame( array( 'editor', 'author' ), Access::roles( $doc ) );
	}

	public function test_stored_values() {
		$this->assertSame( 'roles', DocumentType::access( $this->doc( 'roles' ) ) );
		$this->assertSame( 'members', DocumentType::access( $this->doc( 'Roles' ) ) );
		$this->assertSame( 'members', DocumentType::access( $this->doc( 'weird' ) ) );
		$this->assertSame( 'public', DocumentType::access( $this->doc( 'public' ) ) );
		$this->assertSame( 'roles', sanitize_meta( DocumentType::META_ACCESS, 'roles', 'post', DocumentType::POST_TYPE ) );
		$this->assertSame( 'members', sanitize_meta( DocumentType::META_ACCESS, 'other', 'post', DocumentType::POST_TYPE ) );
		$this->assertSame( 'shop_manager', sanitize_meta( DocumentType::META_ROLE, 'shop_manager', 'post', DocumentType::POST_TYPE ) );
		$this->assertSame( '', sanitize_meta( DocumentType::META_ROLE, 'bad slug!', 'post', DocumentType::POST_TYPE ) );
	}

	public function test_meta_clause() {
		$this->assertSame(
			array(
				'key'   => DocumentType::META_ACCESS,
				'value' => 'public',
			),
			Access::meta_clause( null )
		);
		$this->assertSame( array(), Access::meta_clause( $this->user( 'administrator' ) ) );
		$this->assertCount( 4, Access::meta_clause( $this->user( 'editor' ) ) );
	}
}
