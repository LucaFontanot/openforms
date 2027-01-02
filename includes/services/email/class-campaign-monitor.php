<?php
/**
 * Campaign Monitor.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Campaign Monitor.
 *
 * @internal
 */
class Campaign_Monitor extends Service {

	const ID = 'campaign-monitor';

	public function about(): array {
		return array(
			'name'     => 'Campaign Monitor',
			'category' => 'email',
			'text'     => __( 'Adds subscribers to a list, with custom fields and the consent to be measured.', 'liberonda-forms' ),
			'link'     => 'https://login.createsend.com/',
			'steps'    => array(
				__( 'In Campaign Monitor open Account settings, then API keys.', 'liberonda-forms' ),
				__( 'Generate an API key and copy it here. The key of the account shows the lists of all clients.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.createsend.com/api/v3.3';
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( $this->key( 'api_key' ), 'x' ) );
	}

	public function test() {
		$clients = $this->get( '/clients.json' );
		return is_wp_error( $clients ) ? $clients : implode( ', ', array_slice( array_column( $clients, 'Name' ), 0, 3 ) );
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
					self::value( 'track', __( 'Consent to be measured', 'liberonda-forms' ), 'pick', array( 'choices' => array( 'Unchanged' => __( 'Leave as it is', 'liberonda-forms' ), 'Yes' => __( 'Yes', 'liberonda-forms' ), 'No' => __( 'No', 'liberonda-forms' ) ), 'default' => 'Unchanged' ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'list' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'fields' === $source ) {
			return empty( $values['list'] ) ? array() : self::options( $this->get( '/lists/' . rawurlencode( $values['list'] ) . '/customfields.json' ), 'Key', 'FieldName' );
		}
		$clients = $this->get( '/clients.json' );
		$out     = array();
		foreach ( is_wp_error( $clients ) ? array() : array_slice( self::rows( $clients, 'ClientID', 'Name' ), 0, 25 ) as $client ) {
			$lists = self::options( $this->get( '/clients/' . rawurlencode( $client['ClientID'] ) . '/lists.json' ), 'ListID', 'Name' );
			if ( is_wp_error( $lists ) ) {
				return $lists;
			}
			foreach ( $lists as $list ) {
				$out[] = count( $clients ) > 1 ? array( 'label' => $client['Name'] . ': ' . $list['label'] ) + $list : $list;
			}
		}
		return is_wp_error( $clients ) ? $clients : $out;
	}

	public function send( Delivery $d ) {
		$body = array(
			'EmailAddress'   => $d->get( 'email' ),
			'Name'           => $d->get( 'name' ),
			'Resubscribe'    => $d->on( 'again' ),
			'ConsentToTrack' => $d->get( 'track' ) ? $d->get( 'track' ) : 'Unchanged',
		);
		foreach ( $d->custom() as $field => $value ) {
			$body['CustomFields'][] = array(
				'Key'   => $field,
				'Value' => $value,
			);
		}
		return self::done( $this->call( 'POST', '/subscribers/' . rawurlencode( $d->get( 'list' ) ) . '.json', array( 'json' => $body ) ) );
	}
}
