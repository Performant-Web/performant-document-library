<?php
/**
 * Plugin entry point.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::init();
		Jobs::init();
		DocumentType::init();
		Documents::init();
		Front\Embed::init();
		Front\Detail::init();
		Rest::init();
		add_action( 'init', array( Front\Download::class, 'handle' ), 20 );
		add_action( 'init', array( Front\ZipDownload::class, 'handle' ), 20 );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			Cli::register();
		}
		if ( is_admin() ) {
			Admin\Screen::init();
			add_filter( 'debug_information', array( DiagnosticFields::class, 'site_health' ) );
			( new Admin\DocumentEditor() )->register();
			( new Admin\BulkAdd() )->register();
			( new Admin\MediaImport() )->register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfdocs_loaded' );
	}
}
