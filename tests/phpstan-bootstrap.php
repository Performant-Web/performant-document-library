<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\DocumentLibrary
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-document-library/performant-document-library.php' );
require_once __DIR__ . '/phpstan-wp-cli-stubs.php';
