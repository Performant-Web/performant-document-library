<?php
/**
 * Covers the edit screen's save, publishing rules and version actions (SPEC F1).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security, WordPress.DB -- the tests drive $_POST and real files on purpose.

use Performant\DocumentLibrary\Access;
use Performant\DocumentLibrary\Admin\DocumentEditor;
use Performant\DocumentLibrary\Admin\EditorBoxes;
use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\Documents;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\ExtraDetails;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Upload;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Each case drives wp_insert_post() with $_POST and $_FILES set.
 */
class DocumentEditorTest extends WP_UnitTestCase {

	/**
	 * Temp files made by a test.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	/**
	 * The editor under test.
	 *
	 * @var DocumentEditor
	 */
	private $editor;

	public function set_up() {
		parent::set_up();
		$GLOBALS['wpdb']->suppress_errors( true );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->reset();
		Versions::create_table();
		Events::clear();
		update_option( Status::OPTION, array() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->editor = new class() extends DocumentEditor {
			/**
			 * Copy instead of requiring a real HTTP upload.
			 */
			protected function upload_mode(): array {
				return array( false, 'copy' );
			}
		};
		$this->editor->register();
		$_POST  = array();
		$_FILES = array();
	}

	public function tear_down() {
		$_POST  = array();
		$_FILES = array();
		remove_all_filters( 'query' );
		remove_filter( 'wp_insert_post_data', array( $this->editor, 'filter_data' ), 10 );
		remove_action( 'save_post_' . DocumentType::POST_TYPE, array( $this->editor, 'save_meta' ) );
		$this->reset();
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	private function reset() {
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		foreach ( (array) glob( Store::dir() . '/*.bin' ) as $f ) {
			unlink( $f );
		}
	}

	private function doc( string $status = 'draft', string $title = 'A document' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
				'post_title'  => $title,
			)
		);
	}

	/**
	 * Put a file in $_FILES as the browser would.
	 *
	 * @param string $name  File name.
	 * @param string $extra Bytes to add after the fixture.
	 * @param string $body  Whole content instead, when given.
	 */
	private function choose( string $name, string $extra = '', string $body = '' ): void {
		$dir = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-' . wp_generate_password( 8, false );
		mkdir( $dir );
		$path = $dir . '/' . $name;
		file_put_contents( $path, '' === $body ? file_get_contents( __DIR__ . '/fixtures/AB-1234-datasheet.pdf' ) . $extra : $body );
		$this->temp[] = $path;
		$_FILES       = array(
			'perfdocs_file' => array(
				'name'     => $name,
				'tmp_name' => $path,
				'error'    => UPLOAD_ERR_OK,
				'size'     => filesize( $path ),
				'type'     => '',
			),
		);
	}

	private function with_nonce( int $id ): void {
		$_POST['perfdocs_editor_nonce'] = wp_create_nonce( 'perfdocs_editor_' . $id );
	}

	private function save( int $id, array $args = array() ): void {
		wp_update_post( array( 'ID' => $id ) + $args );
	}

	private function messages( string $where = 'editor' ): array {
		return array_column( DocumentEditor::take_notices( $where ), 'text' );
	}

