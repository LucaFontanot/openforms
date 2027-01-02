<?php
/**
 * Google Calendar.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Google Calendar.
 *
 * @internal
 */
class Google_Calendar extends Google {

	const ID = 'google-calendar';

	public function about(): array {
		return array(
			'name'     => 'Google Calendar',
			'category' => 'work',
			'text'     => __( 'Adds an appointment to a calendar.', 'liberonda-forms' ),
			'link'     => 'https://console.cloud.google.com/iam-admin/serviceaccounts',
			'steps'    => self::steps( 'Google Calendar API', __( 'In Google Calendar open the settings of the calendar, Shared with, and add the address of the service account with the right to make changes to events.', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://www.googleapis.com/calendar/v3';
	}

	protected function scope(): string {
		return 'https://www.googleapis.com/auth/calendar.events';
	}

	/** The date as it is stored, not as the site writes it: 03/04 has two readings. */
	private static function day( Delivery $d, $name ) {
		$template = isset( $d->feed['values'][ $name ] ) ? trim( $d->feed['values'][ $name ] ) : '';
		if ( preg_match( '/^\{field:([a-z0-9_]+)\}$/D', $template, $m ) && isset( $d->entry['data'][ $m[1] ] ) && is_string( $d->entry['data'][ $m[1] ] ) ) {
			return $d->entry['data'][ $m[1] ];
		}
		return $d->get( $name );
	}

	public function actions(): array {
		return array(
			'event' => array(
				'label'  => __( 'Add an appointment', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'calendar', __( 'Calendar ID', 'liberonda-forms' ), 'text', array( 'required' => true, 'help' => __( 'In the settings of the calendar, under Integrate calendar. For your main calendar it is your e-mail address.', 'liberonda-forms' ) ) ),
					self::subject(),
					self::value( 'date', __( 'Date', 'liberonda-forms' ), 'text', array( 'required' => true, 'guess' => 'date' ) ),
					self::value( 'time', __( 'Time', 'liberonda-forms' ), 'text', array( 'guess' => 'time', 'help' => __( 'Empty: the whole day.', 'liberonda-forms' ) ) ),
					self::value( 'minutes', __( 'Length in minutes', 'liberonda-forms' ), 'text', array( 'default' => '60' ) ),
					self::message( __( 'Description', 'liberonda-forms' ), array( 'required' => false, 'default' => '{all_fields}' ) ),
					self::value( 'location', __( 'Place', 'liberonda-forms' ) ),
				),
			),
		);
	}

	public function send( Delivery $d ) {
		$zone  = wp_timezone();
		$time  = $d->get( 'time' );
		$start = date_create( trim( self::day( $d, 'date' ) . ' ' . $time ), $zone );
		if ( ! $start ) {
			return self::no( __( 'The answer is not a date that can be read.', 'liberonda-forms' ) );
		}
		$event = array_filter(
			array(
				'summary'     => $d->get( 'subject' ),
				'description' => esc_html( $d->get( 'message' ) ),
				'location'    => $d->get( 'location' ),
			)
		);
		$end   = clone $start;
		if ( '' === $time ) {
			// The last day is not counted.
			$event['start'] = array( 'date' => $start->format( 'Y-m-d' ) );
			$event['end']   = array( 'date' => $end->modify( '+1 day' )->format( 'Y-m-d' ) );
		} else {
			$end->modify( '+' . max( 5, (int) $d->get( 'minutes' ) ) . ' minutes' );
			$event['start'] = array( 'dateTime' => $start->format( 'c' ) );
			$event['end']   = array( 'dateTime' => $end->format( 'c' ) );
		}
		return self::done( $this->shared( $this->call( 'POST', '/calendars/' . rawurlencode( $d->get( 'calendar' ) ) . '/events', array( 'json' => $event ) ) ) );
	}
}
