<?php
/**
 * Meta Conversions API.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Analytics;

use Liberonda\Forms\Letters;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Meta Conversions API.
 *
 * @internal
 */
class Meta_Capi extends Service {

	const ID = 'meta-capi';

	public function about(): array {
		return array(
			'name'     => 'Meta Conversions API',
			'category' => 'analytics',
			'text'     => __( 'Reports each entry to Meta for your campaigns on Facebook and Instagram, from the server.', 'liberonda-forms' ),
			'link'     => 'https://business.facebook.com/events_manager2',
			'steps'    => array(
				__( 'In the Events Manager of Meta open your dataset (pixel), Settings, and copy its ID.', 'liberonda-forms' ),
				__( 'In the same page, under Conversions API, choose Generate access token and copy it here.', 'liberonda-forms' ),
				__( 'E-mail address, phone number and name are sent as SHA-256 hashes only. Ask for consent in the form and choose that box in the connection.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'pixel', __( 'ID of the dataset (pixel)', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Access token', 'liberonda-forms' ), 'token' ),
			self::setting( 'test_code', __( 'Test event code', 'liberonda-forms' ), array( 'help' => __( 'From the page Test events. Only used by the test button and for tests from a form.', 'liberonda-forms' ) ) ),
		);
	}

	protected function base(): string {
		return 'https://graph.facebook.com/v26.0';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'token' ) );
	}

	public function test() {
		return self::account( $this->get( '/' . rawurlencode( trim( $this->key( 'pixel' ) ) ), array( 'fields' => 'name' ) ), 'name', 'id' );
	}

	public function actions(): array {
		return array(
			'event' => array(
				'label'  => __( 'Send an event', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'event', __( 'Name of the event', 'liberonda-forms' ), 'text', array( 'required' => true, 'default' => 'Lead', 'help' => __( 'Such as Lead, Contact, CompleteRegistration or SubmitApplication.', 'liberonda-forms' ) ) ),
					self::value( 'email', __( 'E-mail address', 'liberonda-forms' ), 'text', array( 'guess' => 'email' ) ),
					self::phone(),
					self::first(),
					self::last(),
					self::value( 'value', __( 'Value', 'liberonda-forms' ) ),
					self::value( 'currency', __( 'Currency', 'liberonda-forms' ), 'text', array( 'default' => 'EUR' ) ),
				),
				'more'   => array( 'free' => true, 'help' => __( 'More details of the event, sent as they are: no personal data.', 'liberonda-forms' ) ),
			),
		);
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$person = array(
			'em' => $d->get( 'email' ),
			'ph' => ltrim( preg_replace( '/\D+/', '', $d->get( 'phone' ) ), '0' ),
			'fn' => $first,
			'ln' => $last,
		);
		$user   = array();
		foreach ( $person as $name => $value ) {
			$value = trim( Letters::lower( $value ) );
			if ( '' !== $value ) {
				$user[ $name ] = array( hash( 'sha256', $value ) );
			}
		}
		$user  += array_filter(
			array(
				'client_user_agent' => $d->noted( 'agent' ),
				'fbp'               => $d->noted( 'fbp' ),
				'fbc'               => $d->noted( 'fbc' ),
			)
		);
		$custom = $d->custom();
		if ( is_numeric( $d->get( 'value' ) ) ) {
			$custom['value']    = (float) $d->get( 'value' );
			$custom['currency'] = strtoupper( $d->get( 'currency' ) );
		}
		$event = array(
			'event_name'       => $d->get( 'event' ),
			'event_time'       => isset( $d->entry['created_at'] ) ? strtotime( $d->entry['created_at'] . ' UTC' ) : time(),
			// Meta drops a second event with the same id.
			'event_id'         => $d->once(),
			'action_source'    => 'website',
			'event_source_url' => $d->fill( '{page:url}', 'line' ),
			'user_data'        => $user,
		);
		if ( $custom ) {
			$event['custom_data'] = $custom;
		}
		$body = array( 'data' => array( $event ) );
		if ( $d->test ) {
			if ( '' === trim( $this->key( 'test_code' ) ) ) {
				return self::no( __( 'Enter a test event code in the settings of the integration first: otherwise the test would count as a real entry.', 'liberonda-forms' ) );
			}
			$body['test_event_code'] = trim( $this->key( 'test_code' ) );
		}
		return self::done( $this->call( 'POST', '/' . rawurlencode( trim( $this->key( 'pixel' ) ) ) . '/events', array( 'json' => $body ) ) );
	}
}
