<?php
/**
 * Works out the formulas of calculations.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Walks the tree of Formula_Parser. assets/public/calc.js does the same, step by step.
 *
 * A value is { n: number, s: texts of the answers or null, v: their numbers, t: written in the
 * formula as text, c: how many things the field counts for, only for a group of rows }. An unanswered field is 0 and an empty text. Dividing by zero gives 0. A
 * number beyond LARGEST is no result at all.
 */
class Formula {

	const LARGEST = 1e15;

	/** What a field brings when it is not answered. */
	const NOTHING = array(
		'n' => 0.0,
		's' => array(),
		'v' => array(),
		't' => false,
	);

	/**
	 * The result of a formula as it is stored.
	 *
	 * @param array    $tree     Tree.
	 * @param callable $lookup   Gets a key and a part, returns a value.
	 * @param string   $today    Y-m-d.
	 * @param int      $decimals Decimal places of a number.
	 * @return string A decimal with a point, a text of the formula, or "" when there is no result.
	 */
	public static function result( array $tree, callable $lookup, $today, $decimals ) {
		$value = self::value( $tree, $lookup, $today );
		if ( null === $value ) {
			return '';
		}
		return $value['t'] ? (string) reset( $value['s'] ) : self::decimal( $value['n'], $decimals );
	}

	/** A plain number as a value. Null when it is too large. */
	private static function number( $n ) {
		$n = (float) $n;
		if ( ! is_finite( $n ) || abs( $n ) > self::LARGEST ) {
			return null;
		}
		return array(
			'n' => $n,
			's' => null,
			'v' => array( $n ),
			't' => false,
		);
	}

	/**
	 * What an answer is in a formula.
	 *
	 * @param string[] $texts   Answers, without empty ones.
	 * @param float[]  $numbers The number of each.
	 */
	public static function answer( array $texts, array $numbers ) {
		$n = array_sum( $numbers );
		return array(
			'n' => (float) $n,
			's' => array_values( $texts ),
			'v' => array_values( $numbers ),
			't' => false,
		);
	}

	private static function value( array $tree, callable $lookup, $today ) {
		$kind = $tree[0];
		if ( 'num' === $kind ) {
			return self::number( $tree[1] );
		}
		if ( 'text' === $kind ) {
			$text = trim( $tree[1] );
			return array(
				'n' => preg_match( Logic::DECIMAL, $text ) ? (float) $text : 0.0,
				's' => array( $text ),
				'v' => array( preg_match( Logic::DECIMAL, $text ) ? (float) $text : 0.0 ),
				't' => true,
			);
		}
		if ( 'ref' === $kind ) {
			return $lookup( $tree[1], $tree[2] );
		}
		if ( 'call' === $kind ) {
			return self::call( $tree[1], $tree[2], $lookup, $today );
		}
		$a = self::value( $tree[1], $lookup, $today );
		if ( null === $a ) {
			return null;
		}
		if ( 'neg' === $kind ) {
			return self::number( 0.0 - $a['n'] );
		}
		if ( 'not' === $kind ) {
			return self::number( self::truth( $a ) ? 0 : 1 );
		}
		// The second half is not needed when the first decides.
		if ( ( 'and' === $kind && ! self::truth( $a ) ) || ( 'or' === $kind && self::truth( $a ) ) ) {
			return self::number( 'or' === $kind ? 1 : 0 );
		}
		$b = self::value( $tree[2], $lookup, $today );
		if ( null === $b ) {
			return null;
		}
		if ( 'and' === $kind || 'or' === $kind ) {
			return self::number( self::truth( $b ) ? 1 : 0 );
		}
		switch ( $kind ) {
			case '+':
				return self::number( $a['n'] + $b['n'] );
			case '-':
				return self::number( $a['n'] - $b['n'] );
			case '*':
				return self::number( $a['n'] * $b['n'] );
			case '/':
				return self::number( 0.0 === $b['n'] ? 0 : $a['n'] / $b['n'] );
			case '%':
				if ( 0.0 === $b['n'] ) {
					return self::number( 0 );
				}
				$times = self::clean( $a['n'] / $b['n'] );
				return self::number( $a['n'] - $b['n'] * ( $times < 0 ? ceil( $times ) : floor( $times ) ) );
			case '^':
				// A root of a negative number, and a power of zero below zero, have no number.
				if ( ( $a['n'] < 0 && floor( $b['n'] ) !== $b['n'] ) || ( 0.0 === $a['n'] && $b['n'] < 0 ) ) {
					return self::number( 0 );
				}
				return self::number( pow( $a['n'], $b['n'] ) );
		}
		return self::number( self::compare( $kind, $a, $b ) ? 1 : 0 );
	}

