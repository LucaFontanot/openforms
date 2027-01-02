<?php
/**
 * GetResponse.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * GetResponse.
 *
 * @internal
 */
class Getresponse extends Service {

	const ID = 'getresponse';

	public function about(): array {
		return array(
			'name'     => 'GetResponse',
			'category' => 'email',
			'text'     => __( 'Adds contacts to a list, with tags, custom fields and the autoresponder.', 'liberonda-forms' ),
			'link'     => 'https://app.getresponse.com/api',
			'steps'    => array(
				__( 'In GetResponse open Integrations & API, then API.', 'liberonda-forms' ),
				__( 'Generate an API key and copy it here. Keys that are not used for 90 days expire.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.getresponse.com/v3';
	}

	protected function auth(): array {
		return array( 'X-Auth-Token' => 'api-key ' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/accounts' ), 'companyName', 'email' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::mailing_list(),
					self::email(),
					self::whole_name(),
					self::value( 'tags', __( 'Tags', 'liberonda-forms' ), 'many', array( 'source' => 'tags' ) ),
					self::flag( 'cycle', __( 'Start the autoresponder', 'liberonda-forms' ), array( 'default' => true ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		switch ( $source ) {
			case 'lists':
				return self::options( $this->get( '/campaigns', array( 'perPage' => 1000 ) ), 'campaignId', 'name' );
			case 'tags':
				return self::options( $this->get( '/tags', array( 'perPage' => 1000 ) ), 'tagId', 'name' );
		}
		return self::options( $this->get( '/custom-fields', array( 'perPage' => 1000 ) ), 'customFieldId', 'name' );
	}

	public function send( Delivery $d ) {
		$body = array(
			'email'    => $d->get( 'email' ),
			'campaign' => array( 'campaignId' => $d->get( 'list' ) ),
		);
		if ( '' !== $d->get( 'name' ) ) {
			$body['name'] = $d->get( 'name' );
		}
		if ( $d->on( 'cycle' ) ) {
			$body['dayOfCycle'] = 0;
		}
		foreach ( $d->many( 'tags' ) as $tag ) {
			$body['tags'][] = array( 'tagId' => $tag );
		}
		foreach ( $d->custom() as $field => $value ) {
			$body['customFieldValues'][] = array(
				'customFieldId' => (string) $field,
				'value'         => array( $value ),
			);
		}
		$answer = $this->call( 'POST', '/contacts', array( 'json' => $body ) );
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			if ( isset( $data['http'] ) && 409 === $data['http'] ) {
				return __( 'Already in the list, left as it is.', 'liberonda-forms' );
			}
		}
		return self::done( $answer );
	}
}
