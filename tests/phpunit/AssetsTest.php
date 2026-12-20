<?php
/**
 * Holds the front-end assets to the SPEC §10 budget: 3 KB or less, gzipped.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use WP_UnitTestCase;

/**
 * The library's JavaScript and CSS size budget.
 */
class AssetsTest extends WP_UnitTestCase {

	/**
	 * The budget in bytes: 3 KB = 3 × 1,024, measured gzipped at level 6 (gzip's default).
	 */
	const BUDGET = 3072;

	/**
	 * Each file the front end loads on the library's screen.
	 *
	 * @return array<string, array{string}>
	 */
	public function asset_provider(): array {
		return array(
			'library.js'  => array( 'assets/library.js' ),
			'library.css' => array( 'assets/library.css' ),
		);
	}

	/**
	 * Each asset is present and within the gzipped budget.
	 *
	 * @dataProvider asset_provider
	 * @param string $relative Path under the plugin directory.
	 */
	public function test_asset_within_budget( string $relative ) {
		$path = PERFDOCS_DIR . '/' . $relative;
		$this->assertFileExists( $path, "{$relative} is missing; the library needs it." );

		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$gzipped  = gzencode( $contents, 6 );
		$this->assertIsString( $gzipped );

		$this->assertLessThanOrEqual(
			self::BUDGET,
			strlen( $gzipped ),
			sprintf( '%s is %d bytes gzipped; the SPEC §10 budget is %d.', $relative, strlen( $gzipped ), self::BUDGET )
		);
	}
}
