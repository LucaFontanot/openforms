<?php
/**
 * What can be done after an answer without making the visitor wait.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * What can be done after an answer without making the visitor wait.
 *
 * @internal
 */
class After_Response {

	private static $knocked = false;

	/**
	 * Whether running now makes no visitor wait: the answer can be closed first, or there is no
	 * visitor. On mod_php a request ends only when its last line has run.
	 */
	public static function can_run_here() {
		$free = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' ) || 'cli' === PHP_SAPI || wp_doing_cron()
			|| ( is_admin() && ! wp_doing_ajax() && current_user_can( 'edit_posts' ) );
		return (bool) Submission::filtered( 'liberonda_forms_jobs_inline', $free );
	}

	/** The script of the form asks the queue itself: the server need not. */
	public static function expect_ping() {
		self::$knocked = true;
	}

	/** Ask the queue route to do the work in a request of its own, without waiting for it. */
	public static function knock() {
		if ( self::$knocked ) {
			return;
		}
		self::$knocked = true;
		wp_remote_post(
			rest_url( Rest::NS . '/queue' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			)
		);
	}
}
