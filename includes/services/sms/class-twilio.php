<?php
/**
 * Twilio.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Sms;

use OpenForms\Entries;
use OpenForms\Services\Delivery;
use OpenForms\Services\Http;
use OpenForms\Services\Phone;
use OpenForms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Twilio.
 *
 * @internal
 */
class Twilio extends Service {

	const ID = 'twilio';

	public function about(): array {
		return array(
			'name'     => 'Twilio',
			'category' => 'sms',
			'text'     => __( 'Sends SMS and WhatsApp messages, to the visitor or to you.', 'openforms' ),
			'link'     => 'https://console.twilio.com/',
			'steps'    => array(
				__( 'On the first page of the Twilio console copy the Account SID and the Auth Token here.', 'openforms' ),
				__( 'Buy a number, or register a sender name, and choose it in the form. For WhatsApp the sender must be approved by Twilio.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'sid', __( 'Account SID', 'openforms' ), array( 'required' => true, 'placeholder' => 'AC...' ) ),
			self::secret( __( 'Auth token', 'openforms' ), 'token' ),
		);
	}

	protected function base(): string {
		return 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( trim( $this->key( 'sid' ) ) );
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( trim( $this->key( 'sid' ) ), $this->key( 'token' ) ) );
	}

	public function test() {
		return self::account( $this->get( '.json' ), 'friendly_name', 'sid' );
	}

	public function actions(): array {
		return array(
			'sms' => array(
				'label'  => __( 'Send an SMS', 'openforms' ),
				'fields' => array(
					self::value( 'from', __( 'Sender', 'openforms' ), 'text', array( 'required' => true, 'source' => 'numbers', 'help' => __( 'A number of Twilio, a registered name, or a messaging service that begins with MG.', 'openforms' ) ) ),
					self::phone( array( 'required' => true, 'help' => __( 'An answer of the form, or a number of your own with its country prefix.', 'openforms' ) ) ),
					self::message( __( 'Text', 'openforms' ), array( 'default' => __( 'Thank you for your message. We will be in touch soon.', 'openforms' ) ) ),
				),
			),
			'whatsapp' => array(
				'label'  => __( 'Send a WhatsApp message', 'openforms' ),
				'fields' => array(
					self::value( 'from', __( 'Sender', 'openforms' ), 'text', array( 'required' => true, 'source' => 'numbers', 'help' => __( 'A WhatsApp sender of Twilio.', 'openforms' ) ) ),
					self::phone( array( 'required' => true, 'help' => __( 'An answer of the form, or a number of your own with its country prefix.', 'openforms' ) ) ),
					self::value( 'template', __( 'Content SID of the template', 'openforms' ), 'text', array( 'help' => __( 'WhatsApp only lets you write first with an approved template (HX...). Without one, the text below arrives only within 24 hours of a message of that person.', 'openforms' ) ) ),
					self::value( 'variables', __( 'Values of the template', 'openforms' ), 'area', array( 'help' => __( 'One on each line: the first is {{1}}, the second {{2}}.', 'openforms' ) ) ),
					self::message( __( 'Text', 'openforms' ), array( 'required' => false, 'default' => '' ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options( self::at( $this->get( '/IncomingPhoneNumbers.json', array( 'PageSize' => 100 ) ), 'incoming_phone_numbers' ), 'phone_number', 'friendly_name' );
	}

	public function send( Delivery $d ) {
		$to = Phone::international( $d->get( 'phone' ) );
		$ok = is_wp_error( $to ) ? $to : Phone::allowed( $to );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$whatsapp = 'whatsapp' === $d->feed['action'];
		$from     = $d->get( 'from' );
		if ( $whatsapp ) {
			$body = array(
				'To'   => 'whatsapp:' . $to,
				'From' => 'whatsapp:' . Phone::clean( $from ),
			);
		} else {
			$body = array( 'To' => $to ) + ( 0 === strpos( $from, 'MG' ) && 34 === strlen( $from ) ? array( 'MessagingServiceSid' => $from ) : array( 'From' => $from ) );
		}
		if ( $whatsapp && '' !== $d->get( 'template' ) ) {
			$body['ContentSid'] = $d->get( 'template' );
			$lines              = $d->lines( 'variables' );
			if ( $lines ) {
				$body['ContentVariables'] = wp_json_encode( (object) array_combine( array_map( 'strval', range( 1, count( $lines ) ) ), array_map( 'trim', $lines ) ) );
			}
		} elseif ( '' === $d->get( 'message' ) ) {
			return self::no( __( 'There is no text to send.', 'openforms' ) );
		} else {
			$body['Body'] = Entries::cut( $d->get( 'message' ), 1500 );
		}
		return self::done( $this->call( 'POST', '/Messages.json', array( 'form' => $body ) ) );
	}
}
