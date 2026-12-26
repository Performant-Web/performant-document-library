<?php
/**
 * The public REST route the library's script calls (SPEC §9, F4).
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use Performant\DocumentLibrary\Front\Library;
use Performant\DocumentLibrary\Front\Query;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET performant-docs/v1/documents`: only reads, and returns what the page itself would show that visitor.
 * `GET performant-docs/v1/status`: the managers' read-only status, for managers only.
 */
class Rest {

	const NAMESPACE = 'performant-docs/v1';

	/**
	 * Hook up registration.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
	}

	/**
	 * Register the route.
	 */
	public static function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/documents',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'documents' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
	}

	/**
	 * Only people who may manage documents: 401 when logged out, 403 when logged in without the capability.
	 *
	 * @return true|WP_Error
	 */
	public static function can_manage() {
		if ( current_user_can( DocumentType::capability() ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'You are not allowed to do this.', 'performant-document-library' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Answer the status: the header, the counts, the downloads, the protection check and the missing files.
	 */
	public static function status(): WP_REST_Response {
		$state     = Status::state();
		$downloads = Versions::total_downloads();
		$checked   = (int) $state['protection_checked'];
		$header    = Status::header() + array( 'links' => array() ); // The answer always carries links.
		return new WP_REST_Response(
			array(
				'header'     => $header,
				'counts'     => Status::counts(),
				'downloads'  => is_wp_error( $downloads ) ? null : (int) $downloads,
				'protection' => array(
					'state'   => (string) $state['protection'],
					'checked' => $checked ? gmdate( 'c', $checked ) : null,
				),
				'missing'    => count( Status::missing() ),
			)
		);
	}

	/**
	 * The route's URL.
	 */
	public static function url(): string {
		return rest_url( self::NAMESPACE . '/documents' );
	}

	/**
	 * Answer a listing request.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function documents( WP_REST_Request $request ) {
		$bad = self::refuse( (array) $request->get_query_params() );
		if ( $bad ) {
			$data = array(
				'status' => 400,
				'param'  => $bad,
			);
			return new WP_Error( 'perfdocs_bad_request', $bad . ' is not valid.', $data );
		}
		$params   = (array) $request->get_query_params();
		$settings = Query::settings( $params );
		$asked    = Query::request(
			array(
				'dl_s'    => $params['s'] ?? '',
				'dl_cat'  => $params['cat'] ?? '',
				'dl_type' => $params['type'] ?? '',
				'dl_sort' => $params['sort'] ?? '',
				'dl_page' => $params['page'] ?? '',
				'dl_per'  => $params['per'] ?? '',
				'dl_doc'  => $params['doc'] ?? '',
			),
			$settings
		);

		$asked['base']     = self::own_page( $params['from'] ?? '' );
		$asked['zip_form'] = max( 1, (int) ( $params['zip_form'] ?? 1 ) );

		$result = Query::run( $settings, $asked );
		return new WP_REST_Response(
			array(
				'html'  => Library::results_html( $settings, $asked, $result ),
				'total' => $result['total'],
				'pages' => $result['pages'],
			)
		);
	}

	/**
	 * The address of the page the library is on, for links in the answer: this site's, without `dl_` values, else ''.
	 *
	 * @param mixed $from The `from` parameter.
	 */
	private static function own_page( $from ): string {
		$url  = is_scalar( $from ) ? esc_url_raw( (string) $from ) : '';
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( '' === $url || ! is_string( $host ) || wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
			return '';
		}
		return remove_query_arg( array( 'dl_s', 'dl_cat', 'dl_type', 'dl_sort', 'dl_page', 'dl_per', 'dl_doc' ), $url );
	}

	/**
	 * The name of the first malformed parameter, or ''.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 */
	private static function refuse( array $params ): string {
		foreach ( $params as $name => $value ) {
			if ( ! is_scalar( $value ) && ! in_array( $name, array( 'categories', 'types', 'columns' ), true ) ) {
				return (string) $name;
			}
		}
		$text  = static fn( string $key ): string => isset( $params[ $key ] ) && is_scalar( $params[ $key ] ) ? (string) $params[ $key ] : '';
		$whole = static fn( string $value ): bool => 1 === preg_match( '/^[0-9]{1,9}$/', $value );
		if ( mb_strlen( trim( $text( 's' ) ) ) > Query::SEARCH_MAX ) {
			return 's';
		}
		if ( isset( $params['per_page'] ) && ( ! $whole( $text( 'per_page' ) ) || (int) $text( 'per_page' ) < 10 || (int) $text( 'per_page' ) > 100 ) ) {
			return 'per_page';
		}
		if ( isset( $params['per'] ) && ( ! $whole( $text( 'per' ) ) || (int) $text( 'per' ) < 10 || (int) $text( 'per' ) > 100 ) ) {
			return 'per';
		}
		if ( isset( $params['sort'] ) && ! in_array( $text( 'sort' ), Query::ORDERS, true ) ) {
			return 'sort';
		}
		if ( isset( $params['layout'] ) && ! in_array( $text( 'layout' ), Query::LAYOUTS, true ) ) {
			return 'layout';
		}
		if ( isset( $params['grid_columns'] ) && ! $whole( $text( 'grid_columns' ) ) ) {
			return 'grid_columns';
		}
		foreach ( array( 'cat', 'type', 'page', 'doc', 'zip_form' ) as $key ) {
			if ( isset( $params[ $key ] ) && ( ! $whole( $text( $key ) ) || ( in_array( $key, array( 'page', 'zip_form' ), true ) && (int) $text( $key ) < 1 ) ) ) {
				return $key;
			}
		}
		return self::refuse_lists( $params, $text, $whole );
	}

	/**
	 * Check the list parameters: columns by name, categories and types by id.
	 *
	 * @param array<string, mixed> $params Query parameters.
	 * @param callable             $text   Reads a parameter as text.
	 * @param callable             $whole  Whether a string is a whole number.
	 */
	private static function refuse_lists( array $params, callable $text, callable $whole ): string {
		if ( isset( $params['columns'] ) ) {
			foreach ( explode( ',', $text( 'columns' ) ) as $column ) {
				if ( ! in_array( trim( $column ), Query::COLUMNS, true ) ) {
					return 'columns';
				}
			}
		}
		foreach ( explode( ',', $text( 'card' ) ) as $item ) {
			if ( isset( $params['card'] ) && '' !== trim( $item ) && ! in_array( trim( $item ), Query::CARD_ITEMS, true ) ) {
				return 'card';
			}
		}
		foreach ( array( 'categories', 'types' ) as $key ) {
			foreach ( isset( $params[ $key ] ) ? explode( ',', $text( $key ) ) : array() as $id ) {
				if ( '' !== trim( $id ) && ! $whole( trim( $id ) ) ) {
					return $key;
				}
			}
		}
		return '';
	}
}
