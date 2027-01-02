<?php
/**
 * Keap.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Keap.
 *
 * @internal
 */
class Keap extends OAuth {

	const ID = 'keap';

	public function about(): array {
		return array(
			'name'     => 'Keap',
			'category' => 'crm',
			'text'     => __( 'Creates or updates contacts and gives them tags.', 'liberonda-forms' ),
			'link'     => 'https://keys.developer.keap.com/',
			'steps'    => array(
				__( 'Create an app on the developer portal of Keap.', 'liberonda-forms' ),
				__( 'As the redirect address of the app enter the address shown here.', 'liberonda-forms' ),
				__( 'Copy the client ID and the client secret here, save, then sign in below.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return self::app_keys();
	}

	protected function base(): string {
		return 'https://api.keap.com/crm/rest/v2';
	}

	protected function oauth(): array {
		return array(
			'authorize' => 'https://accounts.infusionsoft.com/app/oauth/authorize',
			'token'     => 'https://api.infusionsoft.com/token',
			'scope'     => 'full',
		);
	}

	public function test() {
		return self::account( $this->get( '/businessProfile' ), 'name', 'email' );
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
					self::value( 'tags', __( 'Tags', 'liberonda-forms' ), 'many', array( 'source' => 'tags' ) ),
					self::value( 'reason', __( 'Reason for the permission to write', 'liberonda-forms' ), 'text', array( 'default' => '{form:title}', 'help' => __( 'Keap marks the address as "may receive marketing" with this reason. Leave it empty to give no permission.', 'liberonda-forms' ) ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return 'tags' === $source
			? self::options( self::at( $this->get( '/tags', array( 'page_size' => 1000 ) ), 'tags' ), 'id', 'name' )
			: self::options( self::at( $this->get( '/contacts/model' ), 'custom_fields' ), 'id', 'label' );
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$email = array(
			'email' => $d->get( 'email' ),
			'field' => 'EMAIL1',
		);
		if ( $d->get( 'reason' ) ) {
			$email['opt_in_reason'] = $d->get( 'reason' );
		}
		$body = array_filter(
			array(
				'given_name'      => $first,
				'family_name'     => $last,
				'email_addresses' => array( $email ),
			)
		);
		if ( $d->get( 'phone' ) ) {
			$body['phone_numbers'][] = array(
				'number' => $d->get( 'phone' ),
				'field'  => 'PHONE1',
			);
		}
		if ( $d->get( 'company' ) ) {
			$body['company'] = array( 'company_name' => $d->get( 'company' ) );
		}
		foreach ( $d->custom() as $field => $value ) {
			$body['custom_fields'][] = array(
				'id'      => (string) $field,
				'content' => $value,
			);
		}
		$answer = $this->call(
			'POST',
			'/contacts',
			array(
				'json'  => $body,
				'query' => array( 'duplicate_option' => 'Email' ),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$id = self::account( $answer['data'], 'id' );
		foreach ( $d->many( 'tags' ) as $tag ) {
			$tagged = $this->call( 'POST', '/tags/' . rawurlencode( $tag ) . '/contacts:applyTags', array( 'json' => array( 'contact_ids' => array( $id ) ) ) );
			if ( is_wp_error( $tagged ) ) {
				return $tagged;
			}
		}
		return true;
	}
}
