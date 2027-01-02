<?php
/**
 * Moosend.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Moosend.
 *
 * @internal
 */
class Moosend extends Service {

	const ID = 'moosend';

	public function about(): array {
		return array(
			'name'     => 'Moosend',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to an e-mail list, with tags and custom fields.', 'liberonda-forms' ),
			'link'     => 'https://identity.moosend.com/',
			'steps'    => array(
				__( 'In Moosend open Settings, then API key.', 'liberonda-forms' ),
				__( 'Copy the key here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.moosend.com/v3';
	}

	/** The key goes in the address, and an error comes with status 200. */
	protected function call( $method, $path, array $args = array() ) {
		$args['query'] = ( isset( $args['query'] ) ? $args['query'] : array() ) + array( 'apikey' => $this->key( 'api_key' ) );
		$answer        = parent::call( $method, $path, $args );
		if ( ! is_wp_error( $answer ) && ! empty( $answer['data']['Code'] ) ) {
			$said = isset( $answer['data']['Error'] ) ? (string) $answer['data']['Error'] : (string) $answer['data']['Code'];
			return new \WP_Error( false !== stripos( $said, 'KEY' ) ? 'liberonda_forms_service_auth' : 'liberonda_forms_service_refused', $said, array( 'retry' => false ) );
		}
		return $answer;
	}

	public function test() {
		return self::counted( $this->choices( 'lists', array() ) );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::mailing_list(),
					self::email(),
					self::whole_name(),
					self::tag_names(),
					self::flag( 'confirmed', __( 'The person has already confirmed: skip the double opt-in', 'liberonda-forms' ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'list' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'lists' === $source ) {
			return self::options( self::at( $this->get( '/lists/1/1000.json' ), 'Context.MailingLists' ), 'ID', 'Name' );
		}
		return empty( $values['list'] ) ? array() : self::options( self::at( $this->get( '/lists/' . rawurlencode( $values['list'] ) . '/details.json' ), 'Context.CustomFieldsDefinition' ), 'Name', 'Name' );
	}

	public function send( Delivery $d ) {
		$body = array_filter(
			array(
				'Email'                  => $d->get( 'email' ),
				'Name'                   => $d->get( 'name' ),
				'Tags'                   => $d->many( 'tags' ),
				'HasExternalDoubleOptIn' => $d->on( 'confirmed' ),
			)
		);
		foreach ( $d->custom() as $field => $value ) {
			$body['CustomFields'][] = $field . '=' . $value;
		}
		return self::done( $this->call( 'POST', '/subscribers/' . rawurlencode( $d->get( 'list' ) ) . '/subscribe.json', array( 'json' => $body ) ) );
	}
}
