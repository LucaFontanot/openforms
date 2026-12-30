<?php
/**
 * WhatsApp Cloud API.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Sms;

use OpenForms\Services\Delivery;
use OpenForms\Services\Phone;
use OpenForms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp Cloud API.
 *
 * @internal
 */
class Whatsapp extends Service {

	const ID = 'whatsapp';

	public function about(): array {
		return array(
			'name'     => 'WhatsApp Cloud API',
			'category' => 'sms',
			'text'     => __( 'Sends WhatsApp messages from your own number, straight through Meta.', 'openforms' ),
			'link'     => 'https://developers.facebook.com/apps/',
			'steps'    => array(
				__( 'On Meta for Developers create an app of the type Business and add WhatsApp to it.', 'openforms' ),
				__( 'Under WhatsApp, API Setup copy the phone number ID and the WhatsApp Business account ID here.', 'openforms' ),
				__( 'In the Meta Business settings create a system user with the right whatsapp_business_messaging and whatsapp_business_management, and generate a token that does not expire.', 'openforms' ),
				__( 'In WhatsApp Manager create a message template: without one WhatsApp does not let you write first.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'phone_id', __( 'Phone number ID', 'openforms' ), array( 'required' => true ) ),
			self::setting( 'account_id', __( 'WhatsApp Business account ID', 'openforms' ), array( 'required' => true ) ),
			self::secret( __( 'Access token', 'openforms' ), 'token' ),
		);
	}

	protected function base(): string {
		return 'https://graph.facebook.com/v26.0';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'token' ) );
	}

	public function test() {
		return self::account( $this->get( '/' . rawurlencode( trim( $this->key( 'phone_id' ) ) ), array( 'fields' => 'display_phone_number,verified_name' ) ), 'display_phone_number', 'verified_name' );
	}

	public function actions(): array {
		return array(
			'template' => array(
				'label'  => __( 'Send a template', 'openforms' ),
				'fields' => array(
					self::phone( array( 'required' => true, 'help' => __( 'An answer of the form, or a number of your own with its country prefix.', 'openforms' ) ) ),
					self::pick( 'template', __( 'Template', 'openforms' ), 'templates', array( 'required' => true ) ),
					self::value( 'variables', __( 'Values of the template', 'openforms' ), 'area', array( 'help' => __( 'One on each line: the first is {{1}}, the second {{2}}.', 'openforms' ) ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		$list = self::at(
			$this->get(
				'/' . rawurlencode( trim( $this->key( 'account_id' ) ) ) . '/message_templates',
				array(
					'fields' => 'name,language,status',
					'limit'  => 200,
				)
			),
			'data'
		);
		$out  = array();
		foreach ( is_wp_error( $list ) ? array() : self::rows( $list, 'name', 'language', 'status' ) as $item ) {
			if ( 'APPROVED' === $item['status'] ) {
				$out[] = array(
					'value' => $item['name'] . '|' . $item['language'],
					'label' => $item['name'] . ' (' . $item['language'] . ')',
				);
			}
		}
		return is_wp_error( $list ) ? $list : $out;
	}

	public function send( Delivery $d ) {
		$to = Phone::international( $d->get( 'phone' ) );
		$ok = is_wp_error( $to ) ? $to : Phone::allowed( $to );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		list( $name, $language ) = array_pad( explode( '|', $d->get( 'template' ), 2 ), 2, 'en_US' );
		$template = array(
			'name'     => $name,
			'language' => array( 'code' => $language ),
		);
		$values = array();
		if ( $d->lines( 'variables' ) ) {
			foreach ( $d->lines( 'variables' ) as $line ) {
				$values[] = array(
					'type' => 'text',
					// WhatsApp refuses a value that is empty or has several spaces in a row.
					'text' => '' === trim( $line ) ? '-' : preg_replace( '/\s+/u', ' ', trim( $line ) ),
				);
			}
			$template['components'] = array(
				array(
					'type'       => 'body',
					'parameters' => $values,
				),
			);
		}
		$body = array(
			'messaging_product' => 'whatsapp',
			'recipient_type'    => 'individual',
			'to'                => $to,
			'type'              => 'template',
			'template'          => $template,
		);
		return self::done( $this->call( 'POST', '/' . rawurlencode( trim( $this->key( 'phone_id' ) ) ) . '/messages', array( 'json' => $body ) ) );
	}
}
