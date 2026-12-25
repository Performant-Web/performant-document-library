<?php
/**
 * Covers Add several at once (SPEC F3).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary\Tests;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security, WordPress.DB -- the tests drive $_POST, $_FILES and real files on purpose.

use Performant\DocumentLibrary\Admin\BulkAdd;
use Performant\DocumentLibrary\Admin\DocumentEditor;
use Performant\DocumentLibrary\Core\Events;
use Performant\DocumentLibrary\DocumentType;
use Performant\DocumentLibrary\Status;
use Performant\DocumentLibrary\Store;
use Performant\DocumentLibrary\Versions;
use WP_UnitTestCase;

/**
 * Each case drives the handler with $_GET, $_POST and $_FILES set.
 */
class BulkAddTest extends WP_UnitTestCase {

	/**
	 * Temp files made by a test.
	 *
	 * @var string[]
	 */
	private array $temp = array();

	/**
	 * The handler under test.
	 *
	 * @var BulkAdd
	 */
	private $bulk;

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
		$this->bulk = new class() extends BulkAdd {
			/**
			 * Copy instead of requiring a real HTTP upload.
			 */
			protected function is_upload_check(): bool {
				return false;
			}
		};
		foreach ( $this->docs() as $left ) {
			wp_delete_post( $left->ID, true );
		}
		$_POST   = array();
		$_FILES  = array();
		$_GET    = array( '_wpnonce' => wp_create_nonce( 'perfdocs_bulk_add' ) );
		$_SERVER = array_diff_key( $_SERVER, array( 'CONTENT_LENGTH' => 1 ) );
		add_filter(
			'wp_die_handler',
			static fn() => static function ( $message, $title, $args ) {
				throw new \RuntimeException( 'died ' . ( $args['response'] ?? 0 ) );
			}
		);
	}

	public function tear_down() {
		$_POST  = array();
		$_FILES = array();
		$_GET   = array();
		remove_all_filters( 'query' );
		$this->reset();
		foreach ( $this->temp as $path ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		parent::tear_down();
	}

	private function reset() {
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		foreach ( (array) glob( Store::dir() . '/*.bin' ) as $f ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * Put files in $_FILES as PHP does for name="perfdocs_files[]".
	 *
	 * @param string[] $names File names; each gets the sample PDF's content, except .php ones.
	 */
	private function choose( array $names ): void {
		$set = array(
			'name'     => array(),
			'tmp_name' => array(),
			'error'    => array(),
			'size'     => array(),
		);
		foreach ( $names as $i => $name ) {
			$path    = trailingslashit( sys_get_temp_dir() ) . 'perfdocs-bulk-' . $i . '-' . wp_generate_password( 6, false );
			$ext     = pathinfo( $name, PATHINFO_EXTENSION );
			$sample  = 'docx' === $ext ? 'sample.docx' : 'AB-1234-datasheet.pdf';
			$content = 'php' === $ext ? '<?php echo 1;' : file_get_contents( __DIR__ . '/fixtures/' . $sample );
			file_put_contents( $path, $content );
			$this->temp[]      = $path;
			$set['name'][]     = $name;
			$set['tmp_name'][] = $path;
			$set['error'][]    = UPLOAD_ERR_OK;
			$set['size'][]     = filesize( $path );
		}
		$_FILES = array( 'perfdocs_files' => $set );
	}

	private function texts(): array {
		return array_column( DocumentEditor::take_notices( 'screen' ), 'text' );
	}

	private function docs( string $status = 'any' ): array {
		return get_posts(
			array(
				'post_type'   => DocumentType::POST_TYPE,
				'post_status' => $status,
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	public function test_one_draft_per_good_file_and_the_bad_one_is_listed() {
		$term  = self::factory()->term->create(
			array(
				'taxonomy' => DocumentType::CATEGORY,
				'name'     => 'Pumps',
			)
		);
		$_POST = array( 'tax_input' => array( DocumentType::CATEGORY => array( $term ) ) );
		$this->choose( array( 'pump-a.pdf', 'valve_b.docx', 'notes.php' ) );
		$before = _get_cron_array();
		$this->bulk->run();
		$docs = $this->docs();
		$this->assertSame( array( 'pump a', 'valve b' ), wp_list_pluck( $docs, 'post_title' ) );
		foreach ( $docs as $doc ) {
			$this->assertSame( 'draft', $doc->post_status );
			$this->assertSame( 'public', DocumentType::access( $doc->ID ) );
			$this->assertSame( array( $term ), wp_get_object_terms( $doc->ID, DocumentType::CATEGORY, array( 'fields' => 'ids' ) ) );
			$current = (array) Versions::current( $doc->ID );
			$this->assertSame( '1', $current['label'] );
			$this->assertSame( wp_date( 'Y-m-d' ), $current['version_date'] );
		}
		$this->assertSame(
			array( '2 added, 1 refused.', "notes.php: This file type isn't allowed: .php" ),
			$this->texts()
		);
		$this->assertSame( $before, _get_cron_array() );
	}

	public function test_the_form_lists_each_term_with_children_nested() {
		$make  = static fn( string $taxonomy, string $name, int $up = 0 ) => self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
				'parent'   => $up,
			)
		);
		$pumps = $make( DocumentType::CATEGORY, 'Pumps form' );
		$make( DocumentType::CATEGORY, 'Series A form', $pumps );
		$make( DocumentType::TYPE, 'Manual form' );
		$make( DocumentType::TYPE, 'Spec sheet form' );
		ob_start();
		BulkAdd::render_form();
		$html = ob_get_clean();
		$this->assertSame( (int) wp_count_terms( array( 'taxonomy' => DocumentType::CATEGORY ) ), substr_count( $html, 'name="tax_input[perfdocs_category][]"' ) );
		$this->assertSame( (int) wp_count_terms( array( 'taxonomy' => DocumentType::TYPE ) ), substr_count( $html, 'name="tax_input[perfdocs_type][]"' ) );
		$this->assertMatchesRegularExpression( '/Pumps form.*<ul class=\'children\'>.*Series A form/s', $html );
	}

	public function test_the_form_has_no_empty_heading_when_a_taxonomy_has_no_terms() {
		foreach ( array( DocumentType::CATEGORY, DocumentType::TYPE ) as $taxonomy ) {
			foreach ( get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			) as $id ) {
				wp_delete_term( $id, $taxonomy );
			}
		}
		ob_start();
		BulkAdd::render_form();
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '<legend>Categories</legend>', $html );
		$this->assertStringNotContainsString( '<legend>Document types</legend>', $html );
		$this->assertStringContainsString( '<legend>Who can download</legend>', $html );
	}

	public function test_publish_ticked_publishes_with_a_current_version() {
		$_POST = array(
			'perfdocs_publish' => '1',
			'perfdocs_access'  => 'members',
		);
		$this->choose( array( 'pump-a.pdf', 'valve_b.docx' ) );
		$this->bulk->run();
		$this->assertSame( '2 added, 0 refused.', $this->texts()[0] );
		foreach ( $this->docs() as $doc ) {
			$this->assertSame( 'publish', $doc->post_status );
			$this->assertSame( 'members', DocumentType::access( $doc->ID ) );
			$this->assertSame( 'current', ( (array) Versions::current( $doc->ID ) )['state'] );
		}
	}

	public function test_the_cap_refuses_the_rest() {
		add_filter( 'perfdocs_max_documents', static fn() => 1 );
		$this->choose( array( 'pump-a.pdf', 'valve_b.docx' ) );
		$this->bulk->run();
		$this->assertCount( 1, $this->docs() );
		$this->assertSame(
			array( '1 added, 1 refused.', 'valve_b.docx: 1 documents is the limit. Trashed documents count until the trash is emptied.' ),
			$this->texts()
		);
	}

	public function test_a_refused_check_9_leaves_no_empty_document() {
		$this->choose( array( 'pump-a.pdf' ) );
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS ' . Versions::table() );
		$this->bulk->run();
		$this->assertSame( array(), $this->docs() );
	}

	public function test_nobody_else_gets_in() {
		$this->choose( array( 'pump-a.pdf' ) );
		$cases = array(
			'subscriber' => static function () {
				wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			},
			'logged out' => static function () {
				wp_set_current_user( 0 );
			},
			'no nonce'   => static function () {
				$_GET = array();
			},
		);
		foreach ( $cases as $name => $setup ) {
			$setup();
			try {
				$this->bulk->run();
				$this->fail( $name . ' was let in' );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'died 403', $e->getMessage(), $name );
			}
			$this->assertSame( array(), $this->docs(), $name );
			$_GET = array( '_wpnonce' => wp_create_nonce( 'perfdocs_bulk_add' ) );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$_GET['_wpnonce'] = wp_create_nonce( 'perfdocs_bulk_add' );
		}
	}

	public function test_nopriv_hook_is_registered() {
		$this->bulk->register();
		$this->assertNotFalse( has_action( 'admin_post_nopriv_perfdocs_bulk_add' ) );
	}

	public function test_a_body_over_post_max_size_adds_nothing() {
		$_SERVER['CONTENT_LENGTH'] = (string) ( wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) + 1 );
		$this->bulk->run();
		$this->assertSame( array(), $this->docs() );
		$this->assertSame(
			array( 'The files together are larger than this site allows in one upload (' . ini_get( 'post_max_size' ) . '). Add fewer at a time.' ),
			$this->texts()
		);
	}

	public function test_files_php_dropped_are_reported() {
		$_POST = array( 'perfdocs_chosen' => '3' );
		$this->choose( array( 'pump-a.pdf', 'valve_b.docx' ) );
		$this->bulk->run();
		$this->assertSame( '1 file was not received: this site accepts ' . (int) ini_get( 'max_file_uploads' ) . ' at a time. Add them again.', $this->texts()[1] );
	}

	public function test_chosen_roles_are_stored_on_each_document() {
		$_POST = array(
			'perfdocs_access' => 'roles',
			'perfdocs_roles'  => array( 'editor' ),
		);
		$this->choose( array( 'a.pdf' ) );
		$this->bulk->run();
		$docs = $this->docs();
		$this->assertCount( 1, $docs );
		$this->assertSame( 'roles', DocumentType::access( $docs[0]->ID ) );
		$this->assertSame( array( 'editor' ), get_post_meta( $docs[0]->ID, DocumentType::META_ROLE, false ) );
	}

	public function test_chosen_roles_with_no_role_adds_nothing() {
		$_POST = array( 'perfdocs_access' => 'roles' );
		$this->choose( array( 'a.pdf' ) );
		$this->bulk->run();
		$this->assertSame( array(), $this->docs() );
		$this->assertSame( array( 'Choose at least one role.' ), $this->texts() );
	}
}
