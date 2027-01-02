<?php
/**
 * Zendesk.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Support;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Zendesk.
 *
 * @internal
 */
class Zendesk extends Service {

	const ID = 'zendesk';

	/**
	 * How the addresses of accounts end.
	 *
	 * https://developer.zendesk.com/api-reference/introduction/requests/: {subdomain}.zendesk.com. A name of one's own
	 * is for the help centre only: https://support.zendesk.com/hc/en-us/articles/4408838571930
	 */
	const HOSTS = array( 'zendesk.com' );

	public function about(): array {
		return array(
			'name'     => 'Zendesk',
			'category' => 'support',
			'text'     => __( 'Opens a ticket in the name of the visitor.', 'liberonda-forms' ),
			'link'     => 'https://www.zendesk.com/login/',
			'steps'    => array(
				__( 'In the Zendesk Admin Center open Apps and integrations, API tokens, and add a token.', 'liberonda-forms' ),
				__( 'Copy the token here, with the address of your account and the e-mail address of an agent.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'domain', __( 'Address of the account', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'example.zendesk.com', 'hosts' => self::HOSTS ) ),
			self::setting( 'user', __( 'E-mail address of an agent', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return $this->server( 'domain' ) . '/api/v2';
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( trim( $this->key( 'user' ) ) . '/token', $this->key( 'api_key' ) ) );
	}

	public function test() {
		return self::account( $this->get( '/users/me.json' ), 'user.name', 'user.email' );
	}

	public function actions(): array {
		return array(
			'ticket' => array(
				'label'  => __( 'Open a ticket', 'liberonda-forms' ),
				'fields' => array(
					self::subject( __( 'Subject', 'liberonda-forms' ) ),
					self::message(),
					self::email(),
					self::whole_name(),
					self::pick( 'group', __( 'Group', 'liberonda-forms' ), 'groups' ),
					self::value( 'priority', __( 'Priority', 'liberonda-forms' ), 'pick', array( 'choices' => array( '' => __( 'Leave it to Zendesk', 'liberonda-forms' ), 'low' => __( 'Low', 'liberonda-forms' ), 'normal' => __( 'Normal', 'liberonda-forms' ), 'high' => __( 'High', 'liberonda-forms' ), 'urgent' => __( 'Urgent', 'liberonda-forms' ) ), 'default' => '' ) ),
					self::tag_names(),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'groups' === $source ) {
			return self::options( self::at( $this->get( '/groups.json', array( 'per_page' => 100 ) ), 'groups' ), 'id', 'name' );
		}
		return self::options(
			self::at( $this->get( '/ticket_fields.json' ), 'ticket_fields' ),
			'id',
			'title',
			static function ( $field ) {
				// Fields of Zendesk itself have their own place in a ticket.
				return empty( $field['active'] ) || empty( $field['removable'] );
			}
		);
	}

	public function send( Delivery $d ) {
		$email  = $d->get( 'email' );
		$ticket = array_filter(
			array(
				'subject'   => $d->get( 'subject' ),
				'comment'   => array( 'body' => $d->get( 'message' ) ),
				'requester' => array(
					// Zendesk wants a name for a new person.
					'name'  => '' !== $d->get( 'name' ) ? $d->get( 'name' ) : $email,
					'email' => $email,
				),
				'group_id'  => (int) $d->get( 'group' ),
				'priority'  => $d->get( 'priority' ),
				'tags'      => str_replace( ' ', '_', $d->many( 'tags' ) ),
			)
		);
		foreach ( $d->custom() as $id => $value ) {
			$ticket['custom_fields'][] = array(
				'id'    => (int) $id,
				'value' => $value,
			);
		}
		return self::done(
			$this->call(
				'POST',
				'/tickets.json',
				array(
					'json'    => array( 'ticket' => $ticket ),
					'headers' => array( 'Idempotency-Key' => $d->once() ),
				)
			)
		);
	}
}
