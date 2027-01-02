<?php
/**
 * What a caller of the form API may not change.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The PHP API is free: its caller is code of the site. Somebody who speaks through it for
 * another, such as the abilities, sets a check that runs on the very document being saved, so
 * that no save of anyone else can slip in between looking and writing.
 *
 * @internal
 */
class Form_Gate {

	/** @var callable|null */
	private static $check = null;

	/**
	 * Runs $work with a check: it gets the stored document and the one about to be saved, and
	 * gives a WP_Error to refuse. While it runs, publishing also never reopens a closed form.
	 */
	public static function during( callable $check, callable $work ) {
		$before      = self::$check;
		self::$check = $check;
		try {
			return $work();
		} finally {
			self::$check = $before;
		}
	}

	/** Whether somebody speaks for another now. */
	public static function guarded() {
		return null !== self::$check;
	}

	/** @return \WP_Error|null */
	public static function refuse( array $stored, array $next ) {
		return self::$check ? call_user_func( self::$check, $stored, $next ) : null;
	}
}
