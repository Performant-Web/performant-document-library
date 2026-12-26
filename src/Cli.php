<?php
/**
 * WP-CLI: list, add, add-version, verify and protection (SPEC F6). A person at the shell counts as the owner.
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * Each run_*() method does the work and returns [ code, lines, items ]; the subcommand
 * methods only print that and exit, so the work is testable without WP-CLI loaded.
 */
class Cli {

	const COLUMNS = array( 'id', 'title', 'status', 'access', 'version', 'label', 'date', 'file', 'size', 'downloads', 'expires' );

	const CHUNK = 500;

	/**
	 * Adds the five SPEC F6 commands. WP-CLI makes a subcommand of every public method of a class it is
	 * given, so the class isn't passed: each command gets its own method, and run_*() stay out of the list.
	 */
	public static function register(): void {
		$cli = new self();
		\WP_CLI::add_command( 'performant-docs list', array( $cli, 'list_' ) );
		\WP_CLI::add_command( 'performant-docs add', array( $cli, 'add' ) );
		\WP_CLI::add_command( 'performant-docs add-version', array( $cli, 'add_version' ) );
		\WP_CLI::add_command( 'performant-docs verify', array( $cli, 'verify' ) );
		\WP_CLI::add_command( 'performant-docs protection', array( $cli, 'protection' ) );
		\WP_CLI::add_command( 'performant-docs expiry', array( $cli, 'expiry' ) );
		\WP_CLI::add_command( 'performant-docs import', array( $cli, 'import' ) );
		\WP_CLI::add_command( 'performant-docs import-media', array( $cli, 'import_media' ) );
	}

	/**
	 * Adds one document per row of a CSV file (up to 500 rows). Files are read from the CSV's own folder.
	 *
	 * <csv>
	 * : The CSV file.
	 *
	 * [--dry-run]
	 * : Check every row and add nothing.
	 *
	 * [--publish]
	 * : Publish rows that have no publish value.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function import( array $args, array $assoc ): void {
		$this->finish( $this->run_import( $args, $assoc ) );
	}

	/**
	 * Copies Media Library files into documents; the originals stay where they are.
	 *
	 * <attachment-id>...
	 * : One or more attachment IDs.
	 *
	 * [--category=<slugs>]
	 * : Category slugs, comma-separated.
	 *
	 * [--type=<slugs>]
	 * : Document type slugs, comma-separated.
	 *
	 * [--access=<access>]
	 * : public, members or roles.
	 *
	 * [--role=<slugs>]
	 * : Role slugs, comma-separated; required with --access=roles.
	 *
	 * [--publish]
	 * : Publish them.
	 *
	 * @subcommand import-media
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function import_media( array $args, array $assoc ): void {
		$this->finish( $this->run_import_media( $args, $assoc ) );
	}

	/**
	 * Sets or clears a document's end date.
	 *
	 * <id>
	 * : The document ID.
	 *
	 * [--date=<date>]
	 * : The end date, YYYY-MM-DD.
	 *
	 * [--clear]
	 * : Remove the end date.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function expiry( array $args, array $assoc ): void {
		$this->finish( $this->run_expiry( $args, $assoc ) );
	}

	/**
	 * Lists every document that is not trashed.
	 *
	 * [--status=<status>]
	 * : publish, or draft for every draft status.
	 *
	 * [--access=<access>]
	 * : public, members or roles.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function list_( array $args, array $assoc ): void {
		$result = $this->run_list( $args, $assoc );
		if ( 0 === $result['code'] ) {
			\WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $result['items'], self::COLUMNS );
		}
		$this->finish( $result );
	}

	/**
	 * Adds one document per file, as drafts unless --publish.
	 *
	 * <file>...
	 * : The files.
	 *
	 * [--title=<title>]
	 * : The title; only with one file.
	 *
	 * [--category=<slugs>]
	 * : Category slugs, comma-separated.
	 *
	 * [--type=<slugs>]
	 * : Document type slugs, comma-separated.
	 *
	 * [--access=<access>]
	 * : public, members or roles.
	 *
	 * [--role=<slugs>]
	 * : Role slugs, comma-separated; required with --access=roles.
	 *
	 * [--publish]
	 * : Publish them.
	 *
	 * [--expires=<date>]
	 * : The end date, YYYY-MM-DD.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function add( array $args, array $assoc ): void {
		$this->finish( $this->run_add( $args, $assoc ) );
	}

	/**
	 * Adds a version to a document; it becomes current.
	 *
	 * <id>
	 * : The document ID.
	 *
	 * <file>
	 * : The file.
	 *
	 * [--label=<label>]
	 * : Up to 40 characters.
	 *
	 * [--date=<date>]
	 * : YYYY-MM-DD; today by default.
	 *
	 * [--note=<note>]
	 * : Up to 200 characters.
	 *
	 * @subcommand add-version
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function add_version( array $args, array $assoc ): void {
		$this->finish( $this->run_add_version( $args, $assoc ) );
	}

	/**
	 * Checks every kept file is in the store and matches its SHA-256.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function verify( array $args, array $assoc ): void {
		$result = $this->run_verify( $args, $assoc );
		if ( $result['items'] ) {
			\WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $result['items'], array( 'id', 'document', 'number', 'problem' ) );
		}
		$this->finish( $result );
	}

	/**
	 * Runs the folder check and prints the state.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function protection( array $args, array $assoc ): void {
		$this->finish( $this->run_protection( $args, $assoc ) );
	}

	/**
	 * Print the lines and leave with the code.
	 *
	 * @param array{code:int,lines:string[],items:array<int,array<string,mixed>>,refused?:int[]} $result A run_*() result.
	 */
	private function finish( array $result ): void {
		// Without a list of refused lines, a result that isn't 0 is one refusal.
		$refused = $result['refused'] ?? ( 0 === $result['code'] ? array() : array_keys( $result['lines'] ) );
		foreach ( $result['lines'] as $i => $line ) {
			if ( ! in_array( $i, $refused, true ) ) {
				\WP_CLI::log( $line );
			} else {
				\WP_CLI::warning( $line );
			}
		}
		\WP_CLI::halt( $result['code'] );
	}

