<?php
/**
 * Actions that other plugins listen to.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * A listener that fails must not undo or hide what already happened.
 *
 * @internal
 */
class Hooks {

	/**
	 * do_action() for which a failing callback is only logged.
	 *
	 * @param string $name    Hook, starting with "openforms_".
	 * @param mixed  ...$args Arguments.
	 */
	public static function action( $name, ...$args ) {
		try {
			do_action( $name, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- every name starts with openforms_.
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
	}

	/** Work of WP-Cron as a callback: a failure is only logged, so the events after it still run. */
	public static function safe( callable $work ): \Closure {
		return static function () use ( $work ) {
			try {
				$work();
			} catch ( \Throwable $e ) {
				Submission::log( $e );
			}
		};
	}
}
