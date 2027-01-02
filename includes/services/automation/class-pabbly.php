<?php
/**
 * Pabbly Connect.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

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
			'text'     => __( 'Starts a workflow of Pabbly Connect with each entry.', 'liberonda-forms' ),
			'link'     => 'https://connect.pabbly.com/',
			'steps'    => array(
				__( 'Create a workflow and choose "Webhook by Pabbly" as its trigger.', 'liberonda-forms' ),
				__( 'Copy the address and paste it here.', 'liberonda-forms' ),
				__( 'Press the test button here so that the service sees an example, then choose what happens next.', 'liberonda-forms' ),
			),
		);
	}
}
