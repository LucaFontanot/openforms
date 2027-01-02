<?php
/**
 * Opening hours and periods, in the time zone of the site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Every moment is made from a local date and time, never by adding hours: the days when the clocks
 * change are longer or shorter, and 9 o'clock stays 9 o'clock.
 *
 * @internal
 */
class Clock {

	/** Days looked at to find the next opening: a year of closed days, and some more. */
	const FAR = 400;

	/** The present moment. */
	public static function now(): int {
		/**
		 * The moment the opening hours, the periods and the ages of a form are counted at.
		 *
		 * @param int $now Unix time.
		 */
		return (int) Submission::filtered( 'liberonda_forms_now', time() );
	}

	private static function at( $date, $time = '00:00' ): \DateTimeImmutable {
		return new \DateTimeImmutable( $date . ' ' . $time, wp_timezone() );
	}

	/**
	 * The day of the site at a moment, as 2027-01-31.
	 *
	 * @param int $now Unix time.
	 */
	public static function day( $now ): string {
		return wp_date( 'Y-m-d', $now );
	}

	/**
	 * When the form is open around a moment, one stretch after the other, joined where they touch.
	 *
	 * @param array $hours Group "hours".
	 * @param int   $now   Unix time.
	 * @param int   $days  Days to look ahead.
	 * @return \Generator Pairs of Unix times: from, to (not included).
	 */
	private static function stretches( array $hours, $now, $days ): \Generator {
		$first = self::at( self::day( $now ) );
		$open  = null;
		for ( $n = -1; $n <= $days; $n++ ) {
			$day  = $first->modify( ( $n < 0 ? '' : '+' ) . $n . ' days' );
			$date = $day->format( 'Y-m-d' );
			if ( in_array( $date, $hours['closed'], true ) || in_array( substr( $date, 5 ), $hours['closed'], true ) ) {
				continue;
			}
			foreach ( $hours['days'][ Group::DAYS[ (int) $day->format( 'N' ) - 1 ] ] as $range ) {
				$from = self::at( $date, $range['from'] )->getTimestamp();
				// Past midnight: it ends on the day after, and belongs to the day it starts.
				$to = self::at( $range['to'] <= $range['from'] ? $day->modify( '+1 day' )->format( 'Y-m-d' ) : $date, $range['to'] )->getTimestamp();
				if ( $to <= $from ) {
					continue;
				}
				if ( $open && $from <= $open[1] ) {
					$open[1] = max( $open[1], $to );
					continue;
				}
				if ( $open ) {
					yield $open;
				}
				$open = array( $from, $to );
			}
		}
		if ( $open ) {
			yield $open;
		}
	}

	/**
	 * Whether the hours are open, and when that changes.
	 *
	 * @param array $hours Group "hours".
	 * @param int   $now   Unix time.
	 * @return array open (bool), until: Unix time of the next closing or opening, 0 when there is none soon.
	 */
	public static function hours( array $hours, $now ): array {
		if ( empty( $hours['enabled'] ) ) {
			return array(
				'open'  => true,
				'until' => 0,
			);
		}
		// Open for weeks without a break is open without an end.
		$far = self::at( self::day( $now ) )->modify( '+14 days' )->getTimestamp();
		foreach ( self::stretches( $hours, $now, 15 ) as $one ) {
			if ( $one[0] <= $now && $now < $one[1] ) {
				return array(
					'open'  => true,
					'until' => $one[1] < $far ? $one[1] : 0,
				);
			}
		}

		return array(
			'open'  => false,
			'until' => self::opening( $hours, $now ),
		);
	}

	/**
	 * The first moment from now on at which the hours are open, 0 when there is none within a year.
	 *
	 * @param array $hours Group "hours".
	 * @param int   $now   Unix time.
	 */
	public static function opening( array $hours, $now ): int {
		if ( empty( $hours['enabled'] ) ) {
			return $now;
		}
		foreach ( self::stretches( $hours, $now, self::FAR ) as $one ) {
			if ( $one[1] > $now ) {
				return max( $now, $one[0] );
			}
		}

		return 0;
	}

	/**
	 * A moment written by the owner as 2027-01-31 or 2027-01-31 18:00.
	 *
	 * @param string $text Text.
	 * @param bool   $end  For a day without a time: its end, not its start.
	 * @return int Unix time, 0 when there is none.
	 */
	public static function moment( $text, $end = false ): int {
		if ( ! preg_match( '/^(\d{4}-\d\d-\d\d)(?: (\d\d:\d\d))?$/D', (string) $text, $m ) ) {
			return 0;
		}
		if ( empty( $m[2] ) ) {
			$day = self::at( $m[1] );
			return ( $end ? $day->modify( '+1 day' ) : $day )->getTimestamp();
		}

		return self::at( $m[1], $m[2] )->getTimestamp();
	}

	/**
	 * When the present day, week, month or year started.
	 *
	 * @param string $period day, week, month, year, or ever.
	 * @param int    $now    Unix time.
	 * @return int Unix time, 0 for "ever".
	 */
	public static function start( $period, $now ): int {
		$day = self::at( self::day( $now ) );
		switch ( $period ) {
			case 'day':
				return $day->getTimestamp();
			case 'week':
				$back = ( (int) $day->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7;
				return $day->modify( '-' . $back . ' days' )->getTimestamp();
			case 'month':
				return self::at( $day->format( 'Y-m-01' ) )->getTimestamp();
			case 'year':
				return self::at( $day->format( 'Y-01-01' ) )->getTimestamp();
		}

		return 0;
	}

	/**
	 * When a period ends.
	 *
	 * @param string $period day, week, month or year.
	 * @param int    $now    Unix time.
	 */
	public static function end( $period, $now ): int {
		return self::at( self::day( self::start( $period, $now ) ) )->modify( '+1 ' . $period )->getTimestamp();
	}

	/**
	 * Years of age on a day.
	 *
	 * @param string $born Date of birth, as 1990-05-31; a time after it is ignored.
	 * @param int    $now  Unix time.
	 * @return int|null Null when it is not a date, or is still to come.
	 */
	public static function age( $born, $now ) {
		if ( ! preg_match( '/^(\d{4})-(\d\d)-(\d\d)(?!\d)/', (string) $born, $b ) || ! checkdate( (int) $b[2], (int) $b[3], (int) $b[1] ) ) {
			return null;
		}
		list( $year, $month, $day ) = array_map( 'intval', explode( '-', self::day( $now ) ) );
		// Born on 29 February: one year more on 1 March of the other years.
		$age = $year - (int) $b[1] - ( $month * 100 + $day < (int) $b[2] * 100 + (int) $b[3] ? 1 : 0 );

		return $age < 0 ? null : $age;
	}

	/**
	 * A moment in the words of the site and the language of the page.
	 *
	 * @param int $time Unix time.
	 */
	public static function say( $time ): string {
		$date = wp_date( (string) get_option( 'date_format', 'j F Y' ), $time );
		$hour = wp_date( (string) get_option( 'time_format', 'H:i' ), $time );
		/* translators: 1: date, 2: time. */
		return sprintf( __( '%1$s at %2$s', 'liberonda-forms' ), $date, $hour );
	}
}
