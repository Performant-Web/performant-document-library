<?php
/**
 * Test-only: the document limit, read from the option perfdocs_accuracy_limit (tests/e2e/accuracy.spec.ts).
 * Copied into mu-plugins by the spec and removed after it; without the option it changes nothing.
 *
 * @package Performant\DocumentLibrary
 */

add_filter(
	'perfdocs_max_documents',
	static function ( $max ) {
		$limit = (int) get_option( 'perfdocs_accuracy_limit', 0 );
		return $limit > 0 ? $limit : $max;
	}
);
