<?php
/**
 * Averages and distributions.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Parts of the cards of numbers, points and dates. Facts are ready to be read: array( name, text ).
 *
 * @internal
 */
class Numbers {

	/** Different numbers that still have a bar each. */
	const EACH = 12;

	/** A number as the site writes it, with two decimals at most. */
	public static function show( $number ): string {
		$number   = round( (float) $number, 2 );
		$decimals = 0;
		while ( $decimals < 2 && abs( $number - round( $number, $decimals ) ) > 1e-9 ) {
			++$decimals;
		}
		return number_format_i18n( $number, $decimals );
	}

	private static function median( array $numbers ) {
		sort( $numbers );
		$half = intdiv( count( $numbers ), 2 );
		return count( $numbers ) % 2 ? $numbers[ $half ] : ( $numbers[ $half - 1 ] + $numbers[ $half ] ) / 2;
	}

	private static function bar( $label, $n, $value = '' ): array {
		return array(
			'value' => $value,
			'label' => $label,
			'n'     => $n,
		);
	}

	/**
	 * Any numbers: what is usual, and how they are spread.
	 *
	 * @param float[] $numbers Numbers.
	 */
	public static function spread( array $numbers ): array {
		if ( ! $numbers ) {
			return array();
		}
		$least = min( $numbers );
		$most  = max( $numbers );
		$bars  = array();
		$each  = array_count_values( array_map( 'strval', $numbers ) );
		if ( count( $each ) <= self::EACH ) {
			ksort( $each, SORT_NUMERIC );
			foreach ( $each as $number => $n ) {
				$bars[] = self::bar( self::show( $number ), $n );
			}
		} else {
			// Steps of 1, 2 or 5 times a power of ten, about ten of them.
			$rough = ( $most - $least ) / 10;
			$power = pow( 10, floor( log10( $rough ) ) );
			$step  = $power;
			foreach ( array( 1, 2, 5, 10 ) as $times ) {
				if ( $times * $power >= $rough * 0.999 ) {
					$step = $times * $power;
					break;
				}
			}
			$first = floor( $least / $step );
			$count = (int) ( floor( $most / $step ) - $first ) + 1;
			$in    = array_fill( 0, $count, 0 );
			foreach ( $numbers as $number ) {
				++$in[ max( 0, min( $count - 1, (int) ( floor( $number / $step ) - $first ) ) ) ];
			}
			foreach ( $in as $i => $n ) {
				$from = ( $first + $i ) * $step;
				/* translators: 1: a number, 2: a larger one that is not included. */
				$bars[] = self::bar( sprintf( __( '%1$s to under %2$s', 'liberonda-forms' ), self::show( $from ), self::show( $from + $step ) ), $n );
			}
		}
		return array(
			'facts'  => array(
				array( __( 'Average', 'liberonda-forms' ), self::show( array_sum( $numbers ) / count( $numbers ) ) ),
				array( __( 'Middle value', 'liberonda-forms' ), self::show( self::median( $numbers ) ) ),
				array( __( 'Lowest', 'liberonda-forms' ), self::show( $least ) ),
				array( __( 'Highest', 'liberonda-forms' ), self::show( $most ) ),
				array( __( 'Sum', 'liberonda-forms' ), self::show( array_sum( $numbers ) ) ),
			),
			'series' => $bars,
		);
	}

	/**
	 * Ratings and scales: every point has a bar, also those nobody chose.
	 *
	 * @param float[] $numbers Points given.
	 * @param array   $field   Field.
	 */
	public static function points( array $numbers, array $field ): array {
		if ( ! $numbers ) {
			return array();
		}
		$type   = Fields::get( $field['type'] );
		$rating = 'rating' === $field['type'];
		$least  = $rating ? 1 : min( 1, (int) ( $type ? $type->number_setting( $field, 'min', 0 ) : 0 ) );
		$most   = $rating ? ( isset( $field['symbol'] ) && 'faces' === $field['symbol'] ? 5 : (int) ( $type ? $type->number_setting( $field, 'points', 5 ) : 5 ) ) : (int) ( $type ? $type->number_setting( $field, 'max', 10 ) : 10 );
		$names  = $rating && ! empty( $field['point_names'] ) ? preg_split( '/\R/', trim( $field['point_names'] ) ) : array();
		// What was given before the scale was changed counts too.
		$most   = max( $most, (int) ceil( min( 20, max( $numbers ) ) ) );
		$least  = $rating ? 1 : min( $least, (int) floor( max( 0, min( $numbers ) ) ) );
		$counts = array_count_values( array_map( 'strval', $numbers ) );
		$stops  = array_unique( array_merge( array_map( 'strval', range( $least, $most ) ), array_map( 'strval', array_keys( $counts ) ) ) );
		sort( $stops, SORT_NUMERIC );
		$bars = array();
		foreach ( $stops as $stop ) {
			$name   = ! empty( $names[ (int) $stop - 1 ] ) && (float) (int) $stop === (float) $stop ? ': ' . Merge_Tags::plain( $names[ (int) $stop - 1 ] ) : '';
			$bars[] = self::bar( self::show( $stop ) . $name, isset( $counts[ $stop ] ) ? $counts[ $stop ] : 0, $stop );
		}
		$average = array_sum( $numbers ) / count( $numbers );
		$out     = array(
			'facts'  => array(
				/* translators: 1: average, 2: the highest that can be given. */
				array( __( 'Average', 'liberonda-forms' ), sprintf( __( '%1$s of %2$s', 'liberonda-forms' ), self::show( $average ), self::show( $most ) ) ),
				array( __( 'Middle value', 'liberonda-forms' ), self::show( self::median( $numbers ) ) ),
			),
			'series' => $bars,
		);
		if ( 'scale' === $field['type'] && 0 === $least && 10 === $most ) {
			$out['nps'] = self::nps( $numbers );
		}
		return $out;
	}

