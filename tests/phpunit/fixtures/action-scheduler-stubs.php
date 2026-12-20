<?php
/**
 * Recording stand-ins for Action Scheduler's functions, loaded by JobsTest in a separate process.
 *
 * @package Performant\DocumentLibrary
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO, WordPress.NamingConventions.PrefixAllGlobals

/**
 * Record the call.
 *
 * @param string $hook  Hook.
 * @param array  $args  Arguments.
 * @param string $group Group.
 */
function as_enqueue_async_action( $hook, $args = array(), $group = '' ) {
	$GLOBALS['perfdocs_as_calls'][] = array( $hook, $args, $group );
	return 1;
}

/**
 * Do nothing.
 */
function as_unschedule_all_actions() {
	return null;
}
