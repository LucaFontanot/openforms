<?php
/**
 * Omnisend.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Phone;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Omnisend.
 *
 * @internal
 */
class Omnisend extends Service {

	const ID = 'omnisend';

	public function about(): array {
		return array(
			'name'     => 'Omnisend',
			'category' => 'email',
			'text'     => __( 'Adds subscribers for e-mail and SMS, with tags and your own properties.', 'liberonda-forms' ),
			'link'     => 'https://app.omnisend.com/store-settings/api-keys',
			'steps'    => array(
				__( 'In Omnisend open Store settings, then API keys.', 'liberonda-forms' ),
				__( 'Create a key with the right to read and write contacts and copy it here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.omnisend.com/api';
	}

	protected function auth(): array {
		return array(
		'Authorization'    => 'Omnisend-API-Key ' . $this->key( 'api_key' ),
		'Omnisend-Version' => '2026-03-15',
	);
	}

	public function test() {
		return self::done( $this->get( '/contacts', array( 'limit' => 1 ) ), '' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::email(),
					self::flag( 'consent', __( 'Subscribe to e-mail marketing', 'liberonda-forms' ), array( 'default' => true ) ),
					self::first(),
					self::last(),
					self::phone(),
					self::flag( 'sms', __( 'Subscribe to SMS marketing', 'liberonda-forms' ) ),
					self::tag_names(),
				),
				'more'   => array( 'free' => true ),
			),
		);
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$channel = static function ( $yes ) {
			return array( 'status' => $yes ? 'subscribed' : 'nonSubscribed' );
		};
		$body    = array_filter(
			array(
				'firstName'        => $first,
				'lastName'         => $last,
				'tags'             => $d->many( 'tags' ),
				'customProperties' => $d->custom(),
			)
		);
		$body['identifiers'][] = array(
			'type'     => 'email',
			'id'       => $d->get( 'email' ),
			'channels' => array( 'email' => $channel( $d->on( 'consent' ) ) ),
		);
		$phone                 = Phone::clean( $d->get( 'phone' ) );
		if ( '+' === substr( $phone, 0, 1 ) ) {
			$body['identifiers'][] = array(
				'type'     => 'phone',
				'id'       => $phone,
				'channels' => array( 'sms' => $channel( $d->on( 'sms' ) ) ),
			);
		}
		return self::done( $this->call( 'POST', '/contacts', array( 'json' => $body ) ) );
	}
}
