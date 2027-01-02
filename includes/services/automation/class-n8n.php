<?php
/**
 * n8n.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

defined( 'ABSPATH' ) || exit;

/**
 * n8n.
 *
 * @internal
 */
class N8n extends Preset {

	const ID = 'n8n';

	public function about(): array {
		return array(
			'name'     => 'n8n',
			'category' => 'automation',
			'text'     => __( 'Starts a workflow of n8n, in the cloud or on a server of yours.', 'liberonda-forms' ),
			'link'     => 'https://app.n8n.cloud/',
			'steps'    => array(
				__( 'Begin the workflow with the node "Webhook", with the method POST.', 'liberonda-forms' ),
				__( 'Publish the workflow, then copy the production address and paste it here. The test address only works while the editor is listening.', 'liberonda-forms' ),
				__( 'An n8n on this server or in a private network needs the filter liberonda_forms_allow_private_hosts.', 'liberonda-forms' ),
			),
		);
	}

	/** One of your own network may speak plain http. */
	protected function checked( $url ) {
		return Webhook::checked( $url );
	}
}
