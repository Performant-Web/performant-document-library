<?php
/**
 * Covers the foot of Media → Document Library: "Keep documents and files when the plugin is deleted" (SPEC F6, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security, WordPress.DB -- the tests drive $_POST and read the options table on purpose.

use Performant\DocumentLibrary\Admin\DocumentEditor;
use Performant\DocumentLibrary\Admin\Screen;
use Performant\DocumentLibrary\DocumentType;
use WP_UnitTestCase;

/**
 * Each case drives the handler with $_POST set, as admin-post.php does.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'perfdocs_keep_data' );
		$_POST = array();
		$_GET  = array();
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'died ' . ( $args['response'] ?? 0 ) );
			}
		);
	}

	public function tear_down() {
		$_POST = array();
		$_GET  = array();
		delete_option( 'perfdocs_keep_data' );
		parent::tear_down();
	}

	public function test_saving_with_the_box_ticked_stores_one_and_keeps_the_option_out_of_autoload() {
		$_POST = array(
			'_wpnonce'  => wp_create_nonce( 'perfdocs_keep_data' ),
			'keep_data' => '1',
		);
		$where = Screen::save_keep_data();

		$this->assertSame( '1', get_option( 'perfdocs_keep_data' ) );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfdocs_keep_data' ) );
		$this->assertContains( $autoload, array( 'no', 'off' ), 'the option does not autoload' );
		$this->assertStringContainsString( 'page=performant-document-library', $where );
		$this->assertSame(
			array( 'Saved.' ),
			array_column( DocumentEditor::take_notices( 'screen' ), 'text' ),
			'the result is queued for our screen'
		);
	}

	public function test_saving_without_the_box_stores_zero() {
		update_option( 'perfdocs_keep_data', '1', false );
		$_POST = array( '_wpnonce' => wp_create_nonce( 'perfdocs_keep_data' ) );
		Screen::save_keep_data();

		$this->assertSame( '0', get_option( 'perfdocs_keep_data' ) );
	}

	public function test_nobody_else_gets_in_and_nothing_changes() {
		update_option( 'perfdocs_keep_data', '1', false );
		$cases = array(
			'subscriber'  => static function () {
				wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			},
			'logged out'  => static function () {
				wp_set_current_user( 0 );
			},
			'no nonce'    => static function () {
				unset( $_POST['_wpnonce'] );
			},
			'other nonce' => static function () {
				$_POST['_wpnonce'] = wp_create_nonce( 'perfdocs_bulk_add' );
			},
		);
		foreach ( $cases as $name => $setup ) {
			$_POST = array(
				'_wpnonce'  => wp_create_nonce( 'perfdocs_keep_data' ),
				'keep_data' => '0',
			);
			$setup();
			try {
				Screen::save_keep_data();
				$this->fail( $name . ' was let in' );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'died 403', $e->getMessage(), $name );
			}
			$this->assertSame( '1', get_option( 'perfdocs_keep_data' ), $name );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		}
	}

	public function test_the_logged_out_hook_answers_403() {
		Screen::init();
		$this->assertNotFalse( has_action( 'admin_post_perfdocs_keep_data' ) );
		$this->assertNotFalse( has_action( 'admin_post_nopriv_perfdocs_keep_data' ) );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'died 403' );
		Screen::refuse();
	}

	public function test_the_foot_shows_the_box_checked_only_when_the_option_is_one() {
		$foot = static function () {
			ob_start();
			Screen::render_foot();
			return (string) ob_get_clean();
		};

		$absent = $foot();
		$this->assertStringContainsString( 'When the plugin is deleted', $absent );
		$this->assertStringContainsString( 'Keep documents and files when the plugin is deleted', $absent );
		$this->assertStringContainsString( 'When this is off, deleting the plugin deletes every document and every uploaded file.', $absent );
		$this->assertStringContainsString( 'name="keep_data"', $absent );
		$this->assertStringContainsString( 'action="' . admin_url( 'admin-post.php' ) . '"', $absent );
		$this->assertStringNotContainsString( "checked='checked'", $absent );

		update_option( 'perfdocs_keep_data', '1', false );
		$this->assertStringContainsString( "checked='checked'", $foot() );

		update_option( 'perfdocs_keep_data', '0', false );
		$this->assertStringNotContainsString( "checked='checked'", $foot() );
	}

	/**
	 * The text of the Documents paragraph, as the screen prints it.
	 */
	private function documents_line(): string {
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->assertSame( 1, preg_match( '#<h2>Documents</h2><p>(.*?)</p>#s', $html, $m ), 'the Documents section is there' );
		return $m[1];
	}

	public function test_the_documents_line_adds_expired_only_for_published_documents_past_their_end_date() {
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		$published = $this->doc_with_status( 'publish' );
		update_post_meta( $published, DocumentType::META_EXPIRES, $yesterday );
		$draft = $this->doc_with_status( 'draft' );
		update_post_meta( $draft, DocumentType::META_EXPIRES, $yesterday );

		$this->assertStringEndsWith( ', 1 expired.', $this->documents_line(), 'the draft does not count' );
	}

	public function test_the_documents_line_has_no_expired_text_when_none_is_expired() {
		$this->doc_with_status( 'publish' );
		$this->assertStringNotContainsString( 'expired', $this->documents_line() );
	}

	private function doc_with_status( string $status ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
			)
		);
	}

	public function test_the_screen_prints_the_diagnostics_textarea_and_copy_button() {
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$text = \Performant\DocumentLibrary\Core\Diagnostics::text( \Performant\DocumentLibrary\Status::diagnostics() );
		$this->assertStringContainsString( '<h2>Copy diagnostics</h2>', $html );
		$this->assertStringContainsString( 'for="perfdocs-diagnostics"', $html );
		$this->assertStringContainsString( '>' . esc_textarea( $text ) . '</textarea>', $html );
		$this->assertStringContainsString( '>Copy</button>', $html );
	}
}
