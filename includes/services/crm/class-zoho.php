<?php
/**
 * Zoho CRM.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Zoho CRM.
 *
 * @internal
 */
class Zoho extends OAuth {

	const ID = 'zoho';

	public function about(): array {
		return array(
			'name'     => 'Zoho CRM',
			'category' => 'crm',
			'text'     => __( 'Creates or updates leads, contacts or records of any module.', 'liberonda-forms' ),
			'link'     => 'https://api-console.zoho.com/',
			'steps'    => array(
				__( 'Open the API console of Zoho and add a client of the type "Server-based Applications".', 'liberonda-forms' ),
				__( 'As the authorized redirect address enter the address shown here.', 'liberonda-forms' ),
				__( 'Copy the client ID and the client secret, choose where your account lives, save, then sign in below.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array_merge( array( self::setting( 'region', __( 'Data centre', 'liberonda-forms' ), array( 'type' => 'select', 'choices' => array( 'com' => 'zoho.com', 'eu' => 'zoho.eu', 'in' => 'zoho.in', 'com.au' => 'zoho.com.au', 'jp' => 'zoho.jp', 'sa' => 'zoho.sa' ), 'default' => 'com' ) ) ), self::app_keys() );
	}

	protected function base(): string {
		return ( $this->state( 'domain' ) ? $this->state( 'domain' ) : 'https://www.zohoapis.' . $this->key( 'region' ) ) . '/crm/v8';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Zoho-oauthtoken ' . $this->access() );
	}

	protected function oauth(): array {
		$accounts = 'https://accounts.zoho.' . $this->key( 'region' ) . '/oauth/v2/';
		return array(
			'authorize' => $accounts . 'auth',
			'token'     => $accounts . 'token',
			'scope'     => 'ZohoCRM.modules.ALL,ZohoCRM.settings.READ,ZohoCRM.org.READ',
			'extra'     => array(
				'access_type' => 'offline',
				'prompt'      => 'consent',
			),
		);
	}

	protected function signed_in( array $answer, array $query ) {
		// Only an address of Zoho: it receives the token from now on.
		$domain = isset( $answer['api_domain'] ) ? (string) $answer['api_domain'] : '';
		$this->remember( array( 'domain' => preg_match( '~^https://www\.zohoapis\.[a-z.]{2,6}$~D', $domain ) ? $domain : null ) );
	}

	public function test() {
		return self::account( $this->get( '/org' ), 'org.0.company_name' );
	}

	public function actions(): array {
		return array(
			'record' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'module', __( 'Module', 'liberonda-forms' ), 'modules', array( 'required' => true, 'default' => 'Leads' ) ),
					self::flag( 'workflows', __( 'Start the workflows of Zoho', 'liberonda-forms' ), array( 'default' => true ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'module' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'modules' === $source ) {
			return self::options(
				self::at( $this->get( '/settings/modules' ), 'modules' ),
				'api_name',
				'plural_label',
				static function ( $item ) {
					return empty( $item['creatable'] ) || empty( $item['api_supported'] );
				}
			);
		}
		$fields = self::at( $this->get( '/settings/fields', array( 'module' => isset( $values['module'] ) ? $values['module'] : 'Leads' ) ), 'fields' );
		$out    = array();
		foreach ( is_wp_error( $fields ) ? array() : self::rows( $fields, 'api_name', 'field_label' ) as $field ) {
			if ( empty( $field['read_only'] ) && empty( $field['field_read_only'] ) ) {
				$out[] = array(
					'value'    => $field['api_name'],
					'label'    => $field['field_label'],
					'required' => ! empty( $field['system_mandatory'] ),
				);
			}
		}
		return is_wp_error( $fields ) ? $fields : $out;
	}

	public function send( Delivery $d ) {
		$record = $d->custom();
		if ( ! $record ) {
			return self::no( __( 'No field of Zoho has been given a value yet.', 'liberonda-forms' ) );
		}
		$body = array( 'data' => array( $record ) );
		if ( ! $d->on( 'workflows' ) ) {
			$body['trigger'] = array();
		}
		$answer = $this->call( 'POST', '/' . rawurlencode( $d->get( 'module' ) ) . '/upsert', array( 'json' => $body ) );
		if ( ! is_wp_error( $answer ) && 'error' === self::account( $answer['data'], 'data.0.status' ) ) {
			return self::no( self::account( $answer['data'], 'data.0.message' ) . ' ' . wp_json_encode( self::at( $answer['data'], 'data.0.details' ) ) );
		}
		return self::done( $answer );
	}
}
