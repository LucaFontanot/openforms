<?php
/**
 * Keeps secrets out of what is written down.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps secrets out of what is written down.
 *
 * @internal
 */
class Redactor {

	/** Takes the secrets out of a text, also the ways they are usually encoded. */
	public static function redact( $text, array $secrets ) {
		if ( ! $secrets ) {
			return $text;
		}
		$written = array();
		foreach ( $secrets as $secret ) {
			// Twice: an address inside an address, JSON inside JSON.
			foreach ( self::encoded( $secret ) as $once ) {
				$written = array_merge( $written, self::encoded( $once ) );
			}
		}
		$written = array_unique( $written );
		// Case does not matter in "%2F"; the longest first, so that no half is left.
		usort(
			$written,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$text = str_ireplace( array_filter( $written, 'strlen' ), '••••', $text );
		// A secret inside something longer that is encoded, such as a basic authorisation.
		return preg_replace_callback(
			'#[A-Za-z0-9+/_-]{8,}={0,2}#',
			static function ( $match ) use ( $secrets ) {
				$plain = (string) base64_decode( strtr( $match[0], '-_', '+/' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				foreach ( $secrets as $secret ) {
					if ( false !== strpos( $plain, $secret ) ) {
						return '••••';
					}
				}
				return $match[0];
			},
			$text
		);
	}

	/** A text as it is, and as it is usually written elsewhere. */
	private static function encoded( $text ) {
		$base64 = base64_encode( $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return array(
			$text,
			rawurlencode( $text ),
			urlencode( $text ),
			substr( (string) wp_json_encode( $text ), 1, -1 ),
			substr( (string) wp_json_encode( $text, JSON_UNESCAPED_SLASHES ), 1, -1 ),
			htmlspecialchars( $text, ENT_QUOTES ),
			esc_html( $text ),
			addslashes( $text ),
			$base64,
			rtrim( strtr( $base64, '+/', '-_' ), '=' ),
			bin2hex( $text ),
		);
	}
}
