<?php
/**
 * The group settings.limits of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Texts stand at the top as {reason}_message and {reason}_button, so that they are translated like
 * all others. Everything else is inside a group of its own.
 *
 * @internal
 */
class Group {

	const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	/** Why somebody may not send the form. Each has a message. */
	const REASONS = array( 'early', 'late', 'full', 'hours', 'period', 'login', 'role', 'person', 'country', 'password', 'age', 'email', 'places', 'waiting' );

	/** Those that take the place of the form: a button and another form make sense there. */
	const SCREENS = array( 'early', 'late', 'full', 'hours', 'period', 'login', 'role', 'person', 'country' );

	const TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

	/**
	 * Cleans the group.
	 *
	 * @param array $raw Group from anywhere.
	 */
	public static function clean( array $raw ): array {
		$part  = static function ( $name ) use ( $raw ) {
			return (array) Cleaner::at( $raw, $name, array() );
		};
		$yes   = static function ( array $group, $name ) {
			return rest_sanitize_boolean( Cleaner::at( $group, $name, false ) );
		};
		$hours = $part( 'hours' );
		$days  = (array) Cleaner::at( $hours, 'days', array() );
		$week  = array();
		foreach ( self::DAYS as $day ) {
			$week[ $day ] = self::ranges( Cleaner::at( $days, $day, array() ) );
		}
		$counts    = $part( 'counts' );
		$person    = $part( 'person' );
		$age       = $part( 'age' );
		$access    = $part( 'access' );
		$emails    = $part( 'emails' );
		$countries = $part( 'countries' );
		$countdown = $part( 'countdown' );
		$password  = $part( 'password' );
		$hash      = Cleaner::at( $password, 'hash' );

		$out = array(
			'hours'     => array(
				'enabled' => $yes( $hours, 'enabled' ),
				'days'    => $week,
				'closed'  => self::dates( Cleaner::at( $hours, 'closed', array() ) ),
			),
			'counts'    => array(
				'day'   => self::number( $counts, 'day' ),
				'week'  => self::number( $counts, 'week' ),
				'month' => self::number( $counts, 'month' ),
			),
			'person'    => array(
				'by'    => Cleaner::choice( Cleaner::at( $person, 'by' ), array( 'none', 'account', 'field', 'browser' ) ),
				'field' => Cleaner::line( Cleaner::at( $person, 'field' ) ),
				'times' => max( 1, self::number( $person, 'times' ) ),
				'every' => Cleaner::choice( Cleaner::at( $person, 'every' ), array( 'ever', 'day', 'week', 'month', 'year' ) ),
			),
			'age'       => array(
				'field' => Cleaner::line( Cleaner::at( $age, 'field' ) ),
				'min'   => min( 150, self::number( $age, 'min' ) ),
				'max'   => min( 150, self::number( $age, 'max' ) ),
			),
			'access'    => array(
				'who'   => Cleaner::choice( Cleaner::at( $access, 'who' ), array( 'all', 'in', 'out', 'roles' ) ),
				'roles' => array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_key', Cleaner::lines( Cleaner::at( $access, 'roles', array() ) ) ) ) ) ), 0, 50 ),
			),
			'password'  => array(
				// On without a hash, as in a copy of a form: nobody gets in, and it cannot be published.
				'enabled' => $yes( $password, 'enabled' ),
				'hash'    => is_string( $hash ) && Password::is_hash( $hash ) ? $hash : '',
			),
			'emails'    => array(
				'mode'  => Cleaner::choice( Cleaner::at( $emails, 'mode' ), array( 'none', 'only', 'not' ) ),
				'field' => Cleaner::line( Cleaner::at( $emails, 'field' ) ),
				'list'  => Addresses::clean( Cleaner::at( $emails, 'list', array() ) ),
			),
			'countries' => array(
				'mode' => Cleaner::choice( Cleaner::at( $countries, 'mode' ), array( 'none', 'only', 'not' ) ),
				'list' => array_values( array_unique( preg_grep( '/^[A-Z]{2}$/D', array_map( 'strtoupper', Cleaner::lines( Cleaner::at( $countries, 'list', array() ) ) ) ) ) ),
			),
			'places'    => self::places( Cleaner::at( $raw, 'places', array() ) ),
			'countdown' => array(
				'opens'  => $yes( $countdown, 'opens' ),
				'closes' => $yes( $countdown, 'closes' ),
			),
			'links'     => self::links( $part( 'links' ) ),
		);
		foreach ( self::REASONS as $reason ) {
			$out[ $reason . '_message' ] = Cleaner::rich( Cleaner::at( $raw, $reason . '_message' ) );
		}
		foreach ( self::SCREENS as $reason ) {
			$out[ $reason . '_button' ] = Cleaner::line( Cleaner::at( $raw, $reason . '_button' ) );
		}

		return $out;
	}

