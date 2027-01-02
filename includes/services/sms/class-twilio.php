<?php
/**
 * Twilio.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Sms;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Phone;
use Liberonda\Forms\Services\Service;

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
			'text'     => __( 'Sends SMS and WhatsApp messages, to the visitor or to you.', 'liberonda-forms' ),
			'link'     => 'https://console.twilio.com/',
			'steps'    => array(
				__( 'On the first page of the Twilio console copy the Account SID and the Auth Token here.', 'liberonda-forms' ),
				__( 'Buy a number, or register a sender name, and choose it in the form. For WhatsApp the sender must be approved by Twilio.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'sid', __( 'Account SID', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'AC...' ) ),
			self::secret( __( 'Auth token', 'liberonda-forms' ), 'token' ),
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
				'label'  => __( 'Send an SMS', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'from', __( 'Sender', 'liberonda-forms' ), 'text', array( 'required' => true, 'source' => 'numbers', 'help' => __( 'A number of Twilio, a registered name, or a messaging service that begins with MG.', 'liberonda-forms' ) ) ),
					self::phone( array( 'required' => true, 'help' => __( 'An answer of the form, or a number of your own with its country prefix.', 'liberonda-forms' ) ) ),
					self::message( __( 'Text', 'liberonda-forms' ), array( 'default' => __( 'Thank you for your message. We will be in touch soon.', 'liberonda-forms' ) ) ),
				),
			),
			'whatsapp' => array(
				'label'  => __( 'Send a WhatsApp message', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'from', __( 'Sender', 'liberonda-forms' ), 'text', array( 'required' => true, 'source' => 'numbers', 'help' => __( 'A WhatsApp sender of Twilio.', 'liberonda-forms' ) ) ),
					self::phone( array( 'required' => true, 'help' => __( 'An answer of the form, or a number of your own with its country prefix.', 'liberonda-forms' ) ) ),
					self::value( 'template', __( 'Content SID of the template', 'liberonda-forms' ), 'text', array( 'help' => __( 'WhatsApp only lets you write first with an approved template (HX...). Without one, the text below arrives only within 24 hours of a message of that person.', 'liberonda-forms' ) ) ),
					self::value( 'variables', __( 'Values of the template', 'liberonda-forms' ), 'area', array( 'help' => __( 'One on each line: the first is {{1}}, the second {{2}}.', 'liberonda-forms' ) ) ),
					self::message( __( 'Text', 'liberonda-forms' ), array( 'required' => false, 'default' => '' ) ),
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
			return self::no( __( 'There is no text to send.', 'liberonda-forms' ) );
		} else {
			$body['Body'] = Entries::cut( $d->get( 'message' ), 1500 );
		}
		return self::done( $this->call( 'POST', '/Messages.json', array( 'form' => $body ) ) );
	}
}
