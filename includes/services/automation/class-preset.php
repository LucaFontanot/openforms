<?php
/**
 * A webhook of a service that is known.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

use Liberonda\Forms\Services\Delivery;

defined( 'ABSPATH' ) || exit;

/**
 * A webhook of a service that is known.
 *
 * @internal
 */
abstract class Preset extends Webhook {

	protected function more_keys() {
		return array();
	}

	public function actions(): array {
		return array(
			'send' => array(
				'label'  => __( 'Start an automation', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'channel', __( 'Address', 'liberonda-forms' ), 'channels', array( 'required' => true ) ),
					self::content(),
				),
				'more'   => array(
					'free' => true,
					'help' => __( 'Used when the content is "Only the values below".', 'liberonda-forms' ),
					'when' => array( 'content' => 'fields' ),
				),
			),
		);
	}

	/**
	 * Any public address: these services give out addresses on more hosts than their pages name, and
	 * some let a customer use a host of his own. Http keeps private networks out.
	 */
	protected function checked( $url ) {
		return preg_match( '~^https://[^/]~i', $url ) ? $url : self::no( __( 'Paste the whole address, starting with https://', 'liberonda-forms' ) );
	}

	public function send( Delivery $d ) {
		$url = $this->address( $d );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$body = (string) wp_json_encode( static::data( $d ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return self::done( $this->request( 'POST', $url, $body, 'application/json; charset=utf-8', array( 'X-Liberonda-Forms-Delivery' => $d->once() ) ) );
	}
}
