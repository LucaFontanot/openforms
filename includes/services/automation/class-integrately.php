<?php
/**
 * Integrately.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

defined( 'ABSPATH' ) || exit;

/**
 * Integrately.
 *
 * @internal
 */
class Integrately extends Preset {

	const ID = 'integrately';

	public function about(): array {
		return array(
			'name'     => 'Integrately',
			'category' => 'automation',
			'text'     => __( 'Starts an automation of Integrately with each entry.', 'liberonda-forms' ),
			'link'     => 'https://app.integrately.com/',
			'steps'    => array(
				__( 'Create an automation that begins with "Webhook / API Integration".', 'liberonda-forms' ),
				__( 'Copy the address and paste it here.', 'liberonda-forms' ),
				__( 'Press the test button here so that the service sees an example, then choose what happens next.', 'liberonda-forms' ),
			),
		);
	}
}
