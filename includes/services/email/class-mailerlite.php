<?php
/**
 * MailerLite.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * MailerLite.
 *
 * @internal
 */
class Mailerlite extends Service {

	const ID = 'mailerlite';

	public function about(): array {
		return array(
			'name'     => 'MailerLite',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to groups, with your own fields.', 'liberonda-forms' ),
			'link'     => 'https://dashboard.mailerlite.com/integrations/api',
			'steps'    => array(
				__( 'In MailerLite open Integrations and choose MailerLite API.', 'liberonda-forms' ),
				__( 'Choose Generate new token, give it a name and copy it here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://connect.mailerlite.com/api';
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
					self::flag( 'double', __( 'Ask the person to confirm by e-mail (double opt-in)', 'liberonda-forms' ), array( 'help' => __( 'Double opt-in for API must also be on in the settings of MailerLite.', 'liberonda-forms' ) ) ),
					self::flag( 'again', __( 'Subscribe people again who had left', 'liberonda-forms' ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'groups' === $source ) {
			return self::options( self::at( $this->get( '/groups', array( 'limit' => 1000 ) ), 'data' ), 'id', 'name' );
		}
		return self::options(
			self::at( $this->get( '/fields', array( 'limit' => 200 ) ), 'data' ),
			'key',
			'name',
			static function ( $item ) {
				return 'email' === $item['key'];
			}
		);
	}

	public function send( Delivery $d ) {
		$body = array(
			'email'  => $d->get( 'email' ),
			'fields' => (object) $d->custom(),
			'status' => $d->on( 'double' ) ? 'unconfirmed' : 'active',
		);
		if ( $d->many( 'groups' ) ) {
			$body['groups'] = $d->many( 'groups' );
		}
		if ( $d->on( 'again' ) ) {
			$body['resubscribe'] = true;
		}
		return self::done( $this->call( 'POST', '/subscribers', array( 'json' => $body ) ) );
	}
}