	/** Whether a value counts as yes. */
	private static function truth( array $a ) {
		if ( null === $a['s'] ) {
			return 0.0 !== self::clean( $a['n'] );
		}
		foreach ( $a['s'] as $text ) {
			if ( '' !== $text && '0' !== $text ) {
				return true;
			}
		}
		return false;
	}

	private static function lower( $text ) {
		return Letters::lower( trim( $text ) );
	}

	private static function compare( $sign, array $a, array $b ) {
		$texts = null !== $a['s'] && null !== $b['s'];
		if ( $texts ) {
			$one = $a['s'] ? array_map( array( self::class, 'lower' ), $a['s'] ) : array( '' );
			$two = $b['s'] ? array_map( array( self::class, 'lower' ), $b['s'] ) : array( '' );
			if ( '=' === $sign || '!=' === $sign ) {
				$found = (bool) array_intersect( array_map( array( self::class, 'same' ), $one ), array_map( array( self::class, 'same' ), $two ) );
				return ( '=' === $sign ) === $found;
			}
			// Dates and times come one after the other as they are written.
			if ( 1 === count( $one ) && 1 === count( $two ) && preg_match( '/^(\d{4}-\d\d-\d\d|\d\d:\d\d)$/D', $one[0] ) && preg_match( '/^(\d{4}-\d\d-\d\d|\d\d:\d\d)$/D', $two[0] ) ) {
				$order = strcmp( $one[0], $two[0] );
				return self::ordered( $sign, $order );
			}
		}
		$x = self::clean( $a['n'] );
		$y = self::clean( $b['n'] );
		if ( '=' === $sign || '!=' === $sign ) {
			return ( '=' === $sign ) === ( $x === $y );
		}
		return self::ordered( $sign, $x <=> $y );
	}

	/** One writing for every writing of a number. */
	private static function same( $text ) {
		return preg_match( Logic::DECIMAL, $text ) ? '#' . self::decimal( (float) $text, 10 ) : $text;
	}

	private static function ordered( $sign, $order ) {
		if ( '<' === $sign ) {
			return $order < 0;
		}
		if ( '<=' === $sign ) {
			return $order <= 0;
		}
		return '>' === $sign ? $order > 0 : $order >= 0;
	}

