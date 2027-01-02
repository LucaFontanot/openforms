<?php
/**
 * Make.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

defined( 'ABSPATH' ) || exit;

/**
 * Make.
 *
 * @internal
 */
class Make extends Preset {

	const ID = 'make';

	public function about(): array {
		return array(
			'name'     => 'Make',
			'category' => 'automation',
			'text'     => __( 'Starts a scenario of Make with each entry.', 'liberonda-forms' ),
			'link'     => 'https://www.make.com/en/login',
			'steps'    => array(
				__( 'Create a scenario that begins with the module "Webhooks: Custom webhook" and add a webhook.', 'liberonda-forms' ),
				__( 'Copy its address and paste it here.', 'liberonda-forms' ),
				__( 'Press the test button here so that the service sees an example, then choose what happens next.', 'liberonda-forms' ),
			),
		);
	}
}
