<?php
/**
 * Salesforce Web-to-Lead.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Crm;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Salesforce Web-to-Lead.
 *
 * @internal
 */
class Web_To_Lead extends Service {

	const ID = 'web-to-lead';

	public function about(): array {
		return array(
			'name'     => 'Salesforce Web-to-Lead',
			'category' => 'crm',
			'text'     => __( 'Creates leads in Salesforce without a key: only the number of your organisation is needed.', 'liberonda-forms' ),
			'link'     => 'https://login.salesforce.com/',
			'steps'    => array(
				__( 'In Salesforce open Setup and search for Web-to-Lead. Switch it on.', 'liberonda-forms' ),
				__( 'Search for Company Information in Setup and copy the "Salesforce.com Organization ID" here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'oid', __( 'Organization ID', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => '00D...' ) ),
		);
	}

	public function test() {
		return preg_match( '/^00D[A-Za-z0-9]{12}([A-Za-z0-9]{3})?$/D', trim( $this->key( 'oid' ) ) )
			? __( 'The number is well formed. Salesforce answers nothing here: send a test from a form and look for the lead.', 'liberonda-forms' )
			: self::no( __( 'An organization ID starts with 00D and has 15 or 18 letters and numbers.', 'liberonda-forms' ) );
	}

	public function actions(): array {
		return array(
			'lead' => array(
				'label'  => __( 'Create a lead', 'liberonda-forms' ),
				'fields' => array(
					self::last( array( 'required' => true ) ),
					self::value( 'company', __( 'Company', 'liberonda-forms' ), 'text', array( 'required' => true, 'guess' => 'company', 'help' => __( 'Salesforce refuses a lead without a company.', 'liberonda-forms' ) ) ),
					self::first(),
					self::email(),
					self::phone(),
					self::value( 'source', __( 'Lead source', 'liberonda-forms' ), 'text', array( 'default' => 'Web' ) ),
					self::message( __( 'Description', 'liberonda-forms' ), array( 'required' => false ) ),
				),
				'more'   => array( 'free' => true, 'help' => __( 'For a custom field write its number, such as 00N..., from the HTML that Salesforce makes under Web-to-Lead.', 'liberonda-forms' ) ),
			),
		);
	}

	public function send( Delivery $d ) {
		$body   = array_filter(
			array(
				'oid'         => trim( $this->key( 'oid' ) ),
				'retURL'      => home_url( '/' ),
				'first_name'  => $d->get( 'first' ),
				'last_name'   => $d->get( 'last' ),
				'company'     => $d->get( 'company' ),
				'email'       => $d->get( 'email' ),
				'phone'       => $d->get( 'phone' ),
				'lead_source' => $d->get( 'source' ),
				'description' => $d->get( 'message' ),
			)
		) + $d->custom();
		$answer = $this->call( 'POST', 'https://webto.salesforce.com/servlet/servlet.WebToLead?encoding=UTF-8', array( 'form' => $body ) );
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			// It answers a good lead by sending the browser to retURL.
			return isset( $data['http'] ) && in_array( $data['http'], array( 302, 303 ), true ) ? true : $answer;
		}
		return true;
	}
}
