<?php
/**
 * Pipedrive.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Pipedrive.
 *
 * @internal
 */
class Pipedrive extends Service {

	const ID = 'pipedrive';

	public function about(): array {
		return array(
			'name'     => 'Pipedrive',
			'category' => 'crm',
			'text'     => __( 'Creates people, leads and deals, with your own fields and a note.', 'liberonda-forms' ),
			'link'     => 'https://app.pipedrive.com/settings/api',
			'steps'    => array(
				__( 'In Pipedrive open Personal preferences, then API.', 'liberonda-forms' ),
				__( 'Copy your personal API token here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.pipedrive.com';
	}

	protected function auth(): array {
		return array( 'x-api-token' => $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/v1/users/me' ), 'data.company_name', 'data.name' );
	}

	public function actions(): array {
		return array(
			'person' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::email(),
					self::whole_name(),
					self::phone(),
					self::message( __( 'Note', 'liberonda-forms' ), array( 'required' => false ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
			'lead' => array(
				'label'  => __( 'Create a person and a lead', 'liberonda-forms' ),
				'fields' => array(
					self::subject(),
					self::email(),
					self::whole_name(),
					self::phone(),
					self::message( __( 'Note', 'liberonda-forms' ), array( 'required' => false ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
			'deal' => array(
				'label'  => __( 'Create a person and a deal', 'liberonda-forms' ),
				'fields' => array(
					self::subject(),
					self::pick( 'stage', __( 'Stage', 'liberonda-forms' ), 'stages' ),
					self::value( 'amount', __( 'Amount', 'liberonda-forms' ) ),
					self::email(),
					self::whole_name(),
					self::phone(),
					self::message( __( 'Note', 'liberonda-forms' ), array( 'required' => false ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'fields' === $source ) {
			return self::options(
				self::at( $this->get( '/v1/personFields', array( 'limit' => 500 ) ), 'data' ),
				'key',
				'name',
				static function ( $item ) {
					// The keys of the fields a company adds are long hashes.
					return strlen( self::account( $item, 'key' ) ) < 40;
				}
			);
		}
		$lines  = self::options( self::at( $this->get( '/api/v2/pipelines' ), 'data' ), 'id', 'name' );
		$names  = is_wp_error( $lines ) ? array() : array_column( $lines, 'label', 'value' );
		$stages = self::at( $this->get( '/api/v2/stages', array( 'limit' => 500 ) ), 'data' );
		$out    = array();
		foreach ( is_wp_error( $stages ) ? array() : self::rows( $stages, 'id', 'pipeline_id', 'name' ) as $stage ) {
			$out[] = array(
				'value' => (string) $stage['id'],
				'label' => ( isset( $names[ $stage['pipeline_id'] ] ) ? $names[ $stage['pipeline_id'] ] . ': ' : '' ) . $stage['name'],
			);
		}
		return is_wp_error( $stages ) ? $stages : $out;
	}

	public function send( Delivery $d ) {
		$email = $d->get( 'email' );
		$found = $this->get(
			'/api/v2/persons/search',
			array(
				'term'        => $email,
				'fields'      => 'email',
				'exact_match' => 'true',
			)
		);
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$id     = self::account( $found, 'data.items.0.item.id' );
		$person = array( 'name' => $d->get( 'name' ) ? $d->get( 'name' ) : $email );
		if ( $d->custom() ) {
			$person['custom_fields'] = $d->custom();
		}
		if ( $d->get( 'phone' ) ) {
			$person['phones'] = array(
				array(
					'value'   => $d->get( 'phone' ),
					'primary' => true,
				),
			);
		}
		if ( ! $id ) {
			$person['emails'] = array(
				array(
					'value'   => $email,
					'primary' => true,
				),
			);
		}
		$answer = $this->call( $id ? 'PATCH' : 'POST', '/api/v2/persons' . ( $id ? '/' . rawurlencode( $id ) : '' ), array( 'json' => $person ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$id   = (int) self::account( $answer['data'], 'data.id' );
		$note = array( 'person_id' => $id );
		if ( 'lead' === $d->feed['action'] ) {
			$lead   = array(
				'title'     => $d->get( 'subject' ),
				'person_id' => $id,
			);
			$answer = $this->call( 'POST', '/v1/leads', array( 'json' => $lead ) );
			$note   = is_wp_error( $answer ) ? $note : array( 'lead_id' => self::account( $answer['data'], 'data.id' ) );
		} elseif ( 'deal' === $d->feed['action'] ) {
			$deal = array(
				'title'     => $d->get( 'subject' ),
				'person_id' => $id,
			);
			if ( $d->get( 'stage' ) ) {
				$deal['stage_id'] = (int) $d->get( 'stage' );
			}
			if ( is_numeric( $d->get( 'amount' ) ) ) {
				$deal['value'] = (float) $d->get( 'amount' );
			}
			$answer = $this->call( 'POST', '/api/v2/deals', array( 'json' => $deal ) );
			$note   = is_wp_error( $answer ) ? $note : array( 'deal_id' => (int) self::account( $answer['data'], 'data.id' ) );
		}
		if ( is_wp_error( $answer ) || '' === $d->get( 'message' ) ) {
			return self::done( $answer );
		}
		$text = nl2br( esc_html( $d->get( 'message' ) ) );
		return self::done( $this->call( 'POST', '/v1/notes', array( 'json' => array( 'content' => $text ) + $note ) ) );
	}
}
