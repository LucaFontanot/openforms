<?php
/**
 * Keeps WordPress from running what a form prints as shortcodes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress runs do_shortcode() over the page after blocks are printed. A visitor's value such as
 * "[audio src=...]", coming back in a field or in the confirmation, would be run. So no square
 * bracket of ours is left where a shortcode could be read.
 */
class Seal {

	/**
	 * A piece of HTML made by this plugin.
	 *
	 * @param string $html Text and attributes get &#091; &#093;, the page data \u005b \u005d.
	 *                     The zero matters: do_shortcode() turns "&#91;" back into a bracket.
	 *                     Not &#91;: do_shortcode() turns that form back into a bracket after running a shortcode.
	 * @return string
	 */
	public static function html( $html ) {
		$html = (string) $html;
		if ( false === strpbrk( $html, '[]' ) && false === strpos( $html, '&#9' ) ) {
			return $html;
		}
		$pieces = preg_split( '#(<(?:script|style)\b[^>]*>|</(?:script|style)\s*>)#i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$inside = '';
		foreach ( $pieces as $i => $piece ) {
			if ( $i % 2 ) {
				// A tag that opens or closes a script or a style.
				if ( '/' === $piece[1] ) {
					$inside = '';
				} else {
					$inside = false !== stripos( $piece, 'application/json' ) ? 'json' : 'code';
				}
				$pieces[ $i ] = self::entities( $piece );
			} elseif ( 'json' === $inside ) {
				$pieces[ $i ] = self::json( $piece );
			} elseif ( 'code' === $inside ) {
				// Entities mean nothing here; a space after "[" is enough, as no shortcode name starts with one.
				$pieces[ $i ] = str_replace( '[', '[ ', $piece );
			} else {
				$pieces[ $i ] = self::entities( $piece );
			}
		}
		return implode( '', $pieces );
	}

	private static function entities( $text ) {
		// WordPress may have rewritten a sealed bracket in the short form, which is not safe.
		return str_replace( array( '[', ']', '&#91;', '&#93;' ), array( '&#091;', '&#093;', '&#091;', '&#093;' ), $text );
	}

	/** Brackets inside strings are written as escapes; those of the structure get a space after them. */
	private static function json( $json ) {
		$sealed = preg_replace_callback(
			'/"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\[/s',
			static function ( $found ) {
				return '[' === $found[0] ? '[ ' : str_replace( array( '[', ']' ), array( '\u005b', '\u005d' ), $found[0] );
			},
			$json
		);
		// Better no page data than data that a shortcode could be read from.
		return null === $sealed ? '{}' : $sealed;
	}
}
