<?php
/**
 * Zapier.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

defined( 'ABSPATH' ) || exit;

/**
 * Zapier.
 *
 * @internal
 */
class Zapier extends Preset {

	const ID = 'zapier';

	public function about(): array {
		return array(
			'name'     => 'Zapier',
			'category' => 'automation',
			'text'     => __( 'Starts a Zap with each entry, and so reaches thousands of apps.', 'liberonda-forms' ),
			'link'     => 'https://zapier.com/app/zaps',
			'steps'    => array(
				__( 'Create a Zap and choose "Webhooks by Zapier" with the event "Catch Hook" as its trigger.', 'liberonda-forms' ),
				__( 'Copy the address it shows and paste it here.', 'liberonda-forms' ),
				__( 'Press the test button here so that the service sees an example, then choose what happens next.', 'liberonda-forms' ),
			),
		);
	}
}
