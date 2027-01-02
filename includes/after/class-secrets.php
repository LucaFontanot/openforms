<?php
/**
 * Passwords on their way from the form to a new account.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * Held in the memory of the request that brought them, for the entry they came with, and never
 * written anywhere. An entry released later from the quarantine has none: its account is set up
 * by mail.
 *
 * @internal
 */
class Secrets {

	/** Entry id => field key => password. */
	private static $held = array();

	/** Entry id => whether a visitor is waiting for the answer. */
	private static $live = array();

	/**
	 * Keeps the passwords of an entry until drop().
	 *
	 * @param int   $entry_id Entry.
	 * @param array $secrets  Field key => password.
	 * @param bool  $live     True when a visitor sent it, false when code of the site did.
	 */
	public static function hold( $entry_id, array $secrets, $live ) {
		self::$held[ (int) $entry_id ] = $secrets;
		self::$live[ (int) $entry_id ] = (bool) $live;
	}

	/** Whether the person who sent the entry is waiting for the answer of this request. */
	public static function live( $entry_id ) {
		return ! empty( self::$live[ $entry_id ] );
	}

	/** One password, or ''. */
	public static function get( $entry_id, $key ) {
		return isset( self::$held[ $entry_id ][ $key ] ) && is_string( self::$held[ $entry_id ][ $key ] ) ? self::$held[ $entry_id ][ $key ] : '';
	}

	/** Forgets them. */
	public static function drop( $entry_id ) {
		unset( self::$held[ $entry_id ], self::$live[ $entry_id ] );
	}
}
