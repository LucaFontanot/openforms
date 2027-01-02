<?php
/**
 * The signed token the page script asks for.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A missing token is normal without JavaScript and weighs little there.
 */
class Token extends Signal {

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		if ( 'ok' === $ctx['token_state'] ) {
			return array();
		}
		if ( 'old' === $ctx['token_state'] ) {
			return array( $this->reason( 'token_old', 10, __( 'The page had been open for a long time.', 'liberonda-forms' ) ) );
		}
		if ( 'used' === $ctx['token_state'] ) {
			return array( $this->reason( 'token_used', 30, __( 'The same page token was already used for a different entry.', 'liberonda-forms' ) ) );
		}
		if ( 'bad' === $ctx['token_state'] ) {
			return array( $this->reason( 'token_bad', $ctx['js'] ? 35 : 25, __( 'The page token is too old or not valid for this form.', 'liberonda-forms' ) ) );
		}
		if ( $ctx['js'] ) {
			return array( $this->reason( 'token_missing', 35, __( 'Sent by a program without the page token.', 'liberonda-forms' ) ) );
		}
		return array( $this->reason( 'no_script', 15, __( 'Sent without JavaScript, so there is no page token.', 'liberonda-forms' ) ) );
	}

	/**
	 * The content of a token that is genuine and only too old (a page left open), or null.
	 * It is genuine when signing its content for its own expiry gives the same token.
	 */
	public static function expired( $token ) {
		$body = json_decode( (string) base64_decode( strtr( (string) strtok( $token, '.' ), '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! isset( $body['e'], $body['d']['f'], $body['d']['t'], $body['d']['n'] ) || $body['e'] >= time() ) {
			return null;
		}
		for ( $try = 0; $try < 2; $try++ ) {
			if ( hash_equals( Settings::sign( 'token', $body['d'], (int) $body['e'] - time() ), $token ) ) {
				return $body['d'];
			}
		}
		return null;
	}
}
