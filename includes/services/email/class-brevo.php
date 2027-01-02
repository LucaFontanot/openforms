<?php
/**
 * Brevo, contacts and SMS.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Phone;

defined( 'ABSPATH' ) || exit;

/**
 * Brevo, contacts and SMS.
 *
 * @internal
 */
class Brevo extends Service {

	const ID = 'brevo';

	public function about(): array {
		return array(
			'name'     => 'Brevo',
			'category' => 'email',
			'text'     => __( 'Adds contacts to lists, with double opt-in, and sends SMS messages.', 'liberonda-forms' ),
			'link'     => 'https://app.brevo.com/settings/keys/api',
			'steps'    => array(
				__( 'In Brevo open the menu of your account, then SMTP & API, API keys.', 'liberonda-forms' ),
				__( 'Generate a new API key and copy it here. For SMS you need credits in the account.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array( self::secret( __( 'API key', 'liberonda-forms' ) ) );
	}

	protected function base(): string {
		return 'https://api.brevo.com/v3';
	}

	protected function auth(): array {
		return array( 'api-key' => $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/account' ), 'companyName', 'email' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'lists', __( 'Lists', 'liberonda-forms' ), 'many', array( 'source' => 'lists', 'required' => true ) ),
					self::email(),
					self::flag( 'double', __( 'Ask the person to confirm by e-mail (double opt-in)', 'liberonda-forms' ) ),
					self::pick( 'template', __( 'Confirmation e-mail', 'liberonda-forms' ), 'templates', array( 'help' => __( 'Only for double opt-in. The template needs the tag "optin" in Brevo.', 'liberonda-forms' ) ) ),
					self::value( 'redirect', __( 'Page after the confirmation', 'liberonda-forms' ), 'text', array( 'default' => '{site:url}' ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
			'sms'       => array(
				'label'  => __( 'Send an SMS', 'liberonda-forms' ),
				'fields' => array(
					self::phone( array( 'required' => true, 'label' => __( 'Send to', 'liberonda-forms' ) ) ),
					self::value( 'sender', __( 'Sender', 'liberonda-forms' ), 'text', array( 'required' => true, 'help' => __( 'Up to 11 letters and numbers.', 'liberonda-forms' ) ) ),
					self::message( __( 'Text', 'liberonda-forms' ), array( 'default' => '{form:title}' ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		switch ( $source ) {
			case 'lists':
				return self::options( self::at( $this->get( '/contacts/lists', array( 'limit' => 50 ) ), 'lists' ), 'id', 'name' );
			case 'templates':
				return self::options( self::at( $this->get( '/smtp/templates', array( 'templateStatus' => 'true', 'limit' => 200 ) ), 'templates' ), 'id', 'name' );
			case 'fields':
				return self::options(
					self::at( $this->get( '/contacts/attributes' ), 'attributes' ),
					'name',
					'name',
					static function ( $item ) {
						return isset( $item['category'] ) && ! in_array( $item['category'], array( 'normal', 'category' ), true );
					}
				);
		}
		return array();
	}

	public function send( Delivery $d ) {
		if ( 'sms' === $d->feed['action'] ) {
			$to = Phone::international( $d->get( 'phone' ) );
			$ok = is_wp_error( $to ) ? $to : Phone::allowed( $to );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$body = array(
				'recipient' => ltrim( $to, '+' ),
				'sender'    => $d->get( 'sender' ),
				'content'   => $d->get( 'message' ),
				'type'      => 'transactional',
			);
			return self::done( $this->call( 'POST', '/transactionalSMS/send', array( 'json' => $body ) ) );
		}
		$lists = array_map( 'intval', $d->many( 'lists' ) );
		$body  = array( 'email' => $d->get( 'email' ) );
		if ( $d->custom() ) {
			$body['attributes'] = $d->custom();
		}
		if ( $d->on( 'double' ) ) {
			if ( '' === $d->get( 'template' ) ) {
				return self::no( __( 'Choose the confirmation e-mail for the double opt-in.', 'liberonda-forms' ) );
			}
			$body += array(
				'includeListIds' => $lists,
				'templateId'     => (int) $d->get( 'template' ),
				'redirectionUrl' => $d->get( 'redirect' ) ? $d->get( 'redirect' ) : home_url( '/' ),
			);
			return self::done( $this->call( 'POST', '/contacts/doubleOptinConfirmation', array( 'json' => $body ) ) );
		}
		$body += array(
			'listIds'       => $lists,
			'updateEnabled' => true,
		);
		return self::done( $this->call( 'POST', '/contacts', array( 'json' => $body ) ) );
	}
}