	private static function call( $name, array $args, callable $lookup, $today ) {
		if ( 'if' === $name ) {
			$when = self::value( $args[0], $lookup, $today );
			if ( null === $when ) {
				return null;
			}
			if ( self::truth( $when ) ) {
				return self::value( $args[1], $lookup, $today );
			}
			return isset( $args[2] ) ? self::value( $args[2], $lookup, $today ) : self::number( 0 );
		}
		if ( 'today' === $name ) {
			return self::answer( array( $today ), array( 0.0 ) );
		}
		$values = array();
		foreach ( $args as $arg ) {
			$value = self::value( $arg, $lookup, $today );
			if ( null === $value ) {
				return null;
			}
			$values[] = $value;
		}
		$first = $values[0];
		$text  = $first['s'] ? (string) $first['s'][0] : '';
		switch ( $name ) {
			case 'sum':
				return self::number( array_sum( array_column( $values, 'n' ) ) );
			case 'min':
			case 'max':
			case 'avg':
			case 'count':
				// Each choice and each row counts by itself; what is not answered does not count.
				$all = array_merge( ...array_column( $values, 'v' ) );
				if ( 'count' === $name ) {
					$counted = 0;
					foreach ( $values as $value ) {
						$counted += isset( $value['c'] ) ? $value['c'] : count( $value['v'] );
					}
					return self::number( $counted );
				}
				if ( ! $all ) {
					return self::number( 0 );
				}
				return self::number( 'min' === $name ? min( $all ) : ( 'max' === $name ? max( $all ) : array_sum( $all ) / count( $all ) ) );
			case 'round':
				$places = isset( $values[1] ) ? (int) max( 0, min( 10, $values[1]['n'] ) ) : 0;
				return self::number( (float) self::decimal( $first['n'], $places ) );
			case 'floor':
				return self::number( floor( self::clean( $first['n'] ) ) );
			case 'ceil':
				return self::number( ceil( self::clean( $first['n'] ) ) );
			case 'abs':
				return self::number( abs( $first['n'] ) );
			case 'len':
				$joined = null === $first['s'] ? self::decimal( $first['n'], 10, true ) : implode( ', ', $first['s'] );
				return self::number( preg_match_all( '/./su', $joined ) );
			case 'days_between':
				$from = self::day( $text );
				$to   = self::day( $values[1]['s'] ? (string) $values[1]['s'][0] : '' );
				return self::number( null === $from || null === $to ? 0 : $to[3] - $from[3] );
			case 'age':
				$from = self::day( $text );
				$to   = isset( $values[1] ) ? self::day( $values[1]['s'] ? (string) $values[1]['s'][0] : '' ) : self::day( $today );
				if ( null === $from || null === $to ) {
					return self::number( 0 );
				}
				$years = $to[0] - $from[0] - ( $to[1] * 100 + $to[2] < $from[1] * 100 + $from[2] ? 1 : 0 );
				return self::number( max( 0, $years ) );
		}
		$day = self::day( $text );
		if ( null === $day ) {
			return self::number( 0 );
		}
		if ( 'weekday' === $name ) {
			// 1970-01-01 was a Thursday; Monday is 1.
			return self::number( ( ( $day[3] + 3 ) % 7 + 7 ) % 7 + 1 );
		}
		return self::number( $day[ 'year' === $name ? 0 : ( 'month' === $name ? 1 : 2 ) ] );
	}

	/** Year, month, day and days since 1970, or null. */
	private static function day( $text ) {
		if ( ! preg_match( '/^(\d{4})-(\d\d)-(\d\d)(?:[ T].*)?$/D', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return array( (int) $m[1], (int) $m[2], (int) $m[3], (int) floor( gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ) / DAY_IN_SECONDS ) );
	}

	/** Fifteen digits: 0.1 + 0.2 is 0.3 again. */
	private static function clean( $n ) {
		return 0.0 + (float) sprintf( '%.14e', $n );
	}

	/**
	 * A number written plainly, the half rounded away from zero as people do.
	 *
	 * @param float $n        Number.
	 * @param int   $decimals Decimal places.
	 * @param bool  $short    Without the zeros at the end.
	 * @return string
	 */
	public static function decimal( $n, $decimals, $short = false ) {
		preg_match( '/^(-?)(\d)\.(\d{14})e([+-]\d+)$/iD', sprintf( '%.14e', $n ), $m );
		$digits = $m[2] . $m[3];
		$point  = 1 + (int) $m[4];
		if ( $point <= 0 ) {
			$digits = str_repeat( '0', 1 - $point ) . $digits;
			$point  = 1;
		}
		$digits = str_pad( $digits, $point + $decimals + 1, '0' );
		$up     = $digits[ $point + $decimals ] >= '5';
		$digits = substr( $digits, 0, $point + $decimals );
		for ( $i = strlen( $digits ) - 1; $up && $i >= 0; $i-- ) {
			$up           = '9' === $digits[ $i ];
			$digits[ $i ] = $up ? '0' : (string) ( (int) $digits[ $i ] + 1 );
		}
		if ( $up ) {
			$digits = '1' . $digits;
			++$point;
		}
		$text = ltrim( substr( $digits, 0, $point ), '0' );
		$text = '' === $text ? '0' : $text;
		$rest = substr( $digits, $point );
		$rest = $short ? rtrim( (string) $rest, '0' ) : (string) $rest;
		$text = '' === $rest ? $text : $text . '.' . $rest;
		return '-' === $m[1] && preg_match( '/[1-9]/', $text ) ? '-' . $text : $text;
	}
}
