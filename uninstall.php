<?php
/**
 * Uninstall: Lifecycle::uninstall() deletes the library on each site, unless that site keeps its data (SPEC §14).
 *
 * @package Performant\DocumentLibrary
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// On a PHP or WordPress too old to run the plugin, its code can't load: leave everything as it is.
if ( ! Performant\DocumentLibrary\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\DocumentLibrary\Autoloader::register( __DIR__ . '/src' );

Performant\DocumentLibrary\Lifecycle::uninstall();
