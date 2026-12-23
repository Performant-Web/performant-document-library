<?php
/**
 * The parts of WP-CLI that Cli uses, for PHPStan only (WP-CLI isn't installed here).
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable

namespace {
	if ( ! class_exists( 'WP_CLI' ) ) {
		class WP_CLI {
			/** @param string|callable|object $callable */
			public static function add_command( string $name, $callable ): bool { return true; }
			public static function log( string $message ): void {}
			public static function warning( string $message ): void {}
			/** @return never */
			public static function halt( int $code ) { exit( $code ); }
		}
	}
}

namespace WP_CLI\Utils {
	if ( ! function_exists( 'WP_CLI\Utils\format_items' ) ) {
		/**
		 * @param array<int,array<string,mixed>> $items
		 * @param string[]|string                $fields
		 */
		function format_items( string $format, array $items, $fields ): void {}
	}
}
