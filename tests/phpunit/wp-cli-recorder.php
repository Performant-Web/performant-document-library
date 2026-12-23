<?php
/**
 * A stand-in for WP-CLI's add_command(), which isn't installed in the test suite. It records the names.
 *
 * @package Performant\DocumentLibrary
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- WP-CLI's own class name, which Cli calls.
	/**
	 * Records the commands the plugin adds.
	 */
	class WP_CLI {
		/**
		 * The names passed to add_command(), in order.
		 *
		 * @var string[]
		 */
		public static array $commands = array();

		/**
		 * Records a command name, as WP-CLI would register it.
		 *
		 * @param string $name     The command's name, with its parent.
		 * @param mixed  $implementation The command's class, function or callable.
		 */
		// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Only the name matters to these tests.
		public static function add_command( string $name, $implementation ): bool {
			self::$commands[] = $name;
			return true;
		}
		// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
	}
	// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
}
