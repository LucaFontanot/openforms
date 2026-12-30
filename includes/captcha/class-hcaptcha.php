<?php
/**
 * hCaptcha.
 *
 * @package OpenForms
 */

namespace OpenForms\Captcha;

defined( 'ABSPATH' ) || exit;

/**
 * hCaptcha.
 *
 * @internal
 */
class Hcaptcha extends Provider {

	const ID = 'hcaptcha';

	const DRIVER = 'hcaptcha';

	const TEST_SECRETS = array( '0x0000000000000000000000000000000000000000' );

	public function about(): array {
		return array(
			'name'     => 'hCaptcha',
			'category' => 'spam',
			'text'     => __( 'A box that asks less about the visitor than the one of Google. Also invisible.', 'openforms' ),
			'link'     => 'https://dashboard.hcaptcha.com/sites',
			'steps'    => array(
				__( 'Add your website under Sites and copy its site key here.', 'openforms' ),
				__( 'Open your profile, Settings, generate a secret key and copy it here.', 'openforms' ),
			),
		);
	}

	protected function verify_url(): string {
		return 'https://api.hcaptcha.com/siteverify';
	}

	public function hidden_box( array $look ) {
		return 'invisible' === $look['size'];
	}
}
