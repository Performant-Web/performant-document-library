<?php
/**
 * Covers Copy diagnostics and the Site Health section (SPEC F6, CORE C8).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Core\Diagnostics;
use Performant\DocumentLibrary\DiagnosticFields;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/documents/load.php';

/**
 * The block holds counts and versions, never titles, file names or stored names.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
		delete_option( Status::OPTION );
		perfdocs_fixture_small();
	}

	public function tear_down() {
		remove_all_filters( 'query' );
		perfdocs_fixture_clear();
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	public function test_the_fields_hold_the_fixtures_counts_in_order() {
		$fields = Status::diagnostics();
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT state, COUNT(*) AS n FROM ' . Versions::table() . ' GROUP BY state' ); // phpcs:ignore WordPress.DB
		$by   = array_column( $rows, 'n', 'state' );

		$this->assertSame( '9 published, 2 draft, 1 trashed', $fields['Documents'] );
		$this->assertSame( '10 Everyone, 1 Logged-in users only, 0 Chosen roles', $fields['Access'] );
		$this->assertSame( sprintf( '%d current, %d superseded, %d removed', $by['current'] ?? 0, $by['superseded'] ?? 0, $by['removed'] ?? 0 ), $fields['Versions'] );
		$this->assertSame( 'performant-document-library/ writable', $fields['Store'] );
		$this->assertSame( 'loaded', $fields['fileinfo'] );
		$this->assertSame( 'documents 2000, kept versions per document 20, version numbers 200', $fields['Caps'] );
		$this->assertSame( 'unchecked', $fields['Folder protection'] );

		$order = array( 'WordPress', 'PHP', 'Database', 'Web server', 'Site', 'Multisite', 'Plugin version', 'Keep data', 'Schema version', 'Active plugins', 'Theme', 'Job runner', 'Next clean-up', 'Documents', 'Access', 'Documents with an end date', 'Expired documents', 'Versions', 'Kept files size', 'Store', 'Folder protection', 'Missing files', 'Upload limit', 'Zip limit', 'max_file_uploads', 'fileinfo', 'Caps', 'Status', 'Recent events' );
		$this->assertSame( $order, array_keys( $fields ) );
	}

	public function test_the_zip_limit_line() {
		$this->assertSame( '500 MB', Status::diagnostics()['Zip limit'] );
		add_filter( 'perfdocs_zip_max_bytes', static fn() => 10 );
		$this->assertSame( '1 MB', Status::diagnostics()['Zip limit'] );
		remove_all_filters( 'perfdocs_zip_max_bytes' );
	}

	public function test_end_date_and_roles_lines_count() {
		$ids = get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => 2,
				'fields'      => 'ids',
			)
		);
		// The registered meta's sanitizer does not know `roles` yet, so write the row directly.
		// phpcs:disable WordPress.DB
		$GLOBALS['wpdb']->update(
			$GLOBALS['wpdb']->postmeta,
			array( 'meta_value' => 'roles' ),
			array(
				'post_id'  => $ids[0],
				'meta_key' => DocumentType::META_ACCESS,
			)
		);
		// phpcs:enable WordPress.DB
		update_post_meta( $ids[0], DocumentType::META_EXPIRES, '2000-01-01' );
		update_post_meta( $ids[1], DocumentType::META_EXPIRES, '2999-01-01' );
		$fields = Status::diagnostics();
		$this->assertStringEndsWith( '1 Chosen roles', $fields['Access'] );
		$this->assertSame( '2', $fields['Documents with an end date'] );
		$this->assertSame( '1', $fields['Expired documents'] );
	}

	public function test_the_text_names_no_document_file_or_path() {
		$text = Diagnostics::text( Status::diagnostics() );
		global $wpdb;
		$this->assertStringContainsString( 'Documents: 9 published', $text );
		$this->assertStringNotContainsString( 'Series A pump datasheet', $text );
		$this->assertStringNotContainsString( 'Valve manual', $text );
		$this->assertStringNotContainsString( 'AB-1234-datasheet.pdf', $text );
		$this->assertStringNotContainsString( untrailingslashit( ABSPATH ), $text );
		$this->assertStringNotContainsString( home_url( '/' ) . 'x', $text );
		$this->assertDoesNotMatchRegularExpression( '/[0-9a-f]{32}/i', $text );
		foreach ( $wpdb->get_col( 'SELECT stored_name FROM ' . Versions::table() ) as $name ) { // phpcs:ignore WordPress.DB
			$this->assertStringNotContainsString( (string) $name, $text );
		}
		$this->assertSame( 1, preg_match( '#^Site: https?://[^/\s]+$#m', $text ) );
	}

	public function test_a_failed_versions_read_says_so() {
		add_filter(
			'query',
			static fn( $sql ) => false !== strpos( $sql, 'GROUP BY state' ) ? 'SELECT broken FROM nowhere_perfdocs' : $sql
		);
		$fields = Status::diagnostics();
		$this->assertSame( "can't be read", $fields['Versions'] );
		$this->assertNotSame( '0', $fields['Versions'] );
		$this->assertSame( "can't be read", $fields['Kept files size'] );
	}

	public function test_site_health_has_the_same_values() {
		set_current_screen( 'dashboard' );
		if ( ! has_filter( 'debug_information', array( DiagnosticFields::class, 'site_health' ) ) ) {
			add_filter( 'debug_information', array( DiagnosticFields::class, 'site_health' ) ); // Plugin::boot() hooks it only in the admin, and the suite boots outside it.
		}
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own hook.
		$this->assertArrayHasKey( 'performant-document-library', $info );
		$section = $info['performant-document-library'];
		$this->assertSame( 'Document Library', $section['label'] );
		$values = array_map( static fn( array $f ): string => $f['value'], $section['fields'] );
		$this->assertSame( Status::diagnostics(), $values );
		$this->assertFalse( $section['fields']['Versions']['private'] );
	}
}
