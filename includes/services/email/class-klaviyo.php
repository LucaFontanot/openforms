<?php
/**
 * Klaviyo.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Email;

use OpenForms\Services\Delivery;
use OpenForms\Services\Phone;
use OpenForms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Klaviyo.
 *
 * @internal
 */
class Klaviyo extends Service {

	const ID = 'klaviyo';

	public function about(): array {
		return array(
			'name'     => 'Klaviyo',
			'category' => 'email',
			'text'     => __( 'Adds profiles to a list with their consent, and your own properties.', 'openforms' ),
			'link'     => 'https://www.klaviyo.com/settings/account/api-keys',
			'steps'    => array(
				__( 'In Klaviyo open Settings, then API keys.', 'openforms' ),
				__( 'Create a private API key with full access to Lists, Profiles and Subscriptions, and read access to Accounts. Copy it here.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Private API key', 'openforms' ) ),
		);
	}

	protected function base(): string {
		return 'https://a.klaviyo.com/api';
	}

	protected function auth(): array {
		return array(
		'Authorization' => 'Klaviyo-API-Key ' . $this->key( 'api_key' ),
		'revision'      => '2026-10-15',
		'Accept'        => 'application/vnd.api+json',
		'Content-Type'  => 'application/vnd.api+json',
	);
	}

	public function test() {
		return self::account( $this->get( '/accounts' ), 'data.0.attributes.contact_information.organization_name', 'data.0.id' );
	}

	public function actions(): array {
		return array(
			'subscribe' => array(
				'label'  => __( 'Add or update a contact', 'openforms' ),
				'fields' => array(
					self::mailing_list(),
					self::email(),
					self::first(),
					self::last(),
					self::phone(),
					self::flag( 'consent', __( 'Subscribe to e-mail marketing', 'openforms' ), array( 'default' => true, 'help' => __( 'The list decides whether a confirmation e-mail is sent.', 'openforms' ) ) ),
				),
				'more'   => array( 'free' => true ),
			),
		);
	}

	public function choices( $source, array $values ) {
		$out  = array();
		$next = '/lists';
		// Ten lists on each page.
		for ( $page = 0; $next && $page < 20; $page++ ) {
			$data = $this->get( $next );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			foreach ( self::rows( self::at( $data, 'data' ), 'id' ) as $list ) {
				$out[] = array(
					'value' => $list['id'],
					'label' => self::account( $list, 'attributes.name', 'id' ),
				);
			}
			$next = self::account( $data, 'links.next' );
			// The key goes along: only to the service itself.
			$next = 0 === strpos( $next, $this->base() . '/' ) ? $next : '';
		}
		return $out;
	}

	public function send( Delivery $d ) {
		list( $first, $last ) = $d->names();
		$phone      = Phone::clean( $d->get( 'phone' ) );
		$attributes = array_filter(
			array(
				'email'        => $d->get( 'email' ),
				'first_name'   => $first,
				'last_name'    => $last,
				'phone_number' => '+' === substr( $phone, 0, 1 ) ? $phone : '',
				'properties'   => $d->custom(),
			)
		);
		$answer = $this->call(
			'POST',
			'/profile-import',
			array(
				'json' => array(
					'data' => array(
						'type'       => 'profile',
						'attributes' => $attributes,
					),
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$list = $d->get( 'list' );
		if ( ! $d->on( 'consent' ) ) {
			$body = array(
				'data' => array(
					array(
						'type' => 'profile',
						'id'   => self::account( $answer['data'], 'data.id' ),
					),
				),
			);
			return self::done( $this->call( 'POST', '/lists/' . rawurlencode( $list ) . '/relationships/profiles', array( 'json' => $body ) ) );
		}
		$profile = array(
			'type'       => 'profile',
			'attributes' => array(
				'email'         => $d->get( 'email' ),
				'subscriptions' => array( 'email' => array( 'marketing' => array( 'consent' => 'SUBSCRIBED' ) ) ),
			),
		);
		$body    = array(
			'data' => array(
				'type'          => 'profile-subscription-bulk-create-job',
				'attributes'    => array( 'profiles' => array( 'data' => array( $profile ) ) ),
				'relationships' => array(
					'list' => array(
						'data' => array(
							'type' => 'list',
							'id'   => $list,
						),
					),
				),
			),
		);
		return self::done( $this->call( 'POST', '/profile-subscription-bulk-create-jobs', array( 'json' => $body ) ) );
	}
}
