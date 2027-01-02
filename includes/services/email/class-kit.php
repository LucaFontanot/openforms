<?php
/**
 * Kit (ConvertKit).
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Kit (ConvertKit).
 *
 * @internal
 */
class Kit extends Service {

	const ID = 'kit';

	public function about(): array {
		return array(
			'name'     => 'Kit (ConvertKit)',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to a form of Kit, with tags and custom fields.', 'liberonda-forms' ),
			'link'     => 'https://app.kit.com/account_settings/developer_settings',
			'steps'    => array(
				__( 'In Kit open Settings, then Developer.', 'liberonda-forms' ),
				__( 'Add a new V4 API key and copy it here. Keys of older versions do not work.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.kit.com/v4';
	}

	protected function auth(): array {
		return array( 'X-Kit-Api-Key' => $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/account' ), 'account.name', 'user.email' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'form', __( 'Form', 'liberonda-forms' ), 'forms', array( 'help' => __( 'The form of Kit decides about the confirmation e-mail.', 'liberonda-forms' ) ) ),
					self::email(),
					self::first(),
					self::value( 'tags', __( 'Tags', 'liberonda-forms' ), 'many', array( 'source' => 'tags' ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		switch ( $source ) {
			case 'forms':
				return self::options( self::at( $this->get( '/forms', array( 'per_page' => 1000 ) ), 'forms' ), 'id', 'name' );
			case 'tags':
				return self::options( self::at( $this->get( '/tags', array( 'per_page' => 1000 ) ), 'tags' ), 'id', 'name' );
		}
		return self::options( self::at( $this->get( '/custom_fields', array( 'per_page' => 1000 ) ), 'custom_fields' ), 'key', 'label' );
	}

	public function send( Delivery $d ) {
		$email = $d->get( 'email' );
		$body  = array( 'email_address' => $email );
		if ( '' !== $d->get( 'first' ) ) {
			$body['first_name'] = $d->get( 'first' );
		}
		if ( $d->custom() ) {
			$body['fields'] = $d->custom();
		}
		$answer = $this->call( 'POST', '/subscribers', array( 'json' => $body ) );
		$paths  = array();
		if ( '' !== $d->get( 'form' ) ) {
			$paths[] = '/forms/' . rawurlencode( $d->get( 'form' ) ) . '/subscribers';
		}
		foreach ( $d->many( 'tags' ) as $tag ) {
			$paths[] = '/tags/' . rawurlencode( $tag ) . '/subscribers';
		}
		foreach ( $paths as $path ) {
			if ( is_wp_error( $answer ) ) {
				break;
			}
			$answer = $this->call( 'POST', $path, array( 'json' => array( 'email_address' => $email ) ) );
		}
		return self::done( $answer );
	}
}
