<?php
/**
 * Skebby.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Sms;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Phone;
use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Services\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Skebby.
 *
 * @internal
 */
class Skebby extends Service {

	const ID = 'skebby';

	public function about(): array {
		return array(
			'name'     => 'Skebby',
			'category' => 'sms',
			'text'     => __( 'Sends SMS through the Italian service Skebby.', 'liberonda-forms' ),
			'link'     => 'https://www.skebby.it/',
			'steps'    => array(
				__( 'Enter the e-mail address and the password of your Skebby account. The password is only used now and then to ask Skebby for a token, and is stored encrypted.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'user', __( 'User name', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Password', 'liberonda-forms' ), 'password' ),
		);
	}

	protected function base(): string {
		return 'https://api.skebby.it/API/v1.0/REST';
	}

	protected function call( $method, $path, array $args = array() ) {
		$name = 'liberonda_forms_skebby_' . md5( $this->key( 'user' ) . $this->key( 'password' ) );
		$pair = json_decode( Vault::open( get_transient( $name ) ), true );
		if ( ! is_array( $pair ) ) {
			$answer = Http::send( 'GET', $this->base() . '/token', array( 'headers' => array( 'Authorization' => Http::basic( $this->key( 'user' ), $this->key( 'password' ) ) ) ) );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			// The answer is "user_key;access_token".
			$pair = array_map( 'trim', array_pad( explode( ';', $answer['body'] ), 2, '' ) );
			if ( '' === $pair[0] || '' === $pair[1] ) {
				return self::incomplete();
			}
			set_transient( $name, Vault::seal( wp_json_encode( $pair ) ), 30 * MINUTE_IN_SECONDS );
		}
		$args['headers'] = array(
			'user_key'     => $pair[0],
			'Access_token' => $pair[1],
		);
		$answer          = parent::call( $method, $path, $args );
		if ( is_wp_error( $answer ) && 'liberonda_forms_service_auth' === $answer->get_error_code() ) {
			delete_transient( $name );
		}
		return $answer;
	}

	public function test() {
		$data = $this->get( '/status', array( 'getMoney' => 'true' ) );
		/* translators: %s: amount of money. */
		return is_wp_error( $data ) ? $data : sprintf( __( 'Balance %s EUR', 'liberonda-forms' ), number_format_i18n( (float) self::account( $data, 'money' ), 2 ) );
	}

	public function actions(): array {
		return array(
			'sms' => array(
				'label'  => __( 'Send an SMS', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'type', __( 'Quality', 'liberonda-forms' ), 'pick', array( 'choices' => array( 'GP' => __( 'High, with sender name and receipt', 'liberonda-forms' ), 'TI' => _x( 'Medium', 'priority or quality', 'liberonda-forms' ), 'SI' => __( 'Low cost', 'liberonda-forms' ) ), 'default' => 'GP' ) ),
					self::value( 'from', __( 'Sender', 'liberonda-forms' ), 'text', array( 'help' => __( 'A name registered at Skebby. Only for high quality.', 'liberonda-forms' ) ) ),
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
		$body = array(
			'message_type'  => $d->get( 'type' ),
			'message'       => Entries::cut( $d->get( 'message' ), 1000 ),
			'recipient'     => array( $to ),
			'returnCredits' => true,
		);
		if ( 'GP' === $d->get( 'type' ) && '' !== $d->get( 'from' ) ) {
			$body['sender'] = $d->get( 'from' );
		}
		return self::done( $this->call( 'POST', '/sms', array( 'json' => $body ) ) );
	}
}
