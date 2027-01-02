<?php
/**
 * reCAPTCHA Enterprise.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

use Liberonda\Forms\Services\Http;

defined( 'ABSPATH' ) || exit;

/**
 * reCAPTCHA Enterprise.
 *
 * @internal
 */
class Recaptcha_Enterprise extends Provider {

	const ID = 'recaptcha-enterprise';

	const DRIVER = 'enterprise';

	const HIDDEN = true;

	const SCORED = true;

	const LOOKS = array( 'position', 'language', 'score' );

	public function about(): array {
		return array(
			'name'     => 'reCAPTCHA Enterprise',
			'category' => 'spam',
			'text'     => __( 'The score of Google for keys that live in a Google Cloud project.', 'liberonda-forms' ),
			'link'     => 'https://console.cloud.google.com/security/recaptcha',
			'steps'    => array(
				__( 'In the Google Cloud console open reCAPTCHA and create a key of the type Website, without a checkbox. Copy its ID here.', 'liberonda-forms' ),
				__( 'Copy the ID of the project here.', 'liberonda-forms' ),
				__( 'Under APIs & Services, Credentials create an API key, limit it to the reCAPTCHA Enterprise API and copy it here.', 'liberonda-forms' ),
				__( 'Google receives the address of the visitor, sets cookies and looks at how the page is used. In Europe ask for consent: choose "After consent" under Loading.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'site_key', __( 'ID of the key', 'liberonda-forms' ), array( 'required' => true ) ),
			self::setting( 'project', __( 'ID of the project', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'API key', 'liberonda-forms' ), 'secret_key' ),
		);
	}

	protected function verify_url(): string {
		return 'https://recaptchaenterprise.googleapis.com/v1/projects/' . rawurlencode( trim( (string) $this->key( 'project' ) ) ) . '/assessments?key=' . rawurlencode( trim( (string) $this->key( 'secret_key' ) ) );
	}

	public function verify( $token, $action ) {
		$event  = array(
			'token'          => $token,
			'siteKey'        => trim( (string) $this->key( 'site_key' ) ),
			'expectedAction' => $action,
		);
		$answer = Http::send(
			'POST',
			$this->verify_url(),
			array(
				'json'    => array( 'event' => $event ),
				'timeout' => self::PATIENCE,
			)
		);
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			// Google answers 400 to a wrong API key as well as to a request it cannot read.
			$reasons = isset( $data['answer']['error']['details'] ) ? array_column( array_filter( (array) $data['answer']['error']['details'], 'is_array' ), 'reason' ) : array();
			if ( in_array( 'API_KEY_INVALID', $reasons, true ) ) {
				return self::verdict( 'down', $answer->get_error_message(), null, true );
			}
			return self::unasked( $answer, isset( $data['http'] ) && in_array( $data['http'], array( 401, 403, 404 ), true ) );
		}
		$made = isset( $answer['data']['tokenProperties'] ) ? (array) $answer['data']['tokenProperties'] : array();
		if ( empty( $made['valid'] ) ) {
			$reason = isset( $made['invalidReason'] ) ? (string) $made['invalidReason'] : '';
			// Made for something else, or an error of the browser that anybody can imitate.
			return in_array( $reason, array( 'KEY_MISMATCH', 'SITE_MISMATCH', 'DOMAIN_MISMATCH', 'UNEXPECTED_ACTION', 'BROWSER_ERROR' ), true )
				? self::unclear( $reason )
				: self::verdict( 'again', $reason );
		}
		return $this->read(
			array(
				'success'  => true,
				'hostname' => isset( $made['hostname'] ) ? $made['hostname'] : '',
				'action'   => isset( $made['action'] ) ? $made['action'] : '',
				'score'    => isset( $answer['data']['riskAnalysis']['score'] ) ? $answer['data']['riskAnalysis']['score'] : null,
			),
			$action
		);
	}
}
