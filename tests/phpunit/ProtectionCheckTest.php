<?php
/**
 * Covers ProtectionCheck and its screen section (SPEC F6 Folder protection).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

use Performant\DocumentLibrary\Admin\Screen;
use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\ProtectionCheck;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * The three results, the unwritable store, the handler's refusals and the rule.
 */
class ProtectionCheckTest extends WP_UnitTestCase {

	/**
	 * Requests the filter saw.
	 *
	 * @var array<int, array{url: string, args: array}>
	 */
	private array $requests = array();

	/**
	 * What the filter answers.
	 *
	 * @var callable
	 */
	private $answer;

	public function set_up() {
		parent::set_up();
		delete_option( Status::OPTION );
		Events::clear();
		$this->requests = array();
		$this->answer   = static fn() => new WP_Error( 'http_request_failed', 'Operation timed out' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return ( $this->answer )( $url );
			},
			10,
			3
		);
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'died ' . (int) ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
		);
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	private function answer_with( int $code, ?string $body = null ): void {
		$this->answer = static function ( $url ) use ( $code, $body ) {
			$name = basename( $url );
			$file = Store::dir() . '/' . $name;
			return array(
				'response' => array(
					'code'    => $code,
					'message' => '',
				),
				'body'     => $body ?? (string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions
				'headers'  => array(),
				'cookies'  => array(),
			);
		};
	}

	private function assert_stored_and_logged( string $state, int $status ): void {
		$stored = Status::state();
		$this->assertSame( $state, $stored['protection'] );
		$this->assertGreaterThan( 0, $stored['protection_checked'] );
		$events = Events::recent( 5 );
		$this->assertCount( 1, $events );
		$this->assertSame( 'protection_check', $events[0]['type'] );
		$context = $events[0]['context'];
		$this->assertSame( $state, $context['result'] );
		$this->assertSame( $status, $context['status'] );
		$this->assertArrayHasKey( 'ms', $context );
		$this->assertNotSame( '', $context['host'] );
		$this->assertStringNotContainsString( 'probe-', wp_json_encode( $events ) );
		$this->assertSame( array(), glob( Store::dir() . '/probe-*.txt' ) );
	}

	public function test_open_when_the_probe_comes_back() {
		$this->answer_with( 200 );
		$result = ProtectionCheck::run();
		$this->assertSame( 'open', $result['state'] );
		$this->assertCount( 1, $this->requests );
		$uploads = wp_upload_dir( null, false );
		$this->assertStringStartsWith( $uploads['baseurl'] . '/performant-document-library/probe-', $this->requests[0]['url'] );
		$this->assertSame( 5, $this->requests[0]['args']['timeout'] );
		$this->assertSame( 0, $this->requests[0]['args']['redirection'] );
		$this->assert_stored_and_logged( 'open', 200 );
	}

	public function test_blocked_on_403() {
		$this->answer_with( 403, 'Forbidden' );
		$this->assertSame( 'blocked', ProtectionCheck::run()['state'] );
		$this->assert_stored_and_logged( 'blocked', 403 );
	}

	public function test_blocked_on_200_with_another_body() {
		$this->answer_with( 200, 'not the token' );
		$this->assertSame( 'blocked', ProtectionCheck::run()['state'] );
		$this->assert_stored_and_logged( 'blocked', 200 );
	}

	public function test_unknown_on_a_transport_error() {
		$result = ProtectionCheck::run();
		$this->assertSame( 'unknown', $result['state'] );
		$this->assertSame( 'http_request_failed: Operation timed out', $result['error'] );
		$this->assert_stored_and_logged( 'unknown', 0 );
		$this->assertStringNotContainsString( 'timed out', wp_json_encode( Events::recent( 5 ) ) );
	}

	public function test_an_unwritable_store_makes_no_request_and_keeps_the_state() {
		Status::update( array( 'protection' => 'blocked' ) );
		$bad = static function ( $dirs ) {
			$dirs['basedir'] = '/proc/perfdocs-nope';
			$dirs['baseurl'] = 'http://example.org/nope';
			return $dirs;
		};
		add_filter( 'upload_dir', $bad );
		$result = ProtectionCheck::run();
		remove_filter( 'upload_dir', $bad );
		$this->assertSame( 'unwritable', $result['state'] );
		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'blocked', Status::state()['protection'] );
	}

	public function test_the_handler_refuses_everyone_but_an_owner_with_a_nonce() {
		$cases = array(
			'subscriber' => array( 'subscriber', true ),
			'bad nonce'  => array( 'administrator', false ),
		);
		foreach ( $cases as $name => $case ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $case[0] ) ) );
			$_POST = array( '_wpnonce' => $case[1] ? wp_create_nonce( 'perfdocs_check_protection' ) : 'bad' );
			try {
				Screen::handle_check();
				$this->fail( $name . ' was let in' );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'died 403', $e->getMessage(), $name );
			}
		}
		wp_set_current_user( 0 );
		try {
			Screen::refuse();
			$this->fail( 'nopriv was let in' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'died 403', $e->getMessage() );
		}
		Screen::init();
		$this->assertNotFalse( has_action( 'admin_post_nopriv_perfdocs_check_protection' ) );
		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'unchecked', Status::state()['protection'] );
	}

	public function test_the_rule_is_anchored_to_the_uploads_folder() {
		$rule = ProtectionCheck::rule();
		$this->assertStringContainsString( 'performant-document-library/', $rule );
		$this->assertSame( 1, preg_match( '#^location ~\* \^(.+?) \{ deny all; \}$#', $rule, $found ) );
		$pattern = '#' . $found[1] . '#';
		$path    = (string) wp_parse_url( wp_upload_dir( null, false )['baseurl'], PHP_URL_PATH );
		$this->assertSame( 1, preg_match( $pattern, $path . '/performant-document-library/probe-x.txt' ) );
		$this->assertSame( 0, preg_match( $pattern, '/wp-content/plugins/performant-document-library/assets/library.js' ) );
	}

	public function test_activation_makes_no_request() {
		// The test suite's temporary table already exists; activation's CREATE notice is not what this checks.
		$quiet = $GLOBALS['wpdb']->suppress_errors( true );
		\Performant\DocumentLibrary\Lifecycle::activate();
		$GLOBALS['wpdb']->suppress_errors( $quiet );
		$this->assertCount( 0, $this->requests );
		$this->assertSame( 'unchecked', Status::state()['protection'] );
	}

	public function test_a_render_of_our_screen_makes_no_request() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Not checked yet.', $html );
		$this->assertStringContainsString( 'Check now', $html );
		$this->assertCount( 0, $this->requests );
	}
}
