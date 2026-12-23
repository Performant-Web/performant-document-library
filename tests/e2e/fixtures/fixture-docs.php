<?php
/**
 * Test-only (tests/e2e/utils/fixture.ts): print every document, trashed ones included, with its current
 * version row, as JSON. Run with `wp eval-file`.
 *
 * @package Performant\DocumentLibrary
 */

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Versions;

$perfdocs_out   = array();
$perfdocs_posts = get_posts(
	array(
		'post_type'      => DocumentType::POST_TYPE,
		'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
	)
);
foreach ( $perfdocs_posts as $perfdocs_post ) {
	$perfdocs_row   = Versions::current( $perfdocs_post->ID );
	$perfdocs_row   = is_object( $perfdocs_row ) && ! is_wp_error( $perfdocs_row ) ? (array) $perfdocs_row : null;
	$perfdocs_out[] = array(
		'id'      => $perfdocs_post->ID,
		'title'   => $perfdocs_post->post_title,
		'status'  => $perfdocs_post->post_status,
		'access'  => DocumentType::access( $perfdocs_post->ID ),
		'current' => $perfdocs_row ? array(
			'number'      => (int) $perfdocs_row['number'],
			'sha256'      => $perfdocs_row['sha256'],
			'stored_name' => $perfdocs_row['stored_name'],
			'file_name'   => $perfdocs_row['file_name'],
		) : null,
	);
}
echo wp_json_encode( $perfdocs_out );
