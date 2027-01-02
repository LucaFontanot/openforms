<?php
/**
 * Cloudflare Turnstile.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

defined( 'ABSPATH' ) || exit;

/**
 * Cloudflare Turnstile.
 *
 * @internal
 */
class Turnstile extends Provider {

	const ID = 'turnstile';

	const DRIVER = 'turnstile';

	/** As Cloudflare documents it. */
	const LONGEST = 2048;

	const TEST_SECRETS = array( '1x0000000000000000000000000000000AA', '2x0000000000000000000000000000000AA', '3x0000000000000000000000000000000AA' );

	public function about(): array {
		return array(
			'name'     => 'Cloudflare Turnstile',
			'category' => 'spam',
			'text'     => __( 'Checks the browser without puzzles. Your website does not need to be on Cloudflare.', 'liberonda-forms' ),
			'link'     => 'https://dash.cloudflare.com/?to=/:account/turnstile', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- a link for the owner.
			'steps'    => array(
				__( 'In the Cloudflare dashboard open Turnstile and choose Add widget.', 'liberonda-forms' ),
				__( 'Add the name of your website and choose the mode: managed, non-interactive or invisible.', 'liberonda-forms' ),
				__( 'Copy the site key and the secret key here.', 'liberonda-forms' ),
			),
		);
	}

	protected function verify_url(): string {
		return 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- asked by the server.
	}
}
