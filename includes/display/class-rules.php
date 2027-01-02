<?php
/**
 * What the script needs to decide whether a form opens for this visitor, now.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

defined( 'ABSPATH' ) || exit;

/**
 * Only what the owner chose is written, so that most pages carry a line or two.
 */
class Rules {

	/**
	 * The rules of a form.
	 *
	 * @param array $part Clean group "display".
	 * @return array comes, click, auto, who, stop, phone.
	 */
	public static function of( array $part ): array {
		$opens = $part['opens'];
		$auto  = array();
		foreach ( array(
			'after'  => 'seconds',
			'scroll' => 'percent',
			'idle'   => 'idle_for',
			'seen'   => 'seen_what',
		) as $key => $value ) {
			if ( $opens[ $key ] && '' !== $opens[ $value ] ) {
				$auto[ $key ] = $opens[ $value ];
			}
		}
		if ( $opens['leave'] ) {
			$auto['leave'] = 1;
		}
		$who = array();
		if ( count( $part['who']['devices'] ) < 3 ) {
			$who['devices'] = $part['who']['devices'];
		}
		if ( 'all' !== $part['who']['people'] ) {
			$who['people'] = $part['who']['people'];
		}
		$from = array_values( array_filter( $part['who']['from'], static function ( $row ) {
			return '' !== $row['value'];
		} ) );
		if ( $from ) {
			$who['from'] = $from;
		}
		$stops = $part['stops'];
		$stop  = array(
			'closed' => $stops['closed'],
			'again'  => 'days' === $stops['again'] ? $stops['days'] : $stops['again'],
		);
		if ( $stops['sent'] ) {
			$stop['sent'] = 1;
		}
		foreach ( array( 'from', 'until' ) as $key ) {
			if ( '' !== $stops[ $key ] ) {
				$stop[ $key ] = self::moment( $stops[ $key ], 'until' === $key );
			}
		}
		return array_filter(
			array(
				'comes' => 1,
				'click' => $opens['click'] ? $opens['click_what'] : '',
				'auto'  => $auto,
				'who'   => $who,
				'stop'  => $stop,
				'phone' => 'gentle' === $opens['phone'] ? '' : $opens['phone'],
			)
		);
	}

	/** A moment of the site as seconds, so that a cached page and a visitor far away agree. */
	private static function moment( $text, $end ) {
		if ( 10 === strlen( $text ) ) {
			$text .= $end ? ' 23:59:59' : ' 00:00';
		}
		$date = date_create( $text, wp_timezone() );
		return $date ? $date->getTimestamp() : 0;
	}
}
