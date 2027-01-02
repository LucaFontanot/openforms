<?php
/**
 * Freshsales.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Freshsales.
 *
 * @internal
 */
class Freshsales extends Service {

	const ID = 'freshsales';

	/**
	 * How the addresses of accounts end.
	 *
	 * https://developers.freshworks.com/crm/api/: myfreshworks.com, and freshworks.com for accounts that moved.
	 * https://developer.freshsales.io/api/: freshsales.io, the older Freshsales.
	 */
	const HOSTS = array( 'myfreshworks.com', 'freshworks.com', 'freshsales.io' );

	public function about(): array {
		return array(
			'name'     => 'Freshsales',
			'category' => 'crm',
			'text'     => __( 'Creates or updates contacts of Freshsales or Freshworks CRM.', 'liberonda-forms' ),
			'link'     => 'https://www.freshworks.com/crm/login/',
			'steps'    => array(
				__( 'In Freshsales open your profile, Settings, API Settings.', 'liberonda-forms' ),
				__( 'Copy the API key and the address of your account (the bundle alias, such as example.myfreshworks.com) here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'domain', __( 'Address of the account', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'example.myfreshworks.com', 'hosts' => self::HOSTS ) ),
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		$server = $this->server( 'domain' );
		return $server . ( '.freshsales.io' === substr( $server, -14 ) ? '/api' : '/crm/sales/api' );
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Token token=' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::done( $this->get( '/settings/contacts/fields' ), '' );
	}

	public function actions(): array {
		return array(
			'contact' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options( self::at( $this->get( '/settings/contacts/fields' ), 'fields' ), 'name', 'label' );
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$contact = array_filter(
			array(
				'email'         => $d->get( 'email' ),
				'first_name'    => $first,
				'last_name'     => $last,
				'mobile_number' => $d->get( 'phone' ),
			)
		);
		foreach ( $d->custom() as $field => $value ) {
			if ( 0 === strpos( $field, 'cf_' ) ) {
				$contact['custom_field'][ $field ] = $value;
			} else {
				$contact[ $field ] = $value;
			}
		}
		$body = array(
			'unique_identifier' => array( 'emails' => $contact['email'] ),
			'contact'           => $contact,
		);
		return self::done( $this->call( 'POST', '/contacts/upsert', array( 'json' => $body ) ) );
	}
}
