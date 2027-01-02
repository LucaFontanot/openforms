<?php
/**
 * Amounts as whole numbers.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Languages;
use Liberonda\Forms\Money;

defined( 'ABSPATH' ) || exit;

/**
 * Money is counted in the smallest unit of its currency, never in fractions: 1990 is 19.90 euros
 * and 1990 yen.
 *
 * @internal
 */
class Units {

	/** The largest amount a payment may have: every provider refuses less than this. */
	const MOST = 99999999;

	/**
	 * A decimal as units, or null when it is not an amount. Read digit by digit: 19.90 * 100 is
	 * not 1990 for a computer.
	 *
	 * @param mixed  $decimal "19.9".
	 * @param string $code    Currency.
	 * @return int|null
	 */
	public static function of( $decimal, $code ) {
		$places = Money::decimals( $code );
		if ( ! is_scalar( $decimal ) || is_bool( $decimal ) || ! preg_match( '/^(-?)(\d{1,12})(?:\.(\d{1,10}))?$/D', trim( (string) $decimal ), $m ) ) {
			return null;
		}
		$rest  = isset( $m[3] ) ? $m[3] : '';
		$units = (int) ( $m[2] . str_pad( substr( $rest, 0, $places ), $places, '0' ) );
		if ( strlen( $rest ) > $places && (int) $rest[ $places ] >= 5 ) {
			++$units;
		}
		return '-' === $m[1] ? -$units : $units;
	}

	/** Units as a decimal, "19.90". */
	public static function decimal( $units, $code ) {
		$places = Money::decimals( $code );
		$text   = str_pad( (string) abs( (int) $units ), $places + 1, '0', STR_PAD_LEFT );
		$text   = $places ? substr( $text, 0, -$places ) . '.' . substr( $text, -$places ) : $text;
		return ( $units < 0 ? '-' : '' ) . $text;
	}

	/** An amount as people write it. */
	public static function show( $units, $code, $lang = '' ) {
		return Money::show( self::decimal( $units, $code ), $code, '' !== (string) $lang ? $lang : Languages::current() );
	}

	/**
	 * A part of an amount, half a unit rounded up.
	 *
	 * @param int $units  Amount.
	 * @param int $points Hundredths of a percent: 2200 is 22%.
	 * @param int $of     What the whole is, in the same points.
	 */
	public static function share( $units, $points, $of = 10000 ) {
		return intdiv( 2 * $units * $points + $of, 2 * $of );
	}

	/** "22.5" percent as 2250 points, 0 to 100%. */
	public static function points( $percent ) {
		$points = self::of( is_string( $percent ) ? str_replace( ',', '.', $percent ) : $percent, 'EUR' );
		return null === $points ? 0 : min( 10000, max( 0, $points ) );
	}
}
