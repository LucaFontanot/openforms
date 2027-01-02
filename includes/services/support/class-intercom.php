<?php
/**
 * Intercom.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Support;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Phone;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Intercom.
 *
 * @internal
 */
class Intercom extends Service {

	const ID = 'intercom';

	public function about(): array {
		return array(
			'name'     => 'Intercom',
			'category' => 'support',
			'text'     => __( 'Creates or updates the person and starts a conversation.', 'liberonda-forms' ),
			'link'     => 'https://app.intercom.com/a/apps/_/developer-hub',
			'steps'    => array(
				__( 'In the Developer Hub of Intercom create an app for your workspace.', 'liberonda-forms' ),
				__( 'Under Authentication copy the access token here, and choose where your workspace is kept.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Access token', 'liberonda-forms' ) ),
			self::setting( 'region', __( 'Region', 'liberonda-forms' ), array( 'type' => 'select', 'choices' => array( 'us' => __( 'United States', 'liberonda-forms' ), 'eu' => __( 'Europe', 'liberonda-forms' ), 'au' => __( 'Australia', 'liberonda-forms' ) ), 'default' => 'us' ) ),
		);
	}

	protected function base(): string {
		return 'us' === $this->key( 'region' ) || ! $this->key( 'region' ) ? 'https://api.intercom.io' : 'https://api.' . $this->key( 'region' ) . '.intercom.io';
	}

	protected function auth(): array {
		return array(
		'Authorization'    => 'Bearer ' . $this->key( 'api_key' ),
		'Intercom-Version' => '2.11',
	);
	}

	public function test() {
		return self::account( $this->get( '/me' ), 'app.name', 'name' );
	}

	public function actions(): array {
		return array(
			'conversation' => array(
				'label'  => __( 'Start a conversation', 'liberonda-forms' ),
				'fields' => array(
					self::message(),
					self::email(),
					self::whole_name(),
					self::phone(),
				),
				'more'   => array( 'source' => 'fields' ),
			),
			'contact' => array(
				'label'  => __( 'Only add or update the person', 'liberonda-forms' ),
				'fields' => array(
					self::email(),
					self::whole_name(),
					self::phone(),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options(
			self::at( $this->get( '/data_attributes', array( 'model' => 'contact' ) ), 'data' ),
			'name',
			'label',
			static function ( $item ) {
				return empty( $item['custom'] ) || empty( $item['api_writable'] );
			}
		);
	}

	public function send( Delivery $d ) {
		$email = $d->get( 'email' );
		$found = $this->call(
			'POST',
			'/contacts/search',
			array(
				'json' => array(
					'query' => array(
						'field'    => 'email',
						'operator' => '=',
						'value'    => $email,
					),
				),
			)
		);
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$id      = self::account( $found['data'], 'data.0.id' );
		$role    = self::account( $found['data'], 'data.0.role' );
		$phone   = Phone::clean( $d->get( 'phone' ) );
		$contact = array_filter(
			array(
				'email'             => $email,
				'name'              => $d->get( 'name' ),
				'phone'             => '+' === substr( $phone, 0, 1 ) ? $phone : '',
				'custom_attributes' => $d->custom(),
			)
		);
		if ( ! $id ) {
			$contact['role'] = 'lead';
		}
		$answer = $this->call( $id ? 'PUT' : 'POST', '/contacts' . ( $id ? '/' . rawurlencode( $id ) : '' ), array( 'json' => $contact ) );
		if ( is_wp_error( $answer ) || 'contact' === $d->feed['action'] ) {
			return self::done( $answer );
		}
		$body = array(
			'from' => array(
				'type' => $id && 'user' === $role ? 'user' : 'lead',
				'id'   => self::account( $answer['data'], 'id' ),
			),
			'body' => $d->get( 'message' ),
		);
		return self::done( $this->call( 'POST', '/conversations', array( 'json' => $body ) ) );
	}
}
