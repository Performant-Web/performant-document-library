<?php
/**
 * Test-only: LiteSpeed Cache believes it runs behind a LiteSpeed web server. tests/ never ships (.distignore).
 *
 * The dev stack is Apache, where LiteSpeed Cache turns its page cache off: it caches only when the
 * server says it can (the X-LSCACHE server variable, set by LiteSpeed's web server). This sets that
 * variable before the plugin loads, so the plugin decides per request whether a page may be cached and
 * says so in its X-LiteSpeed-Cache-Control header, exactly as on a LiteSpeed server, where that header
 * is what the server's page cache obeys. tests/e2e/alongside.spec.ts copies it into wp-content/mu-plugins
 * for the LiteSpeed case and removes it afterwards.
 *
 * @package Performant\DocumentLibrary
 */

$_SERVER['X-LSCACHE'] = 'on';
