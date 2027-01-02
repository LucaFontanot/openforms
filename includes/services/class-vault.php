<?php
/**
 * Keys of outside services, encrypted in the database.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Redactor;
use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A copy of the database alone does not give the keys away: half of what opens them is in
 * wp-config.php.
 *
 * @internal
 */
class Vault {

	/** Start of an encrypted value. A value without it was stored before there was a vault. */
	const MARK = 'lbfv1:';

	/** @var bool[] Every secret seen by this request, and the parts of it that a service may repeat alone. */
	private static $secrets = array();

	/**
	 * From now on this text is taken out of everything that is shown or written down.
	 *
	 * @param string|string[] $secret One or more.
	 */
	public static function hide( $secret ) {
		foreach ( (array) $secret as $text ) {
			// Hiding "/" or "ab" would hide half of every sentence.
			if ( ! is_string( $text ) || strlen( $text ) < 6 || isset( self::$secrets[ $text ] ) ) {
				continue;
			}
			if ( preg_match( '~^https?://(?:([^/@]+)@)?[^/]+(/.*)$~is', $text, $rest ) ) {
				// Whoever looks at a test may see which server was asked, not the rest.
				self::hide( array( rawurldecode( $rest[1] ), $rest[1], $rest[2] ) );
				continue;
			}
			self::$secrets[ $text ] = true;
			$data                   = json_decode( $text, true );
			if ( is_array( $data ) ) {
				// Of a key file only the key: its address and names are no secret, and are words of every error.
				$inside = isset( $data['private_key'] ) ? array_intersect_key( $data, array_flip( array( 'private_key', 'private_key_id' ) ) ) : $data;
				self::hide( array_filter( $inside, 'is_string' ) );
				continue;
			}
			// "Unknown token XYZ" shows the last part of an address, or a key without its data centre.
			foreach ( preg_split( strpos( $text, '-----BEGIN' ) === 0 ? '~\s+~' : '~[\s/?&=:.,-]+~', $text ) as $part ) {
				if ( strlen( $part ) >= 10 || ( strlen( $part ) >= 6 && preg_match( '/\d/', $part ) ) ) {
					self::$secrets[ $part ] = true;
				}
			}
		}
	}

	/** All of them, for the redactor. */
	public static function hidden() {
		return array_map( 'strval', array_keys( self::$secrets ) );
	}

	/** A text without any of them. To be used before a text is cut: half a key is not found again. */
	public static function clean( $text ) {
		return Redactor::redact( (string) $text, self::hidden() );
	}

	private static function key() {
		return hash_hmac( 'sha256', 'liberonda-forms-vault|' . Settings::secret(), wp_salt( 'secure_auth' ), true );
	}

	/** Encrypt a text; an empty one stays empty. */
	public static function seal( $text ) {
		$text = (string) $text;
		if ( '' === $text || 0 === strpos( $text, self::MARK ) ) {
			return $text;
		}
		self::hide( $text );
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::MARK . base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** The text again; empty when it cannot be read, for example after the salts were changed. */
	public static function open( $sealed ) {
		$sealed = is_scalar( $sealed ) ? (string) $sealed : '';
		if ( 0 !== strpos( $sealed, self::MARK ) ) {
			self::hide( $sealed );
			return $sealed;
		}
		$bytes = (string) base64_decode( substr( $sealed, strlen( self::MARK ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( strlen( $bytes ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return '';
		}
		$text = sodium_crypto_secretbox_open( substr( $bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		if ( false === $text ) {
			return '';
		}
		self::hide( $text );
		return $text;
	}

	/** Whether there is a value and it can no longer be read. */
	public static function lost( $sealed ) {
		return is_string( $sealed ) && 0 === strpos( $sealed, self::MARK ) && '' === self::open( $sealed );
	}
}
