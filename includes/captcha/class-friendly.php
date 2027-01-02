<?php
/**
 * Friendly Captcha.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

use Liberonda\Forms\Services\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Friendly Captcha.
 *
 * @internal
 */
class Friendly extends Provider {

	const ID = 'friendly-captcha';

	const DRIVER = 'friendly';

	/** Version of the script, see includes/data/SOURCES.md. */
	const SDK = '1.1.6';

	const LOOKS = array( 'theme', 'language' );

	public function about(): array {
		return array(
			'name'     => 'Friendly Captcha',
			'category' => 'spam',
			'text'     => __( 'A European service: a calculation in the background, without cookies and without puzzles.', 'liberonda-forms' ),
			'link'     => 'https://app.friendlycaptcha.com/',
			'steps'    => array(
				__( 'Create an application for your website and copy its site key here.', 'liberonda-forms' ),
				__( 'Create an API key and copy it here.', 'liberonda-forms' ),
				__( 'For the servers in the European Union the application needs a plan that has them.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'site_key', __( 'Site key', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'API key', 'liberonda-forms' ), 'secret_key' ),
			self::setting( 'eu', __( 'Only use servers in the European Union', 'liberonda-forms' ), array( 'type' => 'toggle' ) ),
		);
	}

	public function front( array $look ): array {
		return parent::front( $look ) + array(
			'endpoint' => $this->key( 'eu' ) ? 'eu' : 'global',
			// The service offers its script only on a network of others: ours comes with the plugin.
			'script'   => LIBERONDA_FORMS_URL . 'assets/public/vendor/friendly-captcha/site.min.js?ver=' . self::SDK,
		);
	}

	protected function verify_url(): string {
		return 'https://' . ( $this->key( 'eu' ) ? 'eu' : 'global' ) . '.frcapi.com/api/v2/captcha/siteverify';
	}

	public function verify( $token, $action ) {
		$answer = Http::send(
			'POST',
			$this->verify_url(),
			array(
				'headers' => array( 'X-API-Key' => trim( (string) $this->key( 'secret_key' ) ) ),
				'json'    => array(
					'response' => $token,
					'sitekey'  => trim( (string) $this->key( 'site_key' ) ),
				),
				'timeout' => self::PATIENCE,
			)
		);
		if ( is_wp_error( $answer ) ) {
			// Friendly Captcha answers 200 to every question it could check.
			$data = (array) $answer->get_error_data();
			$code = isset( $data['answer']['error']['error_code'] ) ? $data['answer']['error']['error_code'] : '';
			if ( 'response_missing' === $code ) {
				return self::verdict( 'again', $code );
			}
			if ( 'sitekey_invalid' === $code ) {
				return self::verdict( 'down', $answer->get_error_message() . ' ' . $code, null, true );
			}
			return self::unasked( $answer, isset( $data['http'] ) && in_array( $data['http'], array( 401, 403, 404 ), true ) );
		}
		if ( empty( $answer['data']['success'] ) ) {
			$code = isset( $answer['data']['error']['error_code'] ) ? (string) $answer['data']['error']['error_code'] : '';
			return self::verdict( 'again', $code );
		}
		$origin = isset( $answer['data']['data']['challenge']['origin'] ) ? (string) $answer['data']['data']['challenge']['origin'] : '';
		$host   = wp_parse_url( false === strpos( $origin, '//' ) ? '//' . $origin : $origin, PHP_URL_HOST );
		return $this->read(
			array(
				'success'  => true,
				'hostname' => (string) $host,
			),
			$action
		);
	}
}
