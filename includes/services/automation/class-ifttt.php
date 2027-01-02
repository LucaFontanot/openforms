<?php
/**
 * IFTTT.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

use Liberonda\Forms\Services\Delivery;

defined( 'ABSPATH' ) || exit;

/**
 * IFTTT.
 *
 * @internal
 */
class Ifttt extends Preset {

	const ID = 'ifttt';

	public function about(): array {
		return array(
			'name'     => 'IFTTT',
			'category' => 'automation',
			'text'     => __( 'Starts an applet of IFTTT with each entry.', 'liberonda-forms' ),
			'link'     => 'https://ifttt.com/maker_webhooks/settings',
			'steps'    => array(
				__( 'Create an applet that begins with Webhooks. "Receive a web request with a JSON payload" gets every answer; "Receive a web request" only gets three values.', 'liberonda-forms' ),
				__( 'The address is https://maker.ifttt.com/trigger/EVENT/json/with/key/KEY, or without /json for three values. Put in the name of your event and the key from the settings of Webhooks.', 'liberonda-forms' ),
			),
		);
	}

	public function send( Delivery $d ) {
		$url = $this->address( $d );
		if ( is_wp_error( $url ) || strpos( $url, '/json/' ) ) {
			return is_wp_error( $url ) ? $url : parent::send( $d );
		}
		// Without /json an applet only knows value1, value2 and value3.
		$values = array_slice( array_values( 'fields' === $d->get( 'content' ) ? $d->custom() : wp_list_pluck( $d->answers(), 'text' ) ), 0, 3 );
		$body   = array();
		foreach ( $values as $i => $value ) {
			$body[ 'value' . ( $i + 1 ) ] = $value;
		}
		return self::done( $this->request( 'POST', $url, (string) wp_json_encode( (object) $body ), 'application/json; charset=utf-8' ) );
	}
}
