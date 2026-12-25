<?php
/**
 * Covers ExtraDetails (SPEC F14).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Front\LibraryTable;
use Performant\DocumentLibrary\Front\Library;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Plain text, limits and the stored form.
 */
class ExtraDetailsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		Versions::create_table();
	}

	public function tear_down() {
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	private function doc(): int {
		return self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
	}

	private function pair( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	public function test_tags_are_stripped_and_output_is_escaped() {
		$id = $this->doc();
		ExtraDetails::write( $id, array( $this->pair( '<b>x</b>', 'a<script>alert(1)</script> & b' ) ) );
		$this->assertSame( array( $this->pair( 'x', 'a & b' ) ), ExtraDetails::read( $id ) );
		$row = array(
			'details'     => ExtraDetails::read( $id ),
			'id'          => $id,
			'title'       => 't',
			'description' => '',
			'ext'         => 'pdf',
			'size'        => 0,
			'link'        => 'x',
			'categories'  => array(),
			'types'       => array(),
			'version'     => '',
			'date'        => '',
		);
		$this->assertStringContainsString( 'x: a &amp; b', LibraryTable::render( array( $row ), array( 'details' ), false, Library::labels() ) );
	}

	public function test_limits_and_duplicates() {
		$id = $this->doc();
		ExtraDetails::write( $id, array( $this->pair( str_repeat( 'n', 60 ), str_repeat( 'v', 300 ) ) ) );
		$read = ExtraDetails::read( $id );
		$this->assertSame( 40, mb_strlen( $read[0]['name'] ) );
		$this->assertSame( 200, mb_strlen( $read[0]['value'] ) );
		$rows = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$rows[] = $this->pair( "N$i", "V$i" );
		}
		ExtraDetails::write( $id, $rows );
		$this->assertSame( array( 'N1', 'N2', 'N3', 'N4', 'N5' ), array_column( ExtraDetails::read( $id ), 'name' ) );
		ExtraDetails::write( $id, array( $this->pair( 'Part', 'one' ), $this->pair( 'part', 'two' ) ) );
		$this->assertSame( array( $this->pair( 'Part', 'one' ) ), ExtraDetails::read( $id ) );
	}

	public function test_a_32_hex_value_is_kept_and_bad_json_reads_empty() {
		$id  = $this->doc();
		$hex = str_repeat( 'a1', 16 );
		ExtraDetails::write( $id, array( $this->pair( 'Hash', $hex ) ) );
		$this->assertSame( $hex, ExtraDetails::read( $id )[0]['value'] );
		update_post_meta( $id, DocumentType::META_EXTRA, wp_slash( '{not json' ) );
		$this->assertSame( array(), ExtraDetails::read( $id ) );
	}
}
