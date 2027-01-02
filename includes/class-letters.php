<?php
/**
 * Capital and small letters, and cutting between letters, also on a server without mbstring.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress stands in for mb_substr() and mb_strlen() only. The others end the request where the
 * extension is missing, and the message with it.
 */
class Letters {

	/** In small letters. */
	public static function lower( $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : self::plain( $text, false );
	}

	/** In capital letters. */
	public static function upper( $text ): string {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : self::plain( $text, true );
	}

	/** The first bytes of a text, without half a letter at the end. */
	public static function cut( $text, $bytes ): string {
		return function_exists( 'mb_strcut' ) ? mb_strcut( (string) $text, 0, $bytes, 'UTF-8' ) : self::plain_cut( $text, $bytes );
	}

	/**
	 * Without the extension: A to Z and the accented letters of western Europe. Others stay as they are.
	 *
	 * @param string $text  Text.
	 * @param bool   $upper Capital letters instead of small ones.
	 */
	public static function plain( $text, $upper ): string {
		$small = 'abcdefghijklmnopqrstuvwxyz';
		$big   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$text  = $upper ? strtr( (string) $text, $small, $big ) : strtr( (string) $text, $big, $small );

		// "À" to "Þ" and "à" to "þ" differ in one bit of the second byte. The signs × and ÷ sit among them.
		return (string) preg_replace_callback(
			$upper ? '/\xC3[\xA0-\xB6\xB8-\xBE]/' : '/\xC3[\x80-\x96\x98-\x9E]/',
			static function ( $m ) {
				return "\xC3" . chr( ord( $m[0][1] ) ^ 0x20 );
			},
			$text
		);
	}

	/** Cut without the extension. */
	public static function plain_cut( $text, $bytes ): string {
		$text = (string) $text;
		if ( strlen( $text ) <= $bytes ) {
			return $text;
		}
		// Back to the beginning of a letter, which is four bytes long at most.
		for ( $end = $bytes; $end > 0 && $end > $bytes - 4 && 0x80 === ( ord( $text[ $end ] ) & 0xC0 ); $end-- ) {
			continue;
		}
		return substr( $text, 0, $end );
	}
}
