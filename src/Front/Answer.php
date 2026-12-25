<?php
/**
 * One decided answer to a stable-link request (SPEC F2).
 *
 * @package Performant\DocumentLibrary\Front
 */

namespace Performant\DocumentLibrary\Front;

/**
 * Plain data, so the decision can be tested without sending anything.
 */
class Answer {

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	public int $status;

	/**
	 * Header name => value.
	 *
	 * @var array<string, string>
	 */
	public array $headers = array();

	/**
	 * Where a 302 goes.
	 *
	 * @var string
	 */
	public string $location = '';

	/**
	 * The version row, for a 200.
	 *
	 * @var array<string,mixed>|null
	 */
	public ?array $version = null;

	/**
	 * The version's ID, for a 200.
	 *
	 * @var int
	 */
	public int $version_id = 0;

	/**
	 * The file's path, for a 200.
	 *
	 * @var string
	 */
	public string $path = '';

	/**
	 * The document, for a 200.
	 *
	 * @var int
	 */
	public int $doc_id = 0;

	/**
	 * First byte of a 206.
	 *
	 * @var int
	 */
	public int $offset = 0;

	/**
	 * Bytes of a 206; -1 is the whole file.
	 *
	 * @var int
	 */
	public int $length = -1;

	/**
	 * Whether the requester is a manager.
	 *
	 * @var bool
	 */
	public bool $is_manager = false;

	/**
	 * The zip's entries, for a 200 from F11: name, path, size, crc, dos_time, dos_date, doc_id, version_id.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $entries = array();

	/**
	 * Start an answer.
	 *
	 * @param int                  $status  HTTP status.
	 * @param array<string,string> $headers Extra headers.
	 */
	public function __construct( int $status, array $headers = array() ) {
		$this->status  = $status;
		$this->headers = array_merge( array( 'Cache-Control' => 'private, no-cache' ), $headers );
	}
}