	/**
	 * A result.
	 *
	 * @param int                            $code  0, 1 or 2.
	 * @param string[]                       $lines Lines to print.
	 * @param array<int,array<string,mixed>> $items Rows to print.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>}
	 */
	private static function result( int $code, array $lines, array $items = array() ): array {
		return array(
			'code'  => $code,
			'lines' => $lines,
			'items' => $items,
		);
	}

	/**
	 * The documents, bounded by the cap (Must never 7).
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>}
	 */
	public function run_list( array $args, array $assoc ): array {
		Lifecycle::maybe_set_up_site();
		$statuses = array(
			''        => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'publish' => array( 'publish' ),
			'draft'   => array( 'draft', 'pending', 'future', 'private' ),
		);
		$status   = (string) ( $assoc['status'] ?? '' );
		$access   = (string) ( $assoc['access'] ?? '' );
		if ( ! in_array( (string) ( $assoc['format'] ?? 'table' ), array( 'table', 'json', 'csv' ), true ) ) {
			return self::result( 2, array( __( 'Unknown --format: use table, json or csv.', 'performant-document-library' ) ) );
		}
		if ( ! isset( $statuses[ $status ] ) || ( isset( $assoc['status'] ) && '' === $status ) ) {
			return self::result( 2, array( __( 'Unknown --status: use publish or draft.', 'performant-document-library' ) ) );
		}
		if ( isset( $assoc['access'] ) && ! in_array( $access, array( 'public', 'members', 'roles' ), true ) ) {
			return self::result( 2, array( __( 'Unknown --access: use public, members or roles.', 'performant-document-library' ) ) );
		}
		$posts = get_posts(
			array(
				'post_type'      => DocumentType::POST_TYPE,
				'post_status'    => $statuses[ $status ],
				'posts_per_page' => DocumentType::max_documents(),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		if ( '' !== $access ) {
			$posts = array_values( array_filter( $posts, static fn( \WP_Post $post ): bool => DocumentType::access( $post->ID ) === $access ) );
		}
		$items = array();
		foreach ( array_chunk( $posts, self::CHUNK ) as $chunk ) {
			$rows = $this->list_rows( $chunk );
			if ( is_wp_error( $rows ) ) {
				return self::result( 1, array( __( "The plugin's table can't be read.", 'performant-document-library' ) ) );
			}
			$items = array_merge( $items, $rows );
		}
		return self::result( 0, array(), $items );
	}

	/**
	 * One item per post, with its current version and downloads.
	 *
	 * @param \WP_Post[] $posts Up to CHUNK posts.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	private function list_rows( array $posts ) {
		$ids     = wp_list_pluck( $posts, 'ID' );
		$current = Versions::current_for( $ids );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$totals = Versions::totals_for( $ids );
		if ( is_wp_error( $totals ) ) {
			return $totals;
		}
		$items = array();
		foreach ( $posts as $post ) {
			$row     = isset( $current[ $post->ID ] ) ? (array) $current[ $post->ID ] : array();
			$items[] = array(
				'id'        => $post->ID,
				'title'     => $post->post_title,
				'status'    => $post->post_status,
				'access'    => DocumentType::access( $post->ID ),
				'version'   => isset( $row['number'] ) ? (int) $row['number'] : '',
				'label'     => (string) ( $row['label'] ?? '' ),
				'date'      => (string) get_post_meta( $post->ID, DocumentType::META_DATE, true ),
				'file'      => (string) ( $row['file_name'] ?? '' ),
				'size'      => (int) ( $row['size'] ?? 0 ),
				'downloads' => (int) ( $totals[ $post->ID ] ?? 0 ),
				'expires'   => Expiry::date( $post->ID ),
			);
		}
		return $items;
	}

	/**
	 * One document per file (F3 with checks 3 to 5 and 9, and the cap).
	 *
	 * @param string[]             $args  Paths.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>,refused?:int[]} Also refused: the indexes of the refusal lines.
	 */
	public function run_add( array $args, array $assoc ): array {
		Lifecycle::maybe_set_up_site();
		$terms = $this->terms_from( $assoc );
		if ( is_string( $terms ) ) {
			return self::result( 2, array( $terms ) );
		}
		$error = $this->add_refusal( $args, $assoc );
		if ( '' !== $error ) {
			return self::result( 2, array( $error ) );
		}
		$expires  = (string) ( $assoc['expires'] ?? '' );
		$title    = count( $args ) === 1 ? trim( (string) ( $assoc['title'] ?? '' ) ) : '';
		$lines    = array();
		$added_at = array();
		$added    = 0;
		foreach ( $args as $path ) {
			$checked = Upload::check_local( $path );
			$id      = is_wp_error( $checked ) ? $checked : Documents::create_from_file( $checked, $terms, (string) ( $assoc['access'] ?? 'public' ), isset( $assoc['publish'] ), 'copy', $title, self::role_slugs( $assoc ) );
			if ( is_wp_error( $id ) ) {
				/* translators: 1: the path as given, 2: why it was refused. */
				$lines[] = sprintf( __( 'Refused %1$s: %2$s', 'performant-document-library' ), $path, $id->get_error_message() );
				continue;
			}
			if ( '' !== $expires ) {
				update_post_meta( $id, DocumentType::META_EXPIRES, $expires );
			}
			++$added;
			$added_at[ count( $lines ) ] = true;
			/* translators: 1: document ID, 2: its title. */
			$lines[] = sprintf( __( 'Added %1$d: %2$s', 'performant-document-library' ), $id, get_the_title( $id ) );
		}
		$refused = array_keys( array_diff_key( $lines, $added_at ) );
		/* translators: 1: files added, 2: files refused. */
		$lines[]           = sprintf( __( '%1$d added, %2$d refused.', 'performant-document-library' ), $added, count( $refused ) );
		$result            = self::result( $refused ? 1 : 0, $lines );
		$result['refused'] = $refused;
		return $result;
	}

	/**
	 * Why add must stop before doing anything, or ''.
	 *
	 * @param string[]             $args  Paths.
	 * @param array<string,string> $assoc Named arguments.
	 */
	private function add_refusal( array $args, array $assoc ): string {
		if ( ! $args ) {
			return __( 'Give at least one file.', 'performant-document-library' );
		}
		if ( isset( $assoc['title'] ) && count( $args ) > 1 ) {
			return __( '--title can only be used with one file.', 'performant-document-library' );
		}
		if ( isset( $assoc['access'] ) && ! in_array( $assoc['access'], array( 'public', 'members', 'roles' ), true ) ) {
			return __( 'Unknown --access: use public, members or roles.', 'performant-document-library' );
		}
		$role_error = $this->role_refusal( $assoc );
		if ( '' !== $role_error ) {
			return $role_error;
		}
		if ( isset( $assoc['expires'] ) && '' === Expiry::clean( $assoc['expires'] ) ) {
			return __( 'Unknown --expires: use a real date as YYYY-MM-DD.', 'performant-document-library' );
		}
		foreach ( $args as $path ) {
			if ( ! file_exists( $path ) ) {
				/* translators: %s: the path as given. */
				return sprintf( __( 'No such file: %s', 'performant-document-library' ), $path );
			}
		}
		return '';
	}

	/**
	 * Why --role can't be used as given, or ''.
	 *
	 * @param array<string,string> $assoc Named arguments.
	 */
	private function role_refusal( array $assoc ): string {
		$roles = self::role_slugs( $assoc );
		if ( 'roles' !== ( $assoc['access'] ?? '' ) ) {
			return isset( $assoc['role'] ) ? __( '--role needs --access=roles.', 'performant-document-library' ) : '';
		}
		if ( ! $roles ) {
			return __( '--access=roles needs --role=<slugs>.', 'performant-document-library' );
		}
		foreach ( $roles as $slug ) {
			if ( ! wp_roles()->is_role( $slug ) ) {
				/* translators: %s: a role slug. */
				return sprintf( __( 'Unknown role: %s', 'performant-document-library' ), $slug );
			}
		}
		return '';
	}

	/**
	 * The slugs of --role.
	 *
	 * @param array<string,string> $assoc Named arguments.
	 * @return string[]
	 */
	private static function role_slugs( array $assoc ): array {
		return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) ( $assoc['role'] ?? '' ) ) ), static fn( string $slug ): bool => '' !== $slug ) ) );
	}

	/**
	 * Term IDs by taxonomy from --category and --type, or the message for an unknown slug.
	 *
	 * @param array<string,string> $assoc Named arguments.
	 * @return array<string,int[]>|string
	 */
	private function terms_from( array $assoc ) {
		$options = array(
			/* translators: %s: a category slug. */
			'category' => array( DocumentType::CATEGORY, __( 'Unknown category: %s', 'performant-document-library' ) ),
			/* translators: %s: a document type slug. */
			'type'     => array( DocumentType::TYPE, __( 'Unknown type: %s', 'performant-document-library' ) ),
		);
		$terms = array();
		foreach ( $options as $key => list( $taxonomy, $unknown ) ) {
			$slugs = array_filter( array_map( 'trim', explode( ',', (string) ( $assoc[ $key ] ?? '' ) ) ), static fn( string $slug ): bool => '' !== $slug );
			foreach ( $slugs as $slug ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( ! $term instanceof \WP_Term ) {
					return sprintf( $unknown, $slug );
				}
				$terms[ $taxonomy ][] = $term->term_id;
			}
		}
		return $terms;
	}

	/**
	 * A new current version for a document (F1 checks 3 to 9).
	 *
	 * @param string[]             $args  The ID and the path.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>}
	 */
	public function run_add_version( array $args, array $assoc ): array {
		Lifecycle::maybe_set_up_site();
		$id    = absint( $args[0] ?? 0 );
		$path  = (string) ( $args[1] ?? '' );
		$error = $this->version_refusal( $id, $path, $assoc );
		if ( '' !== $error ) {
			return self::result( 2, array( $error ) );
		}
		$checked = Upload::check_local( $path );
		$version = is_wp_error( $checked ) ? $checked : Documents::add_version(
			$id,
			$checked,
			array(
				'label' => mb_substr( (string) ( $assoc['label'] ?? '' ), 0, 40 ),
				'date'  => (string) ( $assoc['date'] ?? wp_date( 'Y-m-d' ) ),
				'note'  => mb_substr( (string) ( $assoc['note'] ?? '' ), 0, 200 ),
			),
			'copy'
		);
		if ( is_wp_error( $version ) ) {
			return self::result( 1, array( $version->get_error_message() ) );
		}
		$row = Versions::get( $version );
		$num = $row && ! is_wp_error( $row ) ? (int) ( (array) $row )['number'] : 0;
		/* translators: 1: version number, 2: document ID. */
		return self::result( 0, array( sprintf( __( 'Added version %1$d to %2$d.', 'performant-document-library' ), $num, $id ) ) );
	}

	/**
	 * Why add-version must stop before doing anything, or ''.
	 *
	 * @param int                  $id    Document ID.
	 * @param string               $path  The file.
	 * @param array<string,string> $assoc Named arguments.
	 */
	private function version_refusal( int $id, string $path, array $assoc ): string {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || DocumentType::POST_TYPE !== $post->post_type ) {
			/* translators: %s: the ID as given. */
			return sprintf( __( 'Document %s does not exist.', 'performant-document-library' ), $id );
		}
		if ( 'trash' === $post->post_status ) {
			/* translators: %d: document ID. */
			return sprintf( __( 'Document %d is in the trash. Restore it first.', 'performant-document-library' ), $id );
		}
		if ( '' === $path || ! file_exists( $path ) ) {
			/* translators: %s: the path as given. */
			return sprintf( __( 'No such file: %s', 'performant-document-library' ), $path );
		}
		if ( isset( $assoc['date'] ) && ! self::is_date( (string) $assoc['date'] ) ) {
			return __( 'The --date must be a real date as YYYY-MM-DD.', 'performant-document-library' );
		}
		return '';
	}

	/**
	 * Check every kept version, 500 rows at a time, bounded by the caps (Must never 7).
	 * Output holds ids, numbers and the problem word only (Must never 1).
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>}
	 */
	public function run_verify( array $args, array $assoc ): array {
		unset( $args );
		Lifecycle::maybe_set_up_site();
		if ( ! in_array( (string) ( $assoc['format'] ?? 'table' ), array( 'table', 'json', 'csv' ), true ) ) {
			return self::result( 2, array( __( 'Unknown --format: use table, json or csv.', 'performant-document-library' ) ) );
		}
		$items   = array();
		$missing = array();
		$checked = 0;
		$after   = 0;
		$more    = false;
		do {
			$rows = Versions::kept_after( $after, self::CHUNK );
			if ( is_wp_error( $rows ) ) {
				// A failed read is never "nothing missing": the list stays as it was.
				return self::result( 1, array( __( "The plugin's table can't be read.", 'performant-document-library' ) ) );
			}
			foreach ( $rows as $row ) {
				$row   = (array) $row;
				$after = (int) $row['id'];
				++$checked;
				$problem = self::problem( (string) $row['stored_name'], (string) $row['sha256'] );
				if ( '' === $problem ) {
					continue;
				}
				$missing[] = 'missing' === $problem ? $after : 0;
				$items[]   = array(
					'id'       => $after,
					'document' => (int) $row['doc_id'],
					'number'   => (int) $row['number'],
					'problem'  => $problem,
				);
			}
			$more = count( $rows ) >= self::CHUNK;
		} while ( $more );
		Status::replace_missing( array_values( array_filter( $missing ) ) );
		$changed = count( array_filter( $items, static fn( array $item ): bool => 'changed' === $item['problem'] ) );
		/* translators: 1: kept files checked, 2: missing, 3: changed. */
		$line = sprintf( __( '%1$d kept files checked, %2$d missing, %3$d changed.', 'performant-document-library' ), $checked, count( $items ) - $changed, $changed );
		return self::result( $items ? 1 : 0, array( $line ), $items );
	}

	/**
	 * Why a stored file fails: 'missing', 'changed', or '' when it is fine.
	 *
	 * @param string $stored_name The stored name.
	 * @param string $sha256      The row's hash.
	 */
	private static function problem( string $stored_name, string $sha256 ): string {
		if ( ! Store::readable( $stored_name ) ) {
			return 'missing';
		}
		$hash = hash_file( 'sha256', (string) Store::path( $stored_name ) );
		return false === $hash ? 'missing' : ( hash_equals( $sha256, $hash ) ? '' : 'changed' );
	}

	/**
	 * Run the folder check (one request, to the site itself) and print its state.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>}
	 */
	public function run_protection( array $args, array $assoc ): array {
		unset( $args, $assoc );
		Lifecycle::maybe_set_up_site();
		$result = ProtectionCheck::run();
		switch ( $result['state'] ) {
			case 'unwritable':
				return self::result( 1, array( __( "The documents folder can't be written.", 'performant-document-library' ) ) );
			case 'blocked':
				return self::result( 0, array( __( 'Your web server refuses direct requests to the documents folder.', 'performant-document-library' ), 'blocked' ) );
			case 'open':
				return self::result( 0, array( __( 'Your web server would hand over a file from the documents folder to someone who knew its exact address. To close this, add the rule shown on the Document Library screen to your server\'s configuration.', 'performant-document-library' ), 'open' ) );
		}
		/* translators: %s: the transport error's code and message. */
		$line = sprintf( __( 'The check could not reach this site from itself: %s. Try again, or ask your host.', 'performant-document-library' ), $result['error'] );
		return self::result( 1, array( $line, 'unknown' ) );
	}

	/**
	 * Set or clear one document's end date; exit 2 and no change for a usage error.
	 *
	 * @param string[]             $args  Positional arguments: the document ID.
	 * @param array<string,string> $assoc Named arguments: date or clear.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>}
	 */
	public function run_expiry( array $args, array $assoc ): array {
		Lifecycle::maybe_set_up_site();
		$id    = isset( $args[0] ) ? absint( $args[0] ) : 0;
		$clear = isset( $assoc['clear'] );
		$date  = isset( $assoc['date'] ) ? Expiry::clean( $assoc['date'] ) : '';
		if ( $id < 1 || DocumentType::POST_TYPE !== get_post_type( $id ) ) {
			return self::result( 2, array( __( 'That is not a document.', 'performant-document-library' ) ) );
		}
		if ( isset( $assoc['date'] ) === $clear ) {
			return self::result( 2, array( __( 'Give one of --date=<YYYY-MM-DD> or --clear.', 'performant-document-library' ) ) );
		}
		if ( ! $clear && '' === $date ) {
			return self::result( 2, array( __( 'Unknown --date: use a real date as YYYY-MM-DD.', 'performant-document-library' ) ) );
		}
		if ( $clear ) {
			delete_post_meta( $id, DocumentType::META_EXPIRES );
			return self::result( 0, array( __( 'Cleared.', 'performant-document-library' ) ) );
		}
		update_post_meta( $id, DocumentType::META_EXPIRES, $date );
		return self::result( 0, array( __( 'Set.', 'performant-document-library' ) ) );
	}

	/**
	 * Whether the text is YYYY-MM-DD and a real date.
	 *
	 * @param string $date Date text.
	 */
	private static function is_date( string $date ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * A CSV into documents, one row at a time (F15).
	 *
	 * @param string[]             $args  The CSV path.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>,refused?:int[]}
	 */
	public function run_import( array $args, array $assoc ): array {
		Lifecycle::maybe_set_up_site();
		$path = (string) ( $args[0] ?? '' );
		$scan = Importer::scan( $path );
		if ( '' !== $scan['error'] ) {
			return self::result( 2, array( $scan['error'] ) );
		}
		$lines   = $scan['warnings'];
		$refused = array();
		$added   = 0;
		$dry     = isset( $assoc['dry-run'] );
		Importer::each_row(
			$path,
			function ( array $row, int $line ) use ( &$lines, &$refused, &$added, $assoc, $dry, $path ) {
				$done = Importer::from_row( $row, dirname( $path ), isset( $assoc['publish'] ), $dry );
				if ( is_wp_error( $done ) ) {
					$refused[] = count( $lines );
					/* translators: 1: the CSV line number, 2: why the row was refused. */
					$lines[] = sprintf( __( 'Line %1$d: %2$s', 'performant-document-library' ), $line, $done->get_error_message() );
					return;
				}
				++$added;
				if ( is_array( $done ) ) {
					/* translators: 1: the title, 2: the file column. */
					$lines[] = sprintf( __( 'would add: %1$s (%2$s)', 'performant-document-library' ), $done['title'], $done['file'] );
				}
			}
		);
		/* translators: 1: rows added, 2: rows refused. */
		$lines[]           = sprintf( __( '%1$d added, %2$d refused.', 'performant-document-library' ), $added, count( $refused ) );
		$result            = self::result( $refused ? 1 : 0, $lines );
		$result['refused'] = $refused;
		return $result;
	}

	/**
	 * Media Library attachments into documents (F15).
	 *
	 * @param string[]             $args  Attachment IDs.
	 * @param array<string,string> $assoc Named arguments.
	 * @return array{code:int,lines:string[],items:array<int,array<string,mixed>>,refused?:int[]}
	 */
	public function run_import_media( array $args, array $assoc ): array {
		Lifecycle::maybe_set_up_site();
		$terms = $this->terms_from( $assoc );
		if ( is_string( $terms ) ) {
			return self::result( 2, array( $terms ) );
		}
		$error = $args ? $this->role_refusal( $assoc ) : __( 'Give at least one attachment ID.', 'performant-document-library' );
		if ( '' === $error && isset( $assoc['access'] ) && ! in_array( $assoc['access'], array( 'public', 'members', 'roles' ), true ) ) {
			$error = __( 'Unknown --access: use public, members or roles.', 'performant-document-library' );
		}
		foreach ( $args as $given ) {
			if ( '' === $error && 'attachment' !== get_post_type( absint( $given ) ) ) {
				/* translators: %s: the ID as given. */
				$error = sprintf( __( 'Not an attachment: %s', 'performant-document-library' ), $given );
			}
		}
		if ( '' !== $error ) {
			return self::result( 2, array( $error ) );
		}
		$lines   = array();
		$refused = array();
		$added   = 0;
		foreach ( $args as $given ) {
			$id   = absint( $given );
			$done = Importer::from_attachment( $id, $terms, (string) ( $assoc['access'] ?? 'public' ), self::role_slugs( $assoc ), isset( $assoc['publish'] ) );
			if ( is_wp_error( $done ) ) {
				$refused[] = count( $lines );
				/* translators: 1: the attachment ID, 2: why it was refused. */
				$lines[] = sprintf( __( 'Refused %1$d: %2$s', 'performant-document-library' ), $id, $done->get_error_message() );
				continue;
			}
			++$added;
			/* translators: 1: document ID, 2: its title. */
			$lines[] = sprintf( __( 'Added %1$d: %2$s', 'performant-document-library' ), $done, get_the_title( $done ) );
		}
		/* translators: 1: files added, 2: files refused. */
		$lines[]           = sprintf( __( '%1$d added, %2$d refused.', 'performant-document-library' ), $added, count( $refused ) );
		$result            = self::result( $refused ? 1 : 0, $lines );
		$result['refused'] = $refused;
		return $result;
	}
}
