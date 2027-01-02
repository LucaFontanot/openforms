<?php
/**
 * ActiveCampaign.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * ActiveCampaign.
 *
 * @internal
 */
class Activecampaign extends Service {

	const ID = 'activecampaign';

	public function about(): array {
		return array(
			'name'     => 'ActiveCampaign',
			'category' => 'email',
			'text'     => __( 'Adds contacts to lists, with tags and custom fields.', 'liberonda-forms' ),
			'link'     => 'https://www.activecampaign.com/login',
			'steps'    => array(
				__( 'In ActiveCampaign open Settings, then Developer.', 'liberonda-forms' ),
				__( 'Copy the URL and the Key into the two boxes here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'url', __( 'API URL', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'https://youraccount.api-us1.com' ) ),
			self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return $this->server( 'url' ) . '/api/3';
	}

	protected function auth(): array {
		return array( 'Api-Token' => $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/users/me' ), 'user.email', 'user.username' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'lists', __( 'Lists', 'liberonda-forms' ), 'many', array( 'source' => 'lists', 'required' => true ) ),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::tag_names( 'tags' ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		switch ( $source ) {
			case 'lists':
				return self::options( self::at( $this->get( '/lists', array( 'limit' => 100 ) ), 'lists' ), 'id', 'name' );
			case 'tags':
				return self::options( self::at( $this->get( '/tags', array( 'limit' => 100 ) ), 'tags' ), 'tag', 'tag' );
		}
		return self::options( self::at( $this->get( '/fields', array( 'limit' => 100 ) ), 'fields' ), 'id', 'title' );
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$contact = array_filter(
			array(
				'email'     => $d->get( 'email' ),
				'firstName' => $first,
				'lastName'  => $last,
				'phone'     => $d->get( 'phone' ),
				'tags'      => $d->many( 'tags' ),
			)
		);
		foreach ( $d->custom() as $field => $value ) {
			$contact['fieldValues'][] = array(
				'field' => (string) $field,
				'value' => $value,
			);
		}
		$answer = $this->call( 'POST', '/contact/sync', array( 'json' => array( 'contact' => $contact ) ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$id = self::account( $answer['data'], 'contact.id' );
		foreach ( $d->many( 'lists' ) as $list ) {
			$added = $this->call(
				'POST',
				'/contactLists',
				array(
					'json' => array(
						'contactList' => array(
							'list'    => $list,
							'contact' => $id,
							'status'  => 1,
						),
					),
				)
			);
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}
		return true;
	}
}
