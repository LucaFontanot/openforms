<?php
/**
 * Drip.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Email;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Drip.
 *
 * @internal
 */
class Drip extends Service {

	const ID = 'drip';

	public function about(): array {
		return array(
			'name'     => 'Drip',
			'category' => 'email',
			'text'     => __( 'Creates or updates subscribers, with tags and custom fields.', 'liberonda-forms' ),
			'link'     => 'https://www.getdrip.com/user/edit',
			'steps'    => array(
				__( 'In Drip open your user settings: the API token is at the bottom of the page.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( $this->key( 'api_key' ) ) );
	}

	public function test() {
		return self::account( $this->get( 'https://api.getdrip.com/v2/accounts' ), 'accounts.0.name', 'accounts.0.id' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'account', __( 'Account', 'liberonda-forms' ), 'accounts', array( 'required' => true ) ),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::tag_names(),
					self::pick( 'campaign', __( 'E-mail series', 'liberonda-forms' ), 'campaigns', array( 'needs' => array( 'account' ) ) ),
					self::flag( 'double', __( 'Ask the person to confirm by e-mail (double opt-in)', 'liberonda-forms' ), array( 'help' => __( 'Only for an e-mail series.', 'liberonda-forms' ) ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'account' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'accounts' === $source ) {
			return self::options( self::at( $this->get( 'https://api.getdrip.com/v2/accounts' ), 'accounts' ), 'id', 'name' );
		}
		if ( empty( $values['account'] ) ) {
			return array();
		}
		$base = 'https://api.getdrip.com/v2/' . rawurlencode( $values['account'] );
		if ( 'campaigns' === $source ) {
			return self::options( self::at( $this->get( $base . '/campaigns' ), 'campaigns' ), 'id', 'name' );
		}
		$names = self::at( $this->get( $base . '/custom_field_identifiers' ), 'custom_field_identifiers' );
		$out   = array();
		foreach ( is_wp_error( $names ) ? array() : $names as $name ) {
			$out[] = array(
				'value' => $name,
				'label' => $name,
			);
		}
		return is_wp_error( $names ) ? $names : $out;
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$base   = 'https://api.getdrip.com/v2/' . rawurlencode( $d->get( 'account' ) );
		$person = array_filter(
			array(
				'email'         => $d->get( 'email' ),
				'first_name'    => $first,
				'last_name'     => $last,
				'phone'         => $d->get( 'phone' ),
				'tags'          => $d->many( 'tags' ),
				'custom_fields' => $d->custom(),
			)
		);
		$answer = $this->call( 'POST', $base . '/subscribers', array( 'json' => array( 'subscribers' => array( $person ) ) ) );
		if ( is_wp_error( $answer ) || '' === $d->get( 'campaign' ) ) {
			return self::done( $answer );
		}
		$join = array(
			'email'        => $d->get( 'email' ),
			'double_optin' => $d->on( 'double' ),
		);
		return self::done( $this->call( 'POST', $base . '/campaigns/' . rawurlencode( $d->get( 'campaign' ) ) . '/subscribers', array( 'json' => array( 'subscribers' => array( $join ) ) ) ) );
	}
}
