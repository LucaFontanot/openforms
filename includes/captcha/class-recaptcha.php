<?php
/**
 * reCAPTCHA v2 checkbox.
 *
 * @package OpenForms
 */

namespace OpenForms\Captcha;

defined( 'ABSPATH' ) || exit;

/**
 * reCAPTCHA v2 checkbox.
 *
 * @internal
 */
class Recaptcha extends Provider {

	const ID = 'recaptcha';

	const DRIVER = 'recaptcha';

	const TEST_SECRETS = array( '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe' );

	public function about(): array {
		return array(
			'name'     => 'reCAPTCHA v2 checkbox',
			'category' => 'spam',
			'text'     => __( 'The box "I am not a robot" of Google.', 'openforms' ),
			'link'     => 'https://www.google.com/recaptcha/admin/create',
			'steps'    => array(
				__( 'Register your website and choose Challenge (v2), "I am not a robot" checkbox.', 'openforms' ),
				__( 'Add the name of your website and copy both keys here.', 'openforms' ),
				__( 'Google receives the address of the visitor, sets cookies and looks at how the page is used. In Europe ask for consent: choose "After consent" under Loading.', 'openforms' ),
			),
		);
	}

	protected function verify_url(): string {
		return 'https://www.google.com/recaptcha/api/siteverify';
	}
}
