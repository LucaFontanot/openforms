<?php
/**
 * HubSpot.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * HubSpot.
 *
 * @internal
 */
class Hubspot extends Service {

	const ID = 'hubspot';

	public function about(): array {
		return array(
			'name'     => 'HubSpot',
			'category' => 'crm',
			'text'     => __( 'Creates contacts, deals and tickets, with any property.', 'liberonda-forms' ),
			'link'     => 'https://app.hubspot.com/l/settings/service-keys',
			'steps'    => array(
				__( 'In HubSpot open Settings, Integrations, Service Keys and create a key. A private app you already have works too.', 'liberonda-forms' ),
				__( 'Give it the scopes crm.objects.contacts, crm.objects.deals, tickets (read and write) and crm.schemas.contacts.read.', 'liberonda-forms' ),
				__( 'Copy the key here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Service key or access token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.hubapi.com';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) );
	}

	public function test() {
		$data = $this->get( '/account-info/2026-09/details' );
		/* translators: %s: number of an account. */
		return is_wp_error( $data ) ? $data : sprintf( __( 'Account %s', 'liberonda-forms' ), self::account( $data, 'portalId' ) );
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
					self::company(),
				),
				'more'   => array( 'source' => 'contacts' ),
			),
			'deal' => array(
				'label'  => __( 'Create a contact and a deal', 'liberonda-forms' ),
				'fields' => array(
					self::subject( __( 'Name of the deal', 'liberonda-forms' ) ),
					self::pick( 'stage', __( 'Stage', 'liberonda-forms' ), 'deals', array( 'required' => true ) ),
					self::value( 'amount', __( 'Amount', 'liberonda-forms' ) ),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::company(),
				),
				'more'   => array( 'source' => 'contacts' ),
			),
			'ticket' => array(
				'label'  => __( 'Create a contact and a ticket', 'liberonda-forms' ),
				'fields' => array(
					self::subject(),
					self::message(),
					self::pick( 'stage', __( 'Status', 'liberonda-forms' ), 'tickets', array( 'required' => true ) ),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::company(),
				),
				'more'   => array( 'source' => 'contacts' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'contacts' === $source ) {
			return self::options(
				self::at( $this->get( '/crm/properties/2026-09/contacts' ), 'results' ),
				'name',
				'label',
				static function ( $item ) {
					return ! empty( $item['modificationMetadata']['readOnlyValue'] ) || ! empty( $item['hidden'] ) || in_array( self::account( $item, 'name' ), array( 'email', 'firstname', 'lastname', 'phone', 'company' ), true );
				}
			);
		}
		$lines = self::at( $this->get( '/crm/pipelines/2026-09/' . $source ), 'results' );
		$out   = array();
		foreach ( is_wp_error( $lines ) ? array() : self::rows( $lines, 'id', 'label', 'stages' ) as $line ) {
			foreach ( self::rows( $line['stages'], 'id', 'label' ) as $stage ) {
				$out[] = array(
					'value' => $line['id'] . '|' . $stage['id'],
					'label' => $line['label'] . ': ' . $stage['label'],
				);
			}
		}
		return is_wp_error( $lines ) ? $lines : $out;
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$person = array_filter(
			array(
				'email'     => $d->get( 'email' ),
				'firstname' => $first,
				'lastname'  => $last,
				'phone'     => $d->get( 'phone' ),
				'company'   => $d->get( 'company' ),
			)
		) + $d->custom();
		$answer = $this->call( 'PATCH', '/crm/objects/2026-09/contacts/' . rawurlencode( $person['email'] ) . '?idProperty=email', array( 'json' => array( 'properties' => $person ) ) );
		$data   = is_wp_error( $answer ) ? (array) $answer->get_error_data() : array();
		if ( isset( $data['http'] ) && 404 === $data['http'] ) {
			$answer = $this->call( 'POST', '/crm/objects/2026-09/contacts', array( 'json' => array( 'properties' => $person ) ) );
		}
		if ( is_wp_error( $answer ) || 'contact' === $d->feed['action'] ) {
			return self::done( $answer );
		}
		list( $pipeline, $stage ) = array_pad( explode( '|', $d->get( 'stage' ), 2 ), 2, '' );
		$deal  = 'deal' === $d->feed['action'];
		$thing = $deal ? array(
			'dealname'  => $d->get( 'subject' ),
			'pipeline'  => $pipeline,
			'dealstage' => $stage,
			'amount'    => preg_replace( '/[^0-9.]/', '', $d->get( 'amount' ) ),
		) : array(
			'subject'           => $d->get( 'subject' ),
			'content'           => $d->get( 'message' ),
			'hs_pipeline'       => $pipeline,
			'hs_pipeline_stage' => $stage,
		);
		$body  = array(
			'properties'   => array_filter( $thing, 'strlen' ),
			'associations' => array(
				array(
					'to'    => array( 'id' => self::account( $answer['data'], 'id' ) ),
					'types' => array(
						array(
							'associationCategory' => 'HUBSPOT_DEFINED',
							// The numbers HubSpot gives to "deal to contact" and "ticket to contact".
							'associationTypeId'   => $deal ? 3 : 16,
						),
					),
				),
			),
		);
		return self::done( $this->call( 'POST', '/crm/objects/2026-09/' . ( $deal ? 'deals' : 'tickets' ), array( 'json' => $body ) ) );
	}
}
