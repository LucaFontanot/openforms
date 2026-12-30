<?php
/**
 * Pabbly Connect.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Automation;

defined( 'ABSPATH' ) || exit;

/**
 * Pabbly Connect.
 *
 * @internal
 */
class Pabbly extends Preset {

	const ID = 'pabbly';

	public function about(): array {
		return array(
			'name'     => 'Pabbly Connect',
			'category' => 'automation',
			'text'     => __( 'Starts a workflow of Pabbly Connect with each entry.', 'openforms' ),
			'link'     => 'https://connect.pabbly.com/',
			'steps'    => array(
				__( 'Create a workflow and choose "Webhook by Pabbly" as its trigger.', 'openforms' ),
				__( 'Copy the address and paste it here.', 'openforms' ),
				__( 'Press the test button here so that the service sees an example, then choose what happens next.', 'openforms' ),
			),
		);
	}
}