	/** How likely people are to recommend something: those who gave 9 or 10 less those who gave 0 to 6. */
	private static function nps( array $numbers ): array {
		$groups = array( 0, 0, 0 );
		foreach ( $numbers as $number ) {
			++$groups[ $number >= 9 ? 0 : ( $number >= 7 ? 1 : 2 ) ];
		}
		return array(
			'score'  => (int) round( 100 * ( $groups[0] - $groups[2] ) / count( $numbers ) ),
			'groups' => array(
				array(
					'tone'  => 'good',
					'label' => __( 'Would recommend (9 and 10)', 'liberonda-forms' ),
					'n'     => $groups[0],
				),
				array(
					'tone'  => 'even',
					'label' => __( 'Undecided (7 and 8)', 'liberonda-forms' ),
					'n'     => $groups[1],
				),
				array(
					'tone'  => 'bad',
					'label' => __( 'Would not (0 to 6)', 'liberonda-forms' ),
					'n'     => $groups[2],
				),
			),
		);
	}

	/**
	 * Dates over time, by day, month, year or ten years, whichever fits.
	 *
	 * @param array $days    Y-m-d => how many.
	 * @param int[] $lengths Days of each period, for a range of dates.
	 */
	public static function dates( array $days, array $lengths ): array {
		if ( ! $days ) {
			return array();
		}
		ksort( $days );
		$first = (string) key( $days );
		$last  = (string) array_keys( $days )[ count( $days ) - 1 ];
		$span  = Figures::length( $first, $last );
		$in    = array();
		if ( $span <= 62 ) {
			for ( $day = $first; $day <= $last; $day = Figures::shift( $day, 1 ) ) {
				$in[ self::date( $day, 'j M Y' ) ] = isset( $days[ $day ] ) ? $days[ $day ] : 0;
			}
		} elseif ( $span <= 3 * 366 ) {
			// Every month has a first day: from one to the next.
			for ( $day = substr( $first, 0, 7 ) . '-01'; $day <= $last; $day = substr( Figures::shift( $day, 31 ), 0, 7 ) . '-01' ) {
				$in[ self::date( $day, 'M Y' ) ] = self::starting( $days, substr( $day, 0, 7 ) );
			}
		} else {
			$ten = $span > 60 * 366;
			for ( $year = (int) substr( $first, 0, $ten ? 3 : 4 ); $year <= (int) substr( $last, 0, $ten ? 3 : 4 ); $year++ ) {
				$prefix = sprintf( $ten ? '%03d' : '%04d', $year );

				$in[ $ten ? $prefix . '0–' . $prefix . '9' : $prefix ] = self::starting( $days, $prefix );
			}
		}
		$series = array();
		foreach ( $in as $label => $n ) {
			$series[] = self::bar( (string) $label, $n );
		}
		$facts = array(
			array( __( 'First', 'liberonda-forms' ), self::date( $first, (string) get_option( 'date_format', 'Y-m-d' ) ) ),
			array( __( 'Last', 'liberonda-forms' ), self::date( $last, (string) get_option( 'date_format', 'Y-m-d' ) ) ),
		);
		if ( $lengths ) {
			$facts[] = array( __( 'Average length in days', 'liberonda-forms' ), self::show( array_sum( $lengths ) / count( $lengths ) ) );
		}
		return array(
			'facts'  => $facts,
			'series' => $series,
		);
	}

	private static function starting( array $days, $prefix ): int {
		$sum = 0;
		foreach ( $days as $day => $n ) {
			$sum += 0 === strpos( $day, $prefix ) ? $n : 0;
		}
		return $sum;
	}

	private static function date( $day, $format ): string {
		return (string) wp_date( $format, strtotime( $day . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}
}
