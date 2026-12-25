<?php
/**
 * Covers Expiry (SPEC F13).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Expiry;
use WP_UnitTestCase;

/**
 * The end-date rule.
 */
class ExpiryTest extends WP_UnitTestCase {

	private function doc( string $date ): int {
		$id = self::factory()->post->create( array( 'post_type' => DocumentType::POST_TYPE ) );
		if ( '' !== $date ) {
			update_post_meta( $id, DocumentType::META_EXPIRES, $date );
		}
		return $id;
	}

	public function test_clean() {
		$this->assertSame( '2027-01-31', Expiry::clean( '2027-01-31' ) );
		foreach ( array( '2026-02-30', 'tomorrow', '2027-13-01', '', array() ) as $bad ) {
			$this->assertSame( '', Expiry::clean( $bad ) );
		}
	}

	public function test_is_expired() {
		$this->assertTrue( Expiry::is_expired( $this->doc( wp_date( 'Y-m-d', strtotime( '-1 day' ) ) ) ) );
		$this->assertFalse( Expiry::is_expired( $this->doc( wp_date( 'Y-m-d' ) ) ) );
		$this->assertFalse( Expiry::is_expired( $this->doc( wp_date( 'Y-m-d', strtotime( '+1 day' ) ) ) ) );
		$this->assertFalse( Expiry::is_expired( $this->doc( '' ) ) );
	}

	public function test_today_follows_the_site_time_zone() {
		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		$this->assertSame( wp_date( 'Y-m-d' ), Expiry::today() );
		$this->assertSame( ( new \DateTime( 'now', new \DateTimeZone( 'Pacific/Kiritimati' ) ) )->format( 'Y-m-d' ), Expiry::today() );
	}

	public function test_meta_is_cleaned_and_managers_only() {
		$id = $this->doc( '' );
		update_post_meta( $id, DocumentType::META_EXPIRES, 'tomorrow' );
		$this->assertSame( '', get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $id, DocumentType::META_EXPIRES ) );
	}
}
