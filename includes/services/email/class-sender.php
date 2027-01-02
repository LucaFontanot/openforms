<?php
/**
 * Sender.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Phone;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Sender.
 *
 * @internal
 */
class Sender extends Service {

	const ID = 'sender';

	public function about(): array {
		return array(
			'name'     => 'Sender',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to groups, with your own fields, and starts automations.', 'liberonda-forms' ),
			'link'     => 'https://app.sender.net/settings/tokens',
			'steps'    => array(
				__( 'In Sender open Account settings, then API access tokens.', 'liberonda-forms' ),
				__( 'Create a token and copy it here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.sender.net/v2';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::counted( $this->choices( 'groups', array() ) );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'groups', __( 'Groups', 'liberonda-forms' ), 'many', array( 'source' => 'groups' ) ),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::flag( 'automation', __( 'Start automations', 'liberonda-forms' ), array( 'default' => true ) ),
				),
				'more'   => array( 'free' => true, 'help' => __( 'Write the name of the field as Sender shows it, without brackets.', 'liberonda-forms' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options( self::at( $this->get( '/groups' ), 'data' ), 'id', 'title' );
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$body   = array_filter(
			array(
				'email'     => $d->get( 'email' ),
				'firstname' => $first,
				'lastname'  => $last,
				'phone'     => Phone::clean( $d->get( 'phone' ) ),
				'groups'    => $d->many( 'groups' ),
			)
		) + array( 'trigger_automation' => $d->on( 'automation' ) );
		foreach ( $d->custom() as $field => $value ) {
			$body['fields'][ '{$' . trim( $field, '{$} ' ) . '}' ] = $value;
		}
		return self::done( $this->call( 'POST', '/subscribers', array( 'json' => $body ) ) );
	}
}
