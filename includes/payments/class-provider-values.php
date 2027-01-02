<?php
/**
 * What the classes of several providers need in the same way.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Names of a try, and amounts that arrive as numbers with a point.
 *
 * @internal
 */
trait Provider_Values {

	/**
	 * A name for one try, twenty letters and digits: the payment can be found by the first
	 * sixteen. The end is different each time, since providers refuse a name they have seen.
	 */
	protected static function named( array $order ) {
		return substr( $order['reference'], 0, 16 ) . sprintf( '%02x', $order['fresh'] % 256 ) . bin2hex( random_bytes( 1 ) );
	}

	/** An amount as units, also when JSON made a number of it: 19.9 is written the same everywhere. */
	protected static function counted( $amount, $currency ) {
		// Without the separators and the comma of a locale.
		return (int) Units::of( is_float( $amount ) ? number_format( $amount, 4, '.', '' ) : $amount, $currency );
	}

	/** HTTP status of a refusal; 0 when there was no answer. */
	protected static function refusal( \WP_Error $error ) {
		return (int) self::at( (array) $error->get_error_data(), 'http' );
	}
}
