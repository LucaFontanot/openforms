<?php
/**
 * Zapier.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Automation;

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
			'text'     => __( 'Starts a Zap with each entry, and so reaches thousands of apps.', 'openforms' ),
			'link'     => 'https://zapier.com/app/zaps',
			'steps'    => array(
				__( 'Create a Zap and choose "Webhooks by Zapier" with the event "Catch Hook" as its trigger.', 'openforms' ),
				__( 'Copy the address it shows and paste it here.', 'openforms' ),
				__( 'Press the test button here so that the service sees an example, then choose what happens next.', 'openforms' ),
			),
		);
	}
}
