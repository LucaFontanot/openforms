<?php
/**
 * reCAPTCHA v2 invisible.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

defined( 'ABSPATH' ) || exit;

/**
 * reCAPTCHA v2 invisible.
 *
 * @internal
 */
class Recaptcha_Invisible extends Provider {

	const ID = 'recaptcha-invisible';

	const DRIVER = 'recaptcha';

	const HIDDEN = true;

	const TEST_SECRETS = array( '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe' );

	const LOOKS = array( 'theme', 'position', 'language' );

	public function about(): array {
		return array(
			'name'     => 'reCAPTCHA v2 invisible',
			'category' => 'spam',
			'text'     => __( 'Only shows pictures to visitors that look suspicious to Google.', 'liberonda-forms' ),
			'link'     => 'https://www.google.com/recaptcha/admin/create',
			'steps'    => array(
				__( 'Register your website and choose Challenge (v2), Invisible reCAPTCHA badge.', 'liberonda-forms' ),
				__( 'Add the name of your website and copy both keys here.', 'liberonda-forms' ),
				__( 'Google receives the address of the visitor, sets cookies and looks at how the page is used. In Europe ask for consent: choose "After consent" under Loading.', 'liberonda-forms' ),
			),
		);
	}

	protected function verify_url(): string {
		return 'https://www.google.com/recaptcha/api/siteverify';
	}
}