	/**
	 * The texts that are translated.
	 *
	 * @param array $group Clean group.
	 */
	public static function texts( array $group ): array {
		$out = array();
		foreach ( self::REASONS as $reason ) {
			$out[ $reason . '_message' ] = Cleaner::at( $group, $reason . '_message' );
		}
		foreach ( self::SCREENS as $reason ) {
			$out[ $reason . '_button' ] = Cleaner::at( $group, $reason . '_button' );
		}

		return array_filter( $out, 'strlen' );
	}

	/**
	 * The group of a document, also of one saved before there was any.
	 *
	 * @param array $doc Document.
	 */
	public static function of( array $doc ): array {
		return isset( $doc['settings']['limits']['hours'] ) ? $doc['settings']['limits'] : self::clean( array() );
	}

	private static function number( array $group, $name ): int {
		return min( 1000000, (int) Cleaner::whole( Cleaner::at( $group, $name, 0 ) ) );
	}

	/** Ranges of a day. One that ends at or before its start goes on after midnight. */
	private static function ranges( $list ): array {
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $range ) {
			$from = is_array( $range ) ? Cleaner::line( Cleaner::at( $range, 'from' ) ) : '';
			$to   = is_array( $range ) ? Cleaner::line( Cleaner::at( $range, 'to' ) ) : '';
			$to   = '24:00' === $to ? '00:00' : $to;
			if ( preg_match( self::TIME, $from ) && preg_match( self::TIME, $to ) ) {
				$out[ $from . $to ] = compact( 'from', 'to' );
			}
		}
		ksort( $out );

		return array_slice( array_values( $out ), 0, 10 );
	}

	/** Dates as 2027-12-25, or 12-25 for every year. */
	private static function dates( $list ): array {
		$out = array();
		foreach ( Cleaner::lines( $list ) as $date ) {
			if ( preg_match( '/^(?:(\d{4})-)?(\d\d)-(\d\d)$/D', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], '' === $m[1] ? 2000 : max( 1, (int) $m[1] ) ) ) {
				$out[] = $date;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );

		return array_slice( $out, 0, 400 );
	}

	/** Places of the choices of some fields. */
	private static function places( $list ): array {
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $item ) {
			$field = is_array( $item ) ? Cleaner::line( Cleaner::at( $item, 'field' ) ) : '';
			if ( '' === $field || isset( $out[ $field ] ) ) {
				continue;
			}
			$options = array();
			foreach ( (array) Cleaner::at( $item, 'options', array() ) as $option ) {
				$value = is_array( $option ) ? Cleaner::line( Cleaner::at( $option, 'value' ) ) : '';
				$count = is_array( $option ) ? Cleaner::whole( Cleaner::at( $option, 'places' ) ) : null;
				// 0 is a choice without places. An empty box is no limit.
				if ( '' !== $value && null !== $count && '' !== Cleaner::line( Cleaner::at( $option, 'places' ) ) ) {
					$options[ $value ] = array(
						'value'  => $value,
						'places' => min( 1000000, $count ),
					);
				}
			}
			$out[ $field ] = array(
				'field'   => $field,
				'waiting' => Cleaner::choice( Cleaner::at( $item, 'waiting' ), array( 'off', 'hand', 'auto' ) ),
				'show'    => rest_sanitize_boolean( Cleaner::at( $item, 'show', true ) ),
				'options' => array_values( $options ),
			);
		}

		return array_slice( array_values( $out ), 0, 50 );
	}

	/** Where the button of each reason leads. */
	private static function links( array $links ): array {
		$out = array();
		foreach ( self::SCREENS as $reason ) {
			$link           = (array) Cleaner::at( $links, $reason, array() );
			$out[ $reason ] = array(
				'to'   => Cleaner::choice( Cleaner::at( $link, 'to' ), array( 'none', 'url', 'form' ) ),
				// Only addresses a visitor can safely be sent to: no javascript:, no data:.
				'url'  => esc_url_raw( Cleaner::line( Cleaner::at( $link, 'url' ) ), array( 'http', 'https', 'mailto', 'tel' ) ),
				'form' => absint( Cleaner::at( $link, 'form', 0 ) ),
			);
		}

		return $out;
	}
}
