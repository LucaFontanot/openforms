<?php
/**
 * Mailjet.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Mailjet.
 *
 * @internal
 */
class Mailjet extends Service {

	const ID = 'mailjet';

	public function about(): array {
		return array(
			'name'     => 'Mailjet',
			'category' => 'email',
			'text'     => __( 'Adds contacts to a list, with their properties.', 'liberonda-forms' ),
			'link'     => 'https://app.mailjet.com/account/apikeys',
			'steps'    => array(
				__( 'In Mailjet open Account settings, then API Key Management.', 'liberonda-forms' ),
				__( 'Copy the API key and the secret key here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
			self::secret( __( 'Secret key', 'liberonda-forms' ), 'secret_key' ),
		);
	}

	protected function base(): string {
		return 'https://api.mailjet.com/v3/REST';
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( $this->key( 'api_key' ), $this->key( 'secret_key' ) ) );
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
					self::flag( 'again', __( 'Subscribe people again who had left', 'liberonda-forms' ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return 'lists' === $source
			? self::options( self::at( $this->get( '/contactslist', array( 'Limit' => 1000 ) ), 'Data' ), 'ID', 'Name' )
			: self::options( self::at( $this->get( '/contactmetadata', array( 'Limit' => 1000 ) ), 'Data' ), 'Name', 'Name' );
	}

	public function send( Delivery $d ) {
		$body = array(
			'Email'  => $d->get( 'email' ),
			'Name'   => $d->get( 'name' ),
			'Action' => $d->on( 'again' ) ? 'addforce' : 'addnoforce',
		);
		if ( $d->custom() ) {
			$body['Properties'] = $d->custom();
		}
		return self::done( $this->call( 'POST', '/contactslist/' . rawurlencode( $d->get( 'list' ) ) . '/managecontact', array( 'json' => $body ) ) );
	}
}
