<?php
/**
 * Whether a request comes from a page of this site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * Cached pages hold no nonce. What touches the account of who is logged in asks the browser
 * instead: these headers cannot be set by another site.
 *
 * @internal
 */
class Origin {

	/** True only when the browser says so. */
	public static function own() {
		$site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : '';
		if ( '' !== $site ) {
			return 'same-origin' === $site;
		}
		$from = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : (string) wp_get_raw_referer();
		$part = static function ( $url ) {
			return array( (string) wp_parse_url( $url, PHP_URL_SCHEME ), (string) wp_parse_url( $url, PHP_URL_HOST ), (int) wp_parse_url( $url, PHP_URL_PORT ) );
		};
		return '' !== $from && $part( $from ) === $part( home_url() );
	}

	/** Who is logged in, also in a REST request without a nonce; 0 for a request from elsewhere. */
	public static function user() {
		return self::own() ? (int) wp_validate_auth_cookie( '', 'logged_in' ) : 0;
	}
}
