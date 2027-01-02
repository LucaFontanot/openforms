<?php
/**
 * reCAPTCHA v3.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

defined( 'ABSPATH' ) || exit;

/**
 * reCAPTCHA v3.
 *
 * @internal
 */
class Recaptcha_V3 extends Provider {

	const ID = 'recaptcha-v3';

	const DRIVER = 'score';

	const HIDDEN = true;

	const SCORED = true;

	const LOOKS = array( 'position', 'language', 'score' );

	public function about(): array {
		return array(
			'name'     => 'reCAPTCHA v3',
			'category' => 'spam',
			'text'     => __( 'Never asks anything: Google gives each visitor a score, and you choose how strict the form is.', 'liberonda-forms' ),
			'link'     => 'https://www.google.com/recaptcha/admin/create',
			'steps'    => array(
				__( 'Register your website and choose Score based (v3).', 'liberonda-forms' ),
				__( 'Add the name of your website and copy both keys here.', 'liberonda-forms' ),
				__( 'Entries under the threshold of the form wait in quarantine: none is lost.', 'liberonda-forms' ),
				__( 'Google receives the address of the visitor, sets cookies and looks at how the page is used. In Europe ask for consent: choose "After consent" under Loading.', 'liberonda-forms' ),
			),
		);
	}

	protected function verify_url(): string {
		return 'https://www.google.com/recaptcha/api/siteverify';
	}
}
