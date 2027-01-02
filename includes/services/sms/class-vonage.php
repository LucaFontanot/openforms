<?php
/**
 * Vonage.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Sms;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Phone;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Vonage.
 *
 * @internal
 */
class Vonage extends Service {

	const ID = 'vonage';

	public function about(): array {
		return array(
			'name'     => 'Vonage',
			'category' => 'sms',
			'text'     => __( 'Sends SMS, to the visitor or to you.', 'liberonda-forms' ),
			'link'     => 'https://dashboard.vonage.com/',
			'steps'    => array(
				__( 'On the first page of the Vonage dashboard copy the API key and the API secret here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'api_key', __( 'API key', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'API secret', 'liberonda-forms' ), 'api_secret' ),
		);
	}

	private function pair() {
		return array(
			'api_key'    => trim( $this->key( 'api_key' ) ),
			'api_secret' => $this->key( 'api_secret' ),
		);
	}

	public function test() {
		$data = $this->get( 'https://rest.nexmo.com/account/get-balance', $this->pair() );
		/* translators: %s: amount of money. */
		return is_wp_error( $data ) ? $data : sprintf( __( 'Balance %s EUR', 'liberonda-forms' ), number_format_i18n( (float) self::account( $data, 'value' ), 2 ) );
	}

	public function actions(): array {
		return array(
			'sms' => array(
				'label'  => __( 'Send an SMS', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'from', __( 'Sender', 'liberonda-forms' ), 'text', array( 'required' => true, 'help' => __( 'A number of Vonage, or a name of up to 11 letters where the country allows it.', 'liberonda-forms' ) ) ),
					self::phone( array( 'required' => true, 'help' => __( 'An answer of the form, or a number of your own with its country prefix.', 'liberonda-forms' ) ) ),
					self::message( __( 'Text', 'liberonda-forms' ), array( 'default' => __( 'Thank you for your message. We will be in touch soon.', 'liberonda-forms' ) ) ),
				),
			),
		);
	}

	public function send( Delivery $d ) {
		$to = Phone::international( $d->get( 'phone' ) );
		$ok = is_wp_error( $to ) ? $to : Phone::allowed( $to );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$text   = $d->get( 'message' );
		$body   = array(
			'from' => $d->get( 'from' ),
			'to'   => ltrim( $to, '+' ),
			'text' => Entries::cut( $text, 1000 ),
			'type' => preg_match( '/[^\x00-\x7F]/', $text ) ? 'unicode' : 'text',
		) + $this->pair();
		$answer = $this->call( 'POST', 'https://rest.nexmo.com/sms/json', array( 'form' => $body ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$status = self::account( $answer['data'], 'messages.0.status' );
		if ( '0' === $status ) {
			return true;
		}
		$said = self::account( $answer['data'], 'messages.0.error-text' );
		// 1 is "too fast", 4 a wrong key.
		return new \WP_Error( '4' === $status ? 'liberonda_forms_service_auth' : 'liberonda_forms_service_refused', '' !== $said ? $said : __( 'Vonage did not accept the message.', 'liberonda-forms' ), array( 'retry' => '1' === $status ) );
	}
}
