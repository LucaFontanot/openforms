<?php
/**
 * Constant Contact.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Constant Contact.
 *
 * @internal
 */
class Constant_Contact extends OAuth {

	const ID = 'constant-contact';

	public function about(): array {
		return array(
			'name'     => 'Constant Contact',
			'category' => 'email',
			'text'     => __( 'Adds contacts to lists, with custom fields.', 'liberonda-forms' ),
			'link'     => 'https://app.constantcontact.com/pages/dma/portal/',
			'steps'    => array(
				__( 'Open the developer portal of Constant Contact and choose New Application, with "Authorization Code Flow" and "Long Lived Refresh Tokens".', 'liberonda-forms' ),
				__( 'As the redirect address of the app enter the address shown here.', 'liberonda-forms' ),
				__( 'Copy the API key and generate a client secret, enter both here, save, then sign in below.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return self::app_keys( __( 'API key (client ID)', 'liberonda-forms' ) );
	}

	protected function base(): string {
		return 'https://api.cc.email/v3';
	}

	protected function oauth(): array {
		return array(
			'authorize' => 'https://authz.constantcontact.com/oauth2/default/v1/authorize',
			'token'     => 'https://authz.constantcontact.com/oauth2/default/v1/token',
			'scope'     => 'contact_data account_read offline_access',
			'basic'     => true,
		);
	}

	public function test() {
		return self::account( $this->get( '/account/summary' ), 'organization_name', 'contact_email' );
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
					self::company(),
					self::value( 'job', __( 'Job title', 'liberonda-forms' ) ),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return 'lists' === $source
			? self::options( self::at( $this->get( '/contact_lists', array( 'limit' => 1000 ) ), 'lists' ), 'list_id', 'name' )
			: self::options( self::at( $this->get( '/contact_custom_fields', array( 'limit' => 100 ) ), 'custom_fields' ), 'custom_field_id', 'label' );
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$body = array_filter(
			array(
				'email_address'    => $d->get( 'email' ),
				'first_name'       => $first,
				'last_name'        => $last,
				'phone_number'     => $d->get( 'phone' ),
				'company_name'     => $d->get( 'company' ),
				'job_title'        => $d->get( 'job' ),
				'list_memberships' => $d->many( 'lists' ),
			)
		);
		foreach ( $d->custom() as $field => $value ) {
			$body['custom_fields'][] = array(
				'custom_field_id' => (string) $field,
				'value'           => $value,
			);
		}
		return self::done( $this->call( 'POST', '/contacts/sign_up_form', array( 'json' => $body ) ) );
	}
}
