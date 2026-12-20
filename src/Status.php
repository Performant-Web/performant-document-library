<?php
/**
 * The status header's line and the run state in the option perfdocs_state (SPEC F6, §9).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

/**
 * The header never fails because of what it reports on: a table that can't be read leaves out the downloads part.
 */
class Status {

	const OPTION = 'perfdocs_state';

	const MISSING_MAX = 50;

	/**
	 * The state, merged over the defaults, so a missing or damaged option reads as the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$defaults = Lifecycle::default_state();
		$stored   = get_option( self::OPTION );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$state = array_merge( $defaults, $stored );
		if ( ! is_array( $state['missing'] ) ) {
			$state['missing'] = array();
		}
		return $state;
	}

	/**
	 * Change some keys of the state.
	 *
	 * @param array<string, mixed> $changes Keys and new values.
	 */
	public static function update( array $changes ): void {
		update_option( self::OPTION, array_merge( self::state(), $changes ), false );
	}

	/**
	 * Version ids whose file is missing.
	 *
	 * @return int[]
	 */
	public static function missing(): array {
		return array_values( array_map( 'intval', self::state()['missing'] ) );
	}

	/**
	 * Enter a version in the missing list; true only when newly entered.
	 *
	 * @param int $version_id Version id.
	 */
	public static function add_missing( int $version_id ): bool {
		$missing = self::missing();
		if ( in_array( $version_id, $missing, true ) || count( $missing ) >= self::MISSING_MAX ) {
			return false;
		}
		$missing[] = $version_id;
		self::update( array( 'missing' => $missing ) );
		return true;
	}

	/**
	 * Take versions out of the missing list.
	 *
	 * @param int|int[] $version_ids One id or several.
	 */
	public static function remove_missing( $version_ids ): void {
		$ids     = array_map( 'intval', (array) $version_ids );
		$missing = self::missing();
		$kept    = array_values( array_diff( $missing, $ids ) );
		if ( $kept !== $missing ) {
			self::update( array( 'missing' => $kept ) );
		}
	}

	/**
	 * The count for the header: "50 or more" once the list is full.
	 */
	public static function missing_count_label(): string {
		$count = count( self::missing() );
		return $count >= self::MISSING_MAX ? __( '50 or more', 'performant-document-library' ) : number_format_i18n( $count );
	}

	/**
	 * The header's first matching line.
	 *
	 * @return array{colour: string, text: string}
	 */
	public static function header(): array {
		$error = (string) self::state()['table_error'];
		if ( '' !== $error ) {
			/* translators: %s: the database's error text. */
			return self::line( 'red', sprintf( __( "The plugin's table could not be created: %s", 'performant-document-library' ), $error ) );
		}
		if ( ! Store::ensure() ) {
			return self::line( 'red', __( "The documents folder can't be written. Ask your host to make the uploads folder writable.", 'performant-document-library' ) );
		}
		// The three amber lines (milestone 3) go here.
		$counts = (array) wp_count_posts( DocumentType::POST_TYPE );
		unset( $counts['trash'], $counts['auto-draft'] );
		if ( array_sum( array_map( 'intval', $counts ) ) > 0 ) {
			return self::line( 'green', self::green_text( (int) ( $counts['publish'] ?? 0 ) ) );
		}
		return self::line( 'grey', __( 'No documents yet. Add one, or add several files at once.', 'performant-document-library' ) );
	}

	/**
	 * The green line's text.
	 *
	 * @param int $published Published documents.
	 */
	private static function green_text( int $published ): string {
		/* translators: %s: number of documents. */
		$text      = sprintf( _n( '%s document published.', '%s documents published.', $published, 'performant-document-library' ), number_format_i18n( $published ) );
		$downloads = Versions::total_downloads();
		if ( is_wp_error( $downloads ) ) {
			return $text;
		}
		/* translators: %s: number of downloads. */
		return $text . ' ' . sprintf( _n( '%s download counted.', '%s downloads counted.', $downloads, 'performant-document-library' ), number_format_i18n( $downloads ) );
	}

	/**
	 * One header line.
	 *
	 * @param string $colour red, green or grey.
	 * @param string $text   The text.
	 * @return array{colour: string, text: string}
	 */
	private static function line( string $colour, string $text ): array {
		return array(
			'colour' => $colour,
			'text'   => $text,
		);
	}

	/**
	 * Print the header, inside our screen only.
	 */
	public static function render_header(): void {
		$header  = self::header();
		$classes = array(
			'red'   => 'notice-error',
			'green' => 'notice-success',
			'grey'  => 'notice-info',
		);
		printf(
			'<div class="notice %1$s inline perfdocs-status perfdocs-status-%2$s"><p>%3$s</p></div>',
			esc_attr( $classes[ $header['colour'] ] ?? 'notice-info' ),
			esc_attr( $header['colour'] ),
			esc_html( $header['text'] )
		);
	}
}
