<?php
/**
 * Covers which WP-CLI commands the plugin registers (SPEC F6).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Cli;
use WP_UnitTestCase;

require_once __DIR__ . '/wp-cli-recorder.php';

/**
 * Covers the command names registered with WP-CLI.
 */
class CliRegistrationTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		\WP_CLI::$commands = array();
	}

	public function test_registers_exactly_the_spec_f6_commands() {
		Cli::register();

		$names = \WP_CLI::$commands;
		sort( $names );
		$this->assertSame(
			array(
				'performant-docs add',
				'performant-docs add-version',
				'performant-docs expiry',
				'performant-docs import',
				'performant-docs import-media',
				'performant-docs list',
				'performant-docs protection',
				'performant-docs verify',
			),
			$names
		);
	}
}
