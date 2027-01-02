<?php
/**
 * Help Scout.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Support;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Services\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Help Scout.
 *
 * @internal
 */
class Helpscout extends Service {

	const ID = 'helpscout';

	public function about(): array {
		return array(
			'name'     => 'Help Scout',
			'category' => 'support',
			'text'     => __( 'Starts a conversation in the name of the visitor.', 'liberonda-forms' ),
			'link'     => 'https://secure.helpscout.net/',
			'steps'    => array(
				__( 'In Help Scout open your profile, My apps, and create an app. As redirect address you can enter the address of your website: it is not used.', 'liberonda-forms' ),
				__( 'Copy the App ID and the App secret here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'app_id', __( 'App ID', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'App secret', 'liberonda-forms' ), 'app_secret' ),
		);
	}

	protected function base(): string {
		return 'https://api.helpscout.net/v2';
	}

	protected function call( $method, $path, array $args = array() ) {
		$name  = 'liberonda_forms_helpscout_' . md5( $this->key( 'app_id' ) . $this->key( 'app_secret' ) );
		$token = Vault::open( get_transient( $name ) );
		if ( '' === $token ) {
			$answer = Http::send(
				'POST',
				$this->base() . '/oauth2/token',
				array(
					'form' => array(
						'grant_type'    => 'client_credentials',
						'client_id'     => trim( $this->key( 'app_id' ) ),
						'client_secret' => trim( $this->key( 'app_secret' ) ),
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
			set_transient( $name, Vault::seal( $token ), DAY_IN_SECONDS );
		}
		$args['headers'] = array( 'Authorization' => 'Bearer ' . $token );
		$answer          = parent::call( $method, $path, $args );
		if ( is_wp_error( $answer ) && 'liberonda_forms_service_auth' === $answer->get_error_code() ) {
			delete_transient( $name );
		}
		return $answer;
	}

	public function test() {
		return self::account( $this->get( '/users/me' ), 'email', 'firstName' );
	}

	public function actions(): array {
		return array(
			'conversation' => array(
				'label'  => __( 'Start a conversation', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'mailbox', __( 'Inbox', 'liberonda-forms' ), 'mailboxes', array( 'required' => true ) ),
					self::subject( __( 'Subject', 'liberonda-forms' ) ),
					self::message(),
					self::email(),
					self::whole_name(),
					self::tag_names(),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options( self::at( $this->get( '/mailboxes' ), '_embedded.mailboxes' ), 'id', 'name' );
	}

	public function send( Delivery $d ) {
		$parts    = array_pad( explode( ' ', $d->get( 'name' ), 2 ), 2, '' );
		$customer = array_filter(
			array(
				'email'     => $d->get( 'email' ),
				'firstName' => Entries::cut( $parts[0], 40 ),
				'lastName'  => Entries::cut( $parts[1], 40 ),
			)
		);
		$body     = array(
			'subject'   => $d->get( 'subject' ),
			'customer'  => $customer,
			'mailboxId' => (int) $d->get( 'mailbox' ),
			'type'      => 'email',
			'status'    => 'active',
			'tags'      => $d->many( 'tags' ),
			'threads'   => array(
				array(
					'type'     => 'customer',
					'customer' => array( 'email' => $d->get( 'email' ) ),
					'text'     => nl2br( esc_html( $d->get( 'message' ) ) ),
				),
			),
		);
		return self::done( $this->call( 'POST', '/conversations', array( 'json' => $body ) ) );
	}
}
