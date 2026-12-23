<?php
/**
 * The folder check: can the web server hand over a file of the documents folder by its address? (SPEC F6)
 *
 * @package Performant\DocumentLibrary
 */

namespace Performant\DocumentLibrary;

use Performant\DocumentLibrary\Core\Events;

/**
 * Runs only when the owner presses "Check now". The one request goes to the site itself, so it does not
 * use CORE C7. The probe's name and token are never logged or printed.
 */
class ProtectionCheck {

	/**
	 * Write a probe, request it once, delete it, store and log the result.
	 *
	 * @return array{state: string, error: string} state is open, blocked, unknown or unwritable.
	 */
	public static function run(): array {
		$probe = Store::write_probe();
		if ( false === $probe ) {
			return array(
				'state' => 'unwritable',
				'error' => '',
			);
		}
		$uploads = wp_upload_dir( null, false );
		$url     = trailingslashit( $uploads['baseurl'] ) . Store::FOLDER . '/' . $probe['name'];
		$started = microtime( true );
		try {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => 5,
					'redirection'         => 0,
					'limit_response_size' => 4096,
				)
			);
		} finally {
			Store::delete( $probe['name'] );
		}
		$ms     = (int) round( ( microtime( true ) - $started ) * 1000 );
		$error  = '';
		$status = 0;
		if ( is_wp_error( $response ) ) {
			$state = 'unknown';
			$error = $response->get_error_code() . ': ' . $response->get_error_message();
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = (string) wp_remote_retrieve_body( $response );
			$state  = 200 === $status && false !== strpos( $body, $probe['token'] ) ? 'open' : 'blocked';
		}
		Status::update(
			array(
				'protection'         => $state,
				'protection_checked' => time(),
			)
		);
		Events::record(
			'protection_check',
			array(
				'host'   => self::host( $url ),
				'status' => $status,
				'ms'     => $ms,
				'result' => $state,
			)
		);
		return array(
			'state' => $state,
			'error' => $error,
		);
	}

	/**
	 * The NGINX rule shown for an open folder (SPEC §15.1), anchored to the uploads folder's path.
	 */
	public static function rule(): string {
		$uploads = wp_upload_dir( null, false );
		$path    = rtrim( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ), '/' );
		return 'location ~* ^' . preg_quote( $path, '~' ) . '/(sites/[0-9]+/)?' . Store::FOLDER . '/ { deny all; }';
	}

	/**
	 * Lower-case host of a URL, with :port when one is set.
	 *
	 * @param string $url The URL.
	 */
	private static function host( string $url ): string {
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		return isset( $parts['port'] ) ? $host . ':' . $parts['port'] : $host;
	}
}
