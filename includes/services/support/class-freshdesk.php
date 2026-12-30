<?php
/**
 * Freshdesk.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Support;

use OpenForms\Services\Delivery;
use OpenForms\Services\Http;
use OpenForms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Freshdesk.
 *
 * @internal
 */
class Freshdesk extends Service {

	const ID = 'freshdesk';

	/**
	 * How the addresses of accounts end.
	 *
	 * https://developers.freshdesk.com/api/: "only via Freshdesk domains and not via custom CNAMEs".
	 */
	const HOSTS = array( 'freshdesk.com' );

	public function about(): array {
		return array(
			'name'     => 'Freshdesk',
			'category' => 'support',
			'text'     => __( 'Opens a ticket in the name of the visitor.', 'openforms' ),
			'link'     => 'https://www.freshworks.com/freshdesk/login/',
			'steps'    => array(
				__( 'In Freshdesk open your profile picture, Profile settings: the API key is on the right.', 'openforms' ),
				__( 'Copy it here, with the address of your account.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'domain', __( 'Address of the account', 'openforms' ), array( 'required' => true, 'placeholder' => 'example.freshdesk.com', 'hosts' => self::HOSTS ) ),
			self::secret( __( 'API key', 'openforms' ) ),
		);
	}

	protected function base(): string {
		return $this->server( 'domain' ) . '/api/v2';
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( $this->key( 'api_key' ), 'X' ) );
	}

	public function test() {
		return self::account( $this->get( '/agents/me' ), 'contact.name', 'contact.email' );
	}

	public function actions(): array {
		return array(
			'ticket' => array(
				'label'  => __( 'Open a ticket', 'openforms' ),
				'fields' => array(
					self::subject( __( 'Subject', 'openforms' ) ),
					self::message(),
					self::email(),
					self::whole_name(),
					self::phone(),
					self::value( 'priority', __( 'Priority', 'openforms' ), 'pick', array( 'choices' => array( '1' => __( 'Low', 'openforms' ), '2' => _x( 'Medium', 'priority or quality', 'openforms' ), '3' => __( 'High', 'openforms' ), '4' => __( 'Urgent', 'openforms' ) ), 'default' => '1' ) ),
					self::tag_names(),
				),
				'more'   => array( 'source' => 'fields' ),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options(
			$this->get( '/ticket_fields' ),
			'name',
			'label',
			static function ( $field ) {
				return ! empty( $field['default'] );
			}
		);
	}

	public function send( Delivery $d ) {
		$ticket = array_filter(
			array(
				'subject'       => $d->get( 'subject' ),
				// This field takes HTML.
				'description'   => nl2br( esc_html( $d->get( 'message' ) ) ),
				'email'         => $d->get( 'email' ),
				'name'          => $d->get( 'name' ),
				'phone'         => $d->get( 'phone' ),
				'priority'      => (int) $d->get( 'priority' ),
				'status'        => 2,
				// 2 is "portal", as for the forms of Freshdesk.
				'source'        => 2,
				'tags'          => $d->many( 'tags' ),
				'custom_fields' => $d->custom(),
			)
		);
		return self::done( $this->call( 'POST', '/tickets', array( 'json' => $ticket ) ) );
	}
}
