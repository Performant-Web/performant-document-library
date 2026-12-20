<?php
/**
 * Plugin Name:       Performant Document Library
 * Description:       A document library for spec sheets and manuals: searchable, with versions, and one link per document that always serves the latest file.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-document-library
 *
 * @package Performant\DocumentLibrary
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFDOCS_VERSION', '0.1.0' );
define( 'PERFDOCS_FILE', __FILE__ );
define( 'PERFDOCS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\DocumentLibrary\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\DocumentLibrary\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\DocumentLibrary\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\DocumentLibrary\Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( Performant\DocumentLibrary\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\DocumentLibrary\Lifecycle::class, 'deactivate' ) );
