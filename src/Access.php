<?php
/**
 * Who may have a document: the one rule of F9's table (SPEC F9, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use WP_User;

/**
 * Reads WordPress's roles only; stores nothing about anyone.
 */
class Access {

	const SLUG = '/^[A-Za-z0-9_-]+$/';

	/**
	 * The chosen role slugs of a document: well-formed, in stored order, once each.
	 *
	 * @param int $doc_id Document ID.
	 * @return string[]
	 */
	public static function roles( int $doc_id ): array {
		$slugs = array();
		foreach ( (array) get_post_meta( $doc_id, DocumentType::META_ROLE, false ) as $slug ) {
			if ( is_string( $slug ) && 1 === preg_match( self::SLUG, $slug ) && ! in_array( $slug, $slugs, true ) ) {
				$slugs[] = $slug;
			}
		}
		return $slugs;
	}

	/**
	 * Every role of this site, then the stored slugs that no longer exist, as slug => label.
	 *
	 * @param string[] $stored Slugs stored on a document.
	 * @return array<string,string>
	 */
	public static function role_choices( array $stored = array() ): array {
		$choices = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$choices[ (string) $slug ] = translate_user_role( $name );
		}
		foreach ( $stored as $slug ) {
			if ( ! isset( $choices[ $slug ] ) ) {
				/* translators: %s: a role slug. */
				$choices[ $slug ] = sprintf( __( '%s (no longer exists)', 'performant-document-library' ), $slug );
			}
		}
		return $choices;
	}

	/**
	 * The posted role slugs worth keeping: well-formed, and a current role or one already stored.
	 *
	 * @param mixed    $posted Raw posted value.
	 * @param string[] $stored Slugs already stored on the document.
	 * @return string[]
	 */
	public static function clean_posted( $posted, array $stored = array() ): array {
		$kept = array();
		foreach ( is_array( $posted ) ? $posted : array() as $slug ) {
			$slug = is_string( $slug ) ? wp_unslash( $slug ) : '';
			if ( 1 === preg_match( self::SLUG, $slug ) && ( wp_roles()->is_role( $slug ) || in_array( $slug, $stored, true ) ) && ! in_array( $slug, $kept, true ) ) {
				$kept[] = $slug;
			}
		}
		return $kept;
	}

	/**
	 * Whether the user manages documents.
	 *
	 * @param WP_User|null $user The user, null when logged out.
	 */
	public static function is_manager( ?WP_User $user ): bool {
		return null !== $user && $user->has_cap( DocumentType::capability() );
	}

	/**
	 * F9's table, first match deciding.
	 *
	 * @param int          $doc_id Document ID.
	 * @param WP_User|null $user   The user, null when logged out.
	 */
	public static function allows( int $doc_id, ?WP_User $user ): bool {
		if ( self::is_manager( $user ) ) {
			return true;
		}
		$access = DocumentType::access( $doc_id );
		if ( null === $user ) {
			return 'public' === $access;
		}
		if ( 'roles' !== $access ) {
			return true;
		}
		// $user->roles are this site's roles, so a network user who is not a member here has none.
		foreach ( array_intersect( (array) $user->roles, self::roles( $doc_id ) ) as $role ) {
			if ( wp_roles()->is_role( $role ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The meta_query clause that lists only what the user may have: one nested clause, no added query.
	 *
	 * @param WP_User|null $user The user, null when logged out.
	 * @return array<int|string, mixed>
	 */
	public static function meta_clause( ?WP_User $user ): array {
		if ( null === $user ) {
			return array(
				'key'   => DocumentType::META_ACCESS,
				'value' => 'public',
			);
		}
		if ( self::is_manager( $user ) ) {
			return array();
		}
		$clause = array(
			'relation' => 'OR',
			array(
				'key'     => DocumentType::META_ACCESS,
				'compare' => 'NOT EXISTS',
			),
			array( // Anything stored that is not `roles` reads as public or members (DocumentType::access()).
				'key'     => DocumentType::META_ACCESS,
				'value'   => 'roles',
				'compare' => '!=',
			),
		);
		$roles  = array_values( array_filter( $user->roles, static fn( string $r ): bool => 1 === preg_match( self::SLUG, $r ) ) );
		if ( $roles ) {
			$clause[] = array(
				'relation' => 'AND',
				array(
					'key'   => DocumentType::META_ACCESS,
					'value' => 'roles',
				),
				array(
					'key'     => DocumentType::META_ROLE,
					'value'   => $roles,
					'compare' => 'IN',
				),
			);
		}
		return $clause;
	}
}
