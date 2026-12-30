<?php
/**
 * SendGrid Marketing.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Email;

use OpenForms\Services\Delivery;
use OpenForms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * SendGrid Marketing.
 *
 * @internal
 */
class Sendgrid extends Service {

	const ID = 'sendgrid';

	public function about(): array {
		return array(
			'name'     => 'SendGrid Marketing',
			'category' => 'email',
			'text'     => __( 'Adds contacts to lists of Twilio SendGrid, with custom fields.', 'openforms' ),
			'link'     => 'https://app.sendgrid.com/settings/api_keys',
			'steps'    => array(
				__( 'In SendGrid open Settings, then API Keys, and choose Create API Key.', 'openforms' ),
				__( 'Give it full access to Marketing and copy it here.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'openforms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.sendgrid.com/v3';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::counted( $this->choices( 'lists', array() ) );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'openforms' ),
				'fields' => array(
					self::value( 'lists', __( 'Lists', 'openforms' ), 'many', array( 'source' => 'lists' ) ),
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
		if ( 'lists' === $source ) {
			return self::options( self::at( $this->get( '/marketing/lists', array( 'page_size' => 1000 ) ), 'result' ), 'id', 'name' );
		}
		return self::options( self::at( $this->get( '/marketing/field_definitions' ), 'custom_fields' ), 'id', 'name' );
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$contact = array_filter(
			array(
				'email'         => $d->get( 'email' ),
				'first_name'    => $first,
				'last_name'     => $last,
				'phone_number'  => $d->get( 'phone' ),
				'custom_fields' => $d->custom(),
			)
		);
		$body    = array( 'contacts' => array( $contact ) );
		if ( $d->many( 'lists' ) ) {
			$body['list_ids'] = $d->many( 'lists' );
		}
		return self::done( $this->call( 'PUT', '/marketing/contacts', array( 'json' => $body ) ), __( 'Accepted. SendGrid adds contacts within a few minutes.', 'openforms' ) );
	}
}
