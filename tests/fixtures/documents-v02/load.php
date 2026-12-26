<?php
/**
 * The v0.2 fixture (SPEC §12): a helper on top of the small fixture, loaded after it.
 *
 * Required by PHPUnit tests; in the dev site: `wp eval-file wp-content/plugins/performant-document-library/tests/fixtures/documents-v02/load.php v02`.
 * Every date comes from wp_date() at load time, so no test depends on the clock. tests/ never ships (.distignore).
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- fixtures work on real files on purpose.

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\ExtraDetails;

require_once dirname( __DIR__ ) . '/documents/load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) {
	require_once ABSPATH . 'wp-admin/includes/ms.php';
}

/**
 * The fixed logins of the three users: role => [ login, password ].
 *
 * @return array<string, array{0: string, 1: string}>
 */
function perfdocs_fixture_v02_users(): array {
	return array(
		'subscriber'    => array( 'perfdocs-leak-subscriber', 'perfdocs-leak-Subscriber-1!' ),
		'editor'        => array( 'perfdocs-v02-editor', 'perfdocs-v02-Editor-1!' ),
		'administrator' => array( 'perfdocs-v02-administrator', 'perfdocs-v02-Admin-1!' ),
	);
}

/**
 * Delete a user for good (on a network, from the network too).
 *
 * @param int $user_id User ID.
 */
function perfdocs_fixture_v02_delete_user( int $user_id ): void {
	if ( is_multisite() ) {
		wpmu_delete_user( $user_id );
	} else {
		wp_delete_user( $user_id );
	}
}

/**
 * The file titles of the Media Library attachments this fixture makes (the escaped one is not a file).
 */
const PERFDOCS_FIXTURE_V02_ATTACHMENTS = 'perfdocs-v02-attachment';

/**
 * One Media Library attachment holding a small real file in the uploads folder.
 *
 * @param string $name File name.
 * @param string $mime MIME type.
 * @param string $body File content.
 */
function perfdocs_fixture_v02_attachment( string $name, string $mime, string $body ): int {
	$uploads = wp_upload_dir();
	wp_mkdir_p( $uploads['path'] );
	$file = trailingslashit( $uploads['path'] ) . wp_unique_filename( $uploads['path'], $name );
	file_put_contents( $file, $body );
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
			'post_status'    => 'inherit',
			'post_excerpt'   => PERFDOCS_FIXTURE_V02_ATTACHMENTS,
		),
		$file
	);
	return (int) $id;
}

/**
 * Make the v0.2 documents, attachments and users on top of the small fixture.
 *
 * @return array<string, int> IDs by short name.
 */
function perfdocs_fixture_v02(): array {
	$valves    = perfdocs_fixture_term( 'Valves', DocumentType::CATEGORY );
	$today     = wp_date( 'Y-m-d' );
	$yesterday = wp_date( 'Y-m-d', strtotime( $today . ' -1 day' ) );
	$tomorrow  = wp_date( 'Y-m-d', strtotime( $today . ' +1 day' ) );
	$ids       = array();

	$roles = perfdocs_fixture_document( 'Valve editors sheet', 'publish', 'roles', $today );
	add_post_meta( $roles, DocumentType::META_ROLE, 'editor' );
	perfdocs_fixture_version( $roles, __DIR__ . '/../documents/files/valve-manual.pdf', 'editors-valve-sheet.pdf', $today );
	wp_set_object_terms( $roles, array( $valves ), DocumentType::CATEGORY );
	$ids['roles_doc'] = $roles;

	$ended = perfdocs_fixture_document( 'Ended price list', 'publish', 'public', $today );
	perfdocs_fixture_version( $ended, __DIR__ . '/../documents/files/valve-spec-b.pdf', 'ended-price-list.pdf', $today );
	update_post_meta( $ended, DocumentType::META_EXPIRES, $yesterday );
	$ids['ended_yesterday'] = $ended;

	$ending = perfdocs_fixture_document( 'Ending soon sheet', 'publish', 'public', $today );
	perfdocs_fixture_version( $ending, __DIR__ . '/../documents/files/datasheet-v1.pdf', 'ending-soon-sheet.pdf', $today );
	update_post_meta( $ending, DocumentType::META_EXPIRES, $tomorrow );
	ExtraDetails::write(
		$ending,
		array(
			array(
				'name'  => 'Part number',
				'value' => 'AB-1234',
			),
			array(
				'name'  => 'Pressure',
				'value' => '10 bar',
			),
		)
	);
	$ids['ends_tomorrow'] = $ending;

	$ids['attachment_pdf']  = perfdocs_fixture_v02_attachment( 'perfdocs-v02-media.pdf', 'application/pdf', "%PDF-1.4\n%perfdocs\n" );
	$ids['attachment_docx'] = perfdocs_fixture_v02_attachment( 'perfdocs-v02-media.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'PK perfdocs docx' );
	$ids['attachment_svg']  = perfdocs_fixture_v02_attachment( 'perfdocs-v02-media.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>' );
	// A file outside the uploads folder: only the meta says so; no file is written there.
	$outside = wp_insert_attachment(
		array(
			'post_mime_type' => 'application/pdf',
			'post_title'     => 'perfdocs-v02-outside',
			'post_status'    => 'inherit',
			'post_excerpt'   => PERFDOCS_FIXTURE_V02_ATTACHMENTS,
		)
	);
	update_post_meta( (int) $outside, '_wp_attached_file', '../../perfdocs-v02-outside.pdf' );
	$ids['attachment_outside'] = (int) $outside;

	foreach ( perfdocs_fixture_v02_users() as $role => $login ) {
		$user = get_user_by( 'login', $login[0] );
		if ( $user ) {
			perfdocs_fixture_v02_delete_user( $user->ID );
		}
		$made = wp_insert_user(
			array(
				'user_login' => $login[0],
				'user_pass'  => $login[1],
				'user_email' => $login[0] . '@example.test',
				'role'       => $role,
			)
		);
		$ids[ 'user_' . $role ] = is_int( $made ) ? $made : 0;
	}
	return $ids;
}

/**
 * Remove what perfdocs_fixture_v02() made besides documents (perfdocs_fixture_clear() removes those).
 */
function perfdocs_fixture_v02_clear(): void {
	perfdocs_fixture_clear();
	$attachments = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			's'              => '',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $attachments as $id ) {
		if ( PERFDOCS_FIXTURE_V02_ATTACHMENTS === get_post_field( 'post_excerpt', (int) $id ) ) {
			wp_delete_attachment( (int) $id, true );
		}
	}
	foreach ( perfdocs_fixture_v02_users() as $login ) {
		$user = get_user_by( 'login', $login[0] );
		if ( $user ) {
			perfdocs_fixture_v02_delete_user( $user->ID );
		}
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI && isset( $args[0] ) && 'v02' === $args[0] ) {
	perfdocs_fixture_v02();
}
