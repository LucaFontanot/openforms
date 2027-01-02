<?php
/**
 * Google Analytics 4.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Analytics;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Google Analytics 4.
 *
 * @internal
 */
class Ga4 extends Service {

	const ID = 'ga4';

	public function about(): array {
		return array(
			'name'     => 'Google Analytics 4',
			'category' => 'analytics',
			'text'     => __( 'Counts each entry as a conversion, from the server. Works where the browser blocks scripts.', 'liberonda-forms' ),
			'link'     => 'https://analytics.google.com/analytics/web/',
			'steps'    => array(
				__( 'In Google Analytics open Admin, Data streams, and choose your website. Copy the measurement ID.', 'liberonda-forms' ),
				__( 'Below, open Measurement Protocol API secrets, create one and copy its value here.', 'liberonda-forms' ),
				__( 'A visit is recognised by the cookie of Google Analytics on your site. Without that cookie an entry counts as a new visit.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'measurement_id', __( 'Measurement ID', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'G-XXXXXXXXXX' ) ),
			self::secret( __( 'API secret', 'liberonda-forms' ), 'api_secret' ),
			self::setting( 'eu', __( 'Send to servers in the European Union', 'liberonda-forms' ), array( 'type' => 'toggle', 'default' => true ) ),
		);
	}

	private static function event( $name, array $params, $client ) {
		return array(
			'client_id' => (string) $client,
			'events'    => array(
				array(
					'name'   => $name,
					'params' => $params + array( 'engagement_time_msec' => 1 ),
				),
			),
		);
	}

	private function collect( $path, array $body ) {
		return $this->call(
			'POST',
			( $this->key( 'eu' ) ? 'https://region1.google-analytics.com' : 'https://www.google-analytics.com' ) . $path,
			array(
				'query' => array(
					'measurement_id' => trim( $this->key( 'measurement_id' ) ),
					'api_secret'     => trim( $this->key( 'api_secret' ) ),
				),
				'json'  => $body,
			)
		);
	}

	public function test() {
		// Google accepts everything here and only checks the shape: the keys themselves cannot be tried.
		$answer = $this->collect( '/debug/mp/collect', self::event( 'generate_lead', array( 'debug_mode' => 1 ), '1.1' ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$said = self::account( $answer['data'], 'validationMessages.0.description' );
		return '' !== $said ? self::no( $said ) : __( 'The request is well formed. Google does not say whether the secret is right: look at the realtime report after a test.', 'liberonda-forms' );
	}

	public function actions(): array {
		return array(
			'event' => array(
				'label'  => __( 'Send an event', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'event', __( 'Name of the event', 'liberonda-forms' ), 'text', array( 'required' => true, 'default' => 'generate_lead', 'help' => __( 'Letters, numbers and underscores.', 'liberonda-forms' ) ) ),
					self::value( 'value', __( 'Value', 'liberonda-forms' ), 'text', array( 'help' => __( 'A number, for example the total of an order.', 'liberonda-forms' ) ) ),
					self::value( 'currency', __( 'Currency', 'liberonda-forms' ), 'text', array( 'default' => 'EUR' ) ),
					self::flag( 'ads', __( 'The person allows use for advertising', 'liberonda-forms' ) ),
				),
				'more'   => array( 'free' => true, 'help' => __( 'Parameters of the event. Google forbids names, e-mail addresses and anything else that tells who the person is.', 'liberonda-forms' ) ),
			),
		);
	}

	public function send( Delivery $d ) {
		$name = preg_replace( '/[^A-Za-z0-9_]+/', '_', $d->get( 'event' ) );
		if ( ! preg_match( '/^[A-Za-z]\w{0,39}$/D', $name ) ) {
			return self::no( __( 'The name of an event begins with a letter and has at most 40 letters.', 'liberonda-forms' ) );
		}
		$params = array(
			'form_id'       => isset( $d->doc['id'] ) ? (string) $d->doc['id'] : '',
			'form_name'     => Entries::cut( isset( $d->doc['title'] ) ? $d->doc['title'] : '', 100 ),
			'page_location' => $d->fill( '{page:url}', 'line' ),
		);
		if ( is_numeric( $d->get( 'value' ) ) ) {
			$params['value']    = (float) $d->get( 'value' );
			$params['currency'] = strtoupper( $d->get( 'currency' ) );
		}
		foreach ( $d->custom() as $key => $value ) {
			$params[ Entries::cut( preg_replace( '/\W+/', '_', $key ), 40 ) ] = Entries::cut( $value, 100 );
		}
		if ( '' !== $d->noted( 'ga_session' ) ) {
			$params['session_id'] = $d->noted( 'ga_session' );
		}
		$client = $d->noted( 'ga' );
		// Without the cookie of a visit: a number of its own, that leads back to nobody.
		$client          = '' !== $client ? $client : hexdec( substr( $d->once(), 0, 7 ) ) . '.' . hexdec( substr( $d->once(), 7, 7 ) );
		$body            = self::event( $name, $params, $client );
		$ads             = $d->on( 'ads' ) ? 'GRANTED' : 'DENIED';
		$body['consent'] = array(
			'ad_user_data'       => $ads,
			'ad_personalization' => $ads,
		);
		return self::done( $this->collect( $d->test ? '/debug/mp/collect' : '/mp/collect', $body ) );
	}
}