	public function test_publish_with_a_file_stays_published() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$_POST['perfdocs_label'] = 'Rev A';
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save( $id, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'publish', get_post( $id )->post_status );
		$current = (array) Versions::current( $id );
		$this->assertSame( 1, (int) $current['number'] );
		$this->assertSame( 'AB-1234-datasheet.pdf Rev A', get_post( $id )->post_excerpt );
		$this->assertSame( array( 'Version 1 added.' ), $this->messages() );
	}

	public function test_publish_without_a_file_is_a_draft() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->save( $id, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
		$this->assertSame( array( 'Add a file before publishing.' ), $this->messages() );
	}

	public function test_publish_without_a_title_is_a_draft() {
		$id = $this->doc( 'draft', 'x' );
		$this->with_nonce( $id );
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save(
			$id,
			array(
				'post_status'  => 'publish',
				'post_title'   => '',
				'post_content' => 'text',
			)
		);
		$this->assertSame( 'draft', get_post( $id )->post_status );
		$this->assertContains( 'Enter a title.', $this->messages() );
	}

	public function test_refused_file_then_publishing_rule_in_order() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->choose( 'page.php', '', '<?php echo 1;' );
		$this->save( $id, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
		$this->assertSame( array( "This file type isn't allowed: .php", 'Add a file before publishing.' ), $this->messages() );
		$this->assertCount( 0, (array) Versions::for_document( $id ) );
	}

	public function test_password_and_private_are_not_kept() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save( $id, array( 'post_status' => 'publish' ) );
		$this->messages();
		$_FILES = array();
		$this->save(
			$id,
			array(
				'post_status'   => 'publish',
				'post_password' => 'secret',
			)
		);
		$this->assertSame( '', get_post( $id )->post_password );
		$this->assertSame( 'publish', get_post( $id )->post_status );
		$this->assertSame( array( "Use 'Who can download' to limit a document." ), $this->messages() );
		$this->save( $id, array( 'post_status' => 'private' ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
		$this->assertSame( array( "Use 'Who can download' to limit a document." ), $this->messages() );
	}

	public function test_a_save_without_our_nonce_queues_for_the_list() {
		$id = $this->doc();
		$this->save( $id, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
		$this->assertSame( array(), $this->messages( 'editor' ) );
		$this->assertSame( array( 'Add a file before publishing.' ), $this->messages( 'list' ) );
		$this->assertSame( array(), $this->messages( 'list' ) );
	}

	public function test_notices_are_read_once() {
		$this->editor->queue(
			array(
				array(
					'type' => 'error',
					'text' => 'One',
				),
			),
			'editor'
		);
		$this->assertSame( array( 'One' ), $this->messages() );
		$this->assertFalse( get_transient( 'perfdocs_notice_' . get_current_user_id() ) );
	}

	public function test_saving_access_and_current_fields() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save( $id );
		$_FILES = array();
		$cur    = (array) Versions::current( $id );
		$_POST += array(
			'perfdocs_access'        => 'members',
			'perfdocs_current_id'    => (string) $cur['id'],
			'perfdocs_current_label' => 'Rev Z',
			'perfdocs_current_date'  => '2026-01-02',
			'perfdocs_current_note'  => 'n',
		);
		$this->save( $id );
		$this->assertSame( 'members', DocumentType::access( $id ) );
		$this->assertSame( 'Rev Z', ( (array) Versions::current( $id ) )['label'] );
		$this->assertSame( 'AB-1234-datasheet.pdf Rev Z', get_post( $id )->post_excerpt );
	}

	public function test_extra_details_are_saved_in_order_and_deleted_when_empty() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$_POST['perfdocs_extra'] = array(
			array(
				'name'  => 'Part',
				'value' => 'AB-1',
			),
			array(
				'name'  => 'Pressure',
				'value' => '10 bar',
			),
		);
		$this->save( $id );
		$this->assertSame( array( 'Part', 'Pressure' ), array_column( ExtraDetails::read( $id ), 'name' ) );
		$_POST['perfdocs_extra'] = array( array( 'name' => '' ) );
		$this->save( $id );
		$this->assertFalse( metadata_exists( 'post', $id, DocumentType::META_EXTRA ) );
	}

	public function test_a_new_version_costs_few_queries() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save( $id );
		$this->choose( 'AB-1234-datasheet-c.pdf', ' c' );
		$seen = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$seen ) {
				if ( false !== strpos( $sql, Versions::table() ) || preg_match( '/^UPDATE `\w+` SET `post_excerpt` =/', $sql ) ) {
					$seen[] = $sql;
				}
				return $sql;
			}
		);
		$this->save( $id, array( 'post_status' => 'publish' ) );
		$this->assertLessThanOrEqual( 8, count( $seen ), implode( "\n", $seen ) );
		$this->assertCount( 2, (array) Versions::for_document( $id ) );
	}

	/**
	 * Our queries during one save: the version table and the excerpt update.
	 *
	 * @param callable $save Runs the save.
	 */
	private function ours_during( callable $save ): int {
		$seen  = 0;
		$count = static function ( $sql ) use ( &$seen ) {
			if ( false !== strpos( $sql, Versions::table() ) || preg_match( '/^UPDATE `\w+` SET `post_excerpt` =/', $sql ) ) {
				++$seen;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		$save();
		remove_filter( 'query', $count );
		return $seen;
	}

	public function test_a_save_with_a_new_file_costs_at_most_8_queries_of_ours_more() {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save( $id );
		// One unmeasured save warms the caches, so the two measured saves are compared like for like.
		$_FILES = array();
		$this->save( $id, array( 'post_title' => 'Warm' ) );
		$without = $this->ours_during( fn() => $this->save( $id, array( 'post_title' => 'No file' ) ) );
		$this->choose( 'AB-1234-datasheet-c.pdf', ' c' );
		$with = $this->ours_during( fn() => $this->save( $id, array( 'post_title' => 'With file' ) ) );
		$this->assertLessThanOrEqual( 8, $with - $without, "with: $with, without: $without" );
		$this->assertCount( 2, (array) Versions::for_document( $id ) );
	}

	private function action_with( int $doc, int $version, bool $nonce = true, bool $confirm = false ): void {
		$_POST = array(
			'document' => (string) $doc,
			'version'  => (string) $version,
		);
		if ( $nonce ) {
			$_POST['_wpnonce'] = wp_create_nonce( 'perfdocs_version_' . $version );
		}
		if ( $confirm ) {
			$_POST['confirm'] = '1';
		}
	}

	private function two_versions(): array {
		$id = $this->doc();
		$this->with_nonce( $id );
		$this->choose( 'AB-1234-datasheet.pdf' );
		$this->save( $id );
		$this->choose( 'AB-1234-datasheet-c.pdf', ' c' );
		$this->save( $id );
		$_FILES = array();
		$_POST  = array();
		$this->messages();
		$rows = array_reverse( (array) Versions::for_document( $id ) );
		return array( $id, (int) $rows[0]->id, (int) $rows[1]->id );
	}

	private function die_403(): void {
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'died ' . ( $args['response'] ?? 0 ) . ': ' . $message );
			}
		);
	}

	public function test_actions_refuse_without_rights_or_nonce() {
		list( $id, $v1 ) = $this->two_versions();
		$this->die_403();
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		foreach ( array( 'make_current', 'remove_version' ) as $kind ) {
			foreach ( array( 'admin_no_nonce', 'subscriber', 'logged_out' ) as $who ) {
				wp_set_current_user( 'subscriber' === $who ? $subscriber : ( 'logged_out' === $who ? 0 : get_current_user_id() ) );
				$this->action_with( $id, $v1, 'admin_no_nonce' !== $who, true );
				if ( 'admin_no_nonce' !== $who ) {
					// A nonce made for another user can't be valid for this one.
					$_POST['_wpnonce'] = 'bad';
				}
				try {
					$this->editor->run_action( $kind );
					$this->fail( 'not refused' );
				} catch ( \RuntimeException $e ) {
					$this->assertStringContainsString( 'died 403: You are not allowed to do this.', $e->getMessage() );
				}
			}
		}
		$this->assertSame( 'superseded', ( (array) Versions::get( $v1 ) )['state'] );
	}

	public function test_remove_needs_confirmation_then_removes() {
		list( $id, $v1 ) = $this->two_versions();
		$this->action_with( $id, $v1 );
		$url = $this->editor->run_action( 'remove_version' );
		$this->assertStringContainsString( 'perfdocs_confirm=' . $v1, $url );
		$this->assertSame( 'superseded', ( (array) Versions::get( $v1 ) )['state'] );
		$this->action_with( $id, $v1, true, true );
		$this->editor->run_action( 'remove_version' );
		$this->assertSame( 'removed', ( (array) Versions::get( $v1 ) )['state'] );
		$this->assertSame( array( 'The file of version 1 was removed.' ), $this->messages() );
	}

	public function test_make_current_and_crafted_remove_of_current() {
		list( $id, $v1, $v2 ) = $this->two_versions();
		$this->action_with( $id, $v2, true, true );
		$this->editor->run_action( 'remove_version' );
		$this->assertSame( array( "This version can't be changed." ), $this->messages() );
		$this->assertSame( 'current', ( (array) Versions::get( $v2 ) )['state'] );
		$this->action_with( $id, $v1 );
		$this->editor->run_action( 'make_current' );
		$this->assertSame( 'current', ( (array) Versions::get( $v1 ) )['state'] );
		$this->assertSame( array( 'Version 1 is now current.' ), $this->messages() );
	}

	public function test_description_keeps_its_backslashes() {
		$id   = $this->doc();
		$text = 'Path C:\\docs\\a "quoted" it\'s';
		// WordPress hands the editor slashed $_POST, as the browser's text is slashed on the way in.
		$_POST = wp_slash( array( 'perfdocs_description' => $text ) );
		$this->with_nonce( $id );
		$this->save( $id );
		$this->assertSame( $text, get_post( $id )->post_content );
	}

	public function test_nopriv_actions_are_refused_through_their_hooks() {
		$this->die_403();
		wp_set_current_user( 0 );
		foreach ( array( 'make_current', 'remove_version' ) as $name ) {
			$this->assertNotFalse( has_action( 'admin_post_nopriv_perfdocs_' . $name, array( $this->editor, 'refuse' ) ) );
			try {
				do_action( 'admin_post_nopriv_perfdocs_' . $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the name is ours, built from the prefix.
				$this->fail( 'not refused' );
			} catch ( \RuntimeException $e ) {
				$this->assertStringContainsString( 'died 403: You are not allowed to do this.', $e->getMessage() );
			}
		}
	}

	public function test_missing_file_is_marked_then_cleared() {
		list( $id, $v1 ) = $this->two_versions();

		$path = (string) Store::path( (string) ( (array) Versions::get( $v1 ) )['stored_name'] );
		$kept = file_get_contents( $path );
		unlink( $path );
		$post = get_post( $id );
		ob_start();
		EditorBoxes::versions_box( $post );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'File missing', $html );
		$this->assertContains( $v1, Status::missing() );
		file_put_contents( $path, $kept );
		ob_start();
		EditorBoxes::versions_box( $post );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'File missing', $html );
		$this->assertNotContains( $v1, Status::missing() );
	}

	public function test_versions_table_scrolls_inside_its_box() {
		list( $id ) = $this->two_versions();
		ob_start();
		EditorBoxes::versions_box( get_post( $id ) );
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '/<div class="perfdocs-versions-scroll"><table class="widefat striped">.*<\/table><\/div>/s', $html );
	}

	public function test_head_lets_the_versions_table_scroll_sideways() {
		$GLOBALS['current_screen'] = \WP_Screen::get( DocumentType::POST_TYPE ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the screen a test stands on.
		ob_start();
		EditorBoxes::head();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '#perfdocs-versions .perfdocs-versions-scroll{overflow-x:auto}', $html );
	}

	private function cells( int $id ): array {
		$out = array();
		foreach ( array( 'perfdocs_access', 'perfdocs_version', 'perfdocs_file', 'perfdocs_downloads' ) as $column ) {
			ob_start();
			$this->editor->list_cell( $column, $id );
			$out[ $column ] = wp_strip_all_tags( str_replace( '<br>', ' | ', (string) ob_get_clean() ) );
		}
		return $out;
	}

	public function test_list_columns_are_in_order() {
		$base = array(
			'cb'                         => '',
			'title'                      => 'Title',
			'taxonomy-perfdocs_category' => 'Categories',
			'taxonomy-perfdocs_type'     => 'Types',
			'date'                       => 'Date',
		);
		$this->assertSame(
			array( 'cb', 'title', 'taxonomy-perfdocs_category', 'taxonomy-perfdocs_type', 'perfdocs_access', 'perfdocs_expires', 'perfdocs_version', 'perfdocs_file', 'perfdocs_downloads', 'date' ),
			array_keys( $this->editor->list_columns( $base ) )
		);
	}

	public function test_list_cells_for_a_document_with_versions_and_without() {
		$id = $this->doc( 'publish' );
		update_post_meta( $id, DocumentType::META_ACCESS, 'members' );
		$this->version( $id, 1, 'removed', array() );
		$this->version(
			$id,
			2,
			'current',
			array(
				'label' => 'Rev C',
				'date'  => '2026-03-03',
				'ext'   => 'pdf',
				'size'  => 1258291,
			)
		);
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE ' . Versions::table() . ' SET downloads = 4 WHERE doc_id = %d AND number = 1', $id ) );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE ' . Versions::table() . ' SET downloads = 3 WHERE doc_id = %d AND number = 2', $id ) );
		$cells = $this->cells( $id );
		$this->assertSame( 'Logged-in users only', $cells['perfdocs_access'] );
		$this->assertSame( 'Rev C | ' . mysql2date( get_option( 'date_format' ), '2026-03-03' ), $cells['perfdocs_version'] );
		$this->assertSame( 'PDF, 1.2 MB', $cells['perfdocs_file'] );
		$this->assertSame( '7', $cells['perfdocs_downloads'] );

		$draft = $this->doc();
		update_post_meta( $draft, DocumentType::META_ACCESS, 'public' );
		$this->assertSame( array( 'Everyone', '—', 'No file', '0' ), array_values( $this->cells( $draft ) ) );
		$bare = $this->doc();
		delete_post_meta( $bare, DocumentType::META_ACCESS );
		$this->assertSame( 'Logged-in users only', $this->cells( $bare )['perfdocs_access'] );
	}

	private function version( int $doc, int $number, string $state, array $extra ): void {
		Versions::insert(
			array(
				'doc_id'      => $doc,
				'number'      => $number,
				'state'       => $state,
				'stored_name' => 'a' . $doc . '-' . $number,
			) + $extra
		);
	}

	private function list_queries( int $count ): int {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$ids[] = $this->doc( 'publish' );
		}
		$GLOBALS['wp_query']->posts = array_map( 'get_post', $ids );

		$seen   = array();
		$filter = static function ( $sql ) use ( &$seen ) {
			if ( false !== strpos( $sql, Versions::table() ) ) {
				$seen[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $filter );
		foreach ( $ids as $id ) {
			$this->cells( $id );
		}
		remove_filter( 'query', $filter );
		return count( $seen );
	}

	public function test_list_cells_cost_two_queries_whatever_the_rows() {
		$this->assertSame( 2, $this->list_queries( 3 ) );
		$this->assertSame( 2, $this->list_queries( 20 ) );
	}

	public function test_list_cells_show_a_dash_when_a_read_fails() {
		$id = $this->doc( 'publish' );

		$GLOBALS['wp_query']->posts = array( get_post( $id ) );

		$break = static fn( $sql ) => false !== strpos( $sql, Versions::table() ) ? 'SELECT * FROM perfdocs_no_such_table' : $sql;
		add_filter( 'query', $break );
		$cells = $this->cells( $id );
		remove_filter( 'query', $break );
		$this->assertSame( '—', $cells['perfdocs_version'] );
		$this->assertSame( '—', $cells['perfdocs_file'] );
		$this->assertSame( '—', $cells['perfdocs_downloads'] );
	}

	private function expires_cell( int $id ): string {
		ob_start();
		$this->editor->list_cell( 'perfdocs_expires', $id );
		return (string) ob_get_clean();
	}

	public function test_an_unreal_end_date_is_dropped_with_an_error() {
		$id = $this->doc( 'draft' );
		update_post_meta( $id, DocumentType::META_EXPIRES, '2027-01-01' );
		$this->with_nonce( $id );
		$_POST['perfdocs_expires'] = '2026-02-30';
		$this->save( $id );
		$this->assertSame( '', (string) get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
		$this->assertContains( "That end date isn't a real date.", $this->messages() );
	}

	public function test_a_past_end_date_is_saved_with_a_warning_and_shows_expired() {
		$id        = $this->doc( 'draft' );
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		$this->with_nonce( $id );
		$_POST['perfdocs_expires'] = $yesterday;
		$this->save( $id );
		$this->assertSame( $yesterday, get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
		$this->assertContains( "This date has passed: visitors can't download this document.", $this->messages() );
		$this->assertSame( 'Expired ' . mysql2date( get_option( 'date_format' ), $yesterday ), $this->expires_cell( $id ) );
		ob_start();
		EditorBoxes::document_box( get_post( $id ) );
		$this->assertStringContainsString( 'Expired ' . mysql2date( get_option( 'date_format' ), $yesterday ), (string) ob_get_clean() );
	}

	public function test_an_empty_end_date_deletes_it_and_the_cell_says_no_end() {
		$id = $this->doc( 'draft' );
		update_post_meta( $id, DocumentType::META_EXPIRES, '2999-01-01' );
		$this->assertSame( mysql2date( get_option( 'date_format' ), '2999-01-01' ), $this->expires_cell( $id ) );
		$this->with_nonce( $id );
		$_POST['perfdocs_expires'] = '';
		$this->save( $id );
		$this->assertSame( '', (string) get_post_meta( $id, DocumentType::META_EXPIRES, true ) );
		$this->assertSame( array(), $this->messages() );
		$this->assertSame( 'No end', $this->expires_cell( $id ) );
		ob_start();
		EditorBoxes::document_box( get_post( $id ) );
		$this->assertStringContainsString( 'No end date', (string) ob_get_clean() );
	}

	public function test_the_box_offers_chosen_roles_and_saves_them() {
		$id = $this->doc();
		ob_start();
		EditorBoxes::document_box( get_post( $id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'value="roles"', $html );
		$this->assertStringContainsString( 'name="perfdocs_roles[]" value="editor"', $html );
		$this->with_nonce( $id );
		$_POST['perfdocs_access'] = 'roles';
		$_POST['perfdocs_roles']  = array( 'editor' );
		$this->save( $id );
		$this->assertSame( 'roles', DocumentType::access( $id ) );
		$this->assertSame( array( 'editor' ), get_post_meta( $id, DocumentType::META_ROLE, false ) );
		$_POST['perfdocs_access'] = 'public';
		$this->save( $id );
		$this->assertSame( array(), get_post_meta( $id, DocumentType::META_ROLE, false ) );
	}

	public function test_roles_with_nothing_valid_keeps_the_earlier_access() {
		$id = $this->doc();
		update_post_meta( $id, DocumentType::META_ACCESS, 'public' );
		$this->with_nonce( $id );
		$_POST['perfdocs_access'] = 'roles';
		$this->save( $id );
		$this->assertSame( array( 'Choose at least one role.' ), $this->messages() );
		$_POST['perfdocs_roles'] = array( 'bad slug!' );
		$this->save( $id );
		$this->assertSame( array( 'Choose at least one role.' ), $this->messages() );
		$this->assertSame( 'public', DocumentType::access( $id ) );
	}

	public function test_a_deleted_role_stays_listed_and_ticked() {
		$id = $this->doc();
		add_role( 'perfdocs_gone', 'Gone' );
		update_post_meta( $id, DocumentType::META_ACCESS, 'roles' );
		add_post_meta( $id, DocumentType::META_ROLE, 'perfdocs_gone' );
		remove_role( 'perfdocs_gone' );
		ob_start();
		EditorBoxes::document_box( get_post( $id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'perfdocs_gone (no longer exists)', $html );
		$this->assertMatchesRegularExpression( '/value="perfdocs_gone" checked/', $html );
		$this->assertSame( 'Roles: perfdocs_gone (no longer exists)', EditorBoxes::access_text( $id ) );
	}

	public function test_a_stored_deleted_role_is_kept_on_save_and_an_unstored_slug_is_dropped() {
		$id = $this->doc();
		update_post_meta( $id, DocumentType::META_ACCESS, 'roles' );
		add_post_meta( $id, DocumentType::META_ROLE, 'editor' );
		add_post_meta( $id, DocumentType::META_ROLE, 'perfdocs_gone' );
		$this->with_nonce( $id );
		$_POST['perfdocs_access'] = 'roles';
		$_POST['perfdocs_roles']  = array( 'editor', 'perfdocs_gone', 'author_never_stored' );
		$this->save( $id );
		$this->assertSame( array(), $this->messages() );
		$this->assertSame( 'roles', DocumentType::access( $id ) );
		$this->assertSame( array( 'editor', 'perfdocs_gone' ), get_post_meta( $id, DocumentType::META_ROLE, false ) );
		$_POST['perfdocs_roles'] = array( 'perfdocs_gone' );
		$this->save( $id );
		$this->assertSame( array( 'perfdocs_gone' ), get_post_meta( $id, DocumentType::META_ROLE, false ) );
	}
}
