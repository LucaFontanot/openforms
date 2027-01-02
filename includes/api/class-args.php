<?php
/**
 * Arguments that other plugins pass to the public classes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

defined( 'ABSPATH' ) || exit;

/**
 * The public methods never throw: what cannot be an argument is answered with an error.
 *
 * @internal
 */
class Args {

	/** An id, or 0, which nothing has. */
	public static function id( $value ) {
		return is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : 0;
	}

	/** True when each of the keys is absent, null or a single value. */
	public static function single( array $args, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $args[ $key ] ) && ! is_scalar( $args[ $key ] ) ) {
				return false;
			}
		}
		return true;
	}

	public static function bad( $message = '' ) {
		return new \WP_Error( 'liberonda_forms_invalid', $message ? $message : __( 'An argument has the wrong type.', 'liberonda-forms' ), array( 'status' => 400 ) );
	}
}
