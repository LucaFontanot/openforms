<?php
/**
 * Salesforce.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Services\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Salesforce.
 *
 * @internal
 */
class Salesforce extends Service {

	const ID = 'salesforce';

	/**
	 * How the addresses of accounts end.
	 *
	 * Production, sandbox (.sandbox.my.), Developer Edition (.develop.my.) and the rest all end in my.salesforce.com:
	 * https://help.salesforce.com/s/articleView?id=xcloud.domain_name_url_formats.htm
	 * Government Cloud Plus - Defense uses salesforce.mil: https://www.salesforce.com/government/cloud/pricing/
	 * Salesforce on Alibaba Cloud: https://help.aliyun.com/en/sfoa/product-overview/differences-between-salesforce-crm-and-global-versions-on-alibaba-cloud-summer-26-summer-edition
	 */
	const HOSTS = array( 'salesforce.com', 'salesforce.mil', 'sfcrmproducts.cn' );

	public function about(): array {
		return array(
			'name'     => 'Salesforce',
			'category' => 'crm',
			'text'     => __( 'Creates or updates leads, contacts, cases or any other object through the API.', 'liberonda-forms' ),
			'link'     => 'https://login.salesforce.com/',
			'steps'    => array(
				__( 'In Salesforce open Setup, External Client App Manager, New External Client App. Under API switch on OAuth with the scope "Manage user data via APIs (api)" and the Client Credentials Flow.', 'liberonda-forms' ),
				__( 'In the policies of the app switch on the Client Credentials Flow and choose the user it acts as.', 'liberonda-forms' ),
				__( 'Copy the consumer key and the consumer secret here, and the address of your domain from Setup, My Domain.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'domain', __( 'My Domain address', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'https://example.my.salesforce.com', 'hosts' => self::HOSTS ) ),
			self::setting( 'client_id', __( 'Consumer key', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Consumer secret', 'liberonda-forms' ), 'client_secret' ),
		);
	}

	protected function base(): string {
		return $this->server( 'domain' );
	}

	/** Versions of the API are kept for years; this one has everything used here. */
	const VERSION = 'v62.0';

	protected function call( $method, $path, array $args = array() ) {
		$name  = 'liberonda_forms_salesforce_' . md5( $this->base() . $this->key( 'client_id' ) . $this->key( 'client_secret' ) );
		$token = Vault::open( get_transient( $name ) );
		if ( '' === $token ) {
			$answer = Http::send(
				'POST',
				$this->base() . '/services/oauth2/token',
				array(
					'form' => array(
						'grant_type'    => 'client_credentials',
						'client_id'     => $this->key( 'client_id' ),
						'client_secret' => $this->key( 'client_secret' ),
					),
				)
			);
			if ( is_wp_error( $answer ) ) {
				$data = (array) $answer->get_error_data();
				return isset( $data['http'] ) && 400 === $data['http'] ? new \WP_Error( 'liberonda_forms_service_auth', $answer->get_error_message(), $data ) : $answer;
			}
			$token = self::account( $answer['data'], 'access_token' );
			if ( '' === $token ) {
				return self::incomplete();
			}
			set_transient( $name, Vault::seal( $token ), 30 * MINUTE_IN_SECONDS );
		}
		$args['headers'] = array( 'Authorization' => 'Bearer ' . $token );
		$answer          = parent::call( $method, $path, $args );
		if ( is_wp_error( $answer ) && 'liberonda_forms_service_auth' === $answer->get_error_code() ) {
			// The session may have ended early; the next attempt asks for a new one.
			delete_transient( $name );
		}
		return $answer;
	}

	public function test() {
		return self::counted( $this->choices( 'objects', array() ) );
	}

	public function actions(): array {
		return array(
			'record' => array(
				'label'  => __( 'Create a record', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'object', __( 'Object', 'liberonda-forms' ), 'objects', array( 'required' => true, 'default' => 'Lead' ) ),
					self::value( 'match', __( 'Update when this is the same', 'liberonda-forms' ), 'pick', array( 'choices' => array( '' => __( 'Always create a new one', 'liberonda-forms' ), 'Email' => __( 'E-mail', 'liberonda-forms' ) ), 'default' => '' ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'object' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'objects' === $source ) {
			return self::options(
				self::at( $this->get( '/services/data/' . self::VERSION . '/sobjects' ), 'sobjects' ),
				'name',
				'label',
				static function ( $item ) {
					return empty( $item['createable'] ) || empty( $item['layoutable'] );
				}
			);
		}
		$object = preg_replace( '/\W/', '', isset( $values['object'] ) ? $values['object'] : 'Lead' );
		$fields = self::at( $this->get( '/services/data/' . self::VERSION . "/sobjects/$object/describe" ), 'fields' );
		$out    = array();
		foreach ( is_wp_error( $fields ) ? array() : self::rows( $fields, 'name', 'label' ) as $field ) {
			if ( ! empty( $field['createable'] ) ) {
				$out[] = array(
					'value'    => $field['name'],
					'label'    => $field['label'],
					'required' => empty( $field['nillable'] ) && empty( $field['defaultedOnCreate'] ),
				);
			}
		}
		return is_wp_error( $fields ) ? $fields : $out;
	}

	public function send( Delivery $d ) {
		$object = preg_replace( '/\W/', '', $d->get( 'object' ) );
		$record = $d->custom();
		if ( ! $record ) {
			return self::no( __( 'No field of Salesforce has been given a value yet.', 'liberonda-forms' ) );
		}
		$path = '/services/data/' . self::VERSION . '/sobjects/' . $object;
		if ( 'Email' === $d->get( 'match' ) && ! empty( $record['Email'] ) ) {
			$query = "SELECT Id FROM $object WHERE Email = '" . addcslashes( $record['Email'], "\\'" ) . "' ORDER BY LastModifiedDate DESC LIMIT 1";
			$found = $this->get( '/services/data/' . self::VERSION . '/query', array( 'q' => $query ) );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$id = self::account( $found, 'records.0.Id' );
			if ( $id ) {
				return self::done( $this->call( 'PATCH', $path . '/' . rawurlencode( $id ), array( 'json' => $record ) ) );
			}
		}
		return self::done( $this->call( 'POST', $path, array( 'json' => $record ) ) );
	}
}
