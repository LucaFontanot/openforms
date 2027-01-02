<?php
/**
 * Tags and addresses written in the texts of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * For the guard of assistants: an answer must not leave inside an address.
 *
 * @internal
 */
class Abilities_Text {

	public static function tags( $text ) {
		preg_match_all( Merge_Tags::PATTERN, $text, $found );
		return $found[0];
	}

	/**
	 * Endings that make a bare name an address. Written all small or all capitals: "Grazie.It"
	 * and "Node.js" are words.
	 */
	const ENDINGS = 'com|net|org|info|biz|io|co|app|dev|shop|store|online|site|website|xyz|top|link|click|live|pro|cloud|eu|it|de|fr|es|uk|ch|at|ru|cn|nl|pl|us|example|museum|zip';

	/** Web and e-mail addresses written in a text, also as a browser would read them. */
	public static function addresses( $text ) {
		// Tags are judged on their own, and "{field:name.first}" is no web address.
		$text  = (string) preg_replace( Merge_Tags::PATTERN, ' ', self::as_read( $text ) );
		$label = '[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?';
		// Not in the middle of a longer word.
		$start = '(?<![\p{L}\p{N}.-])';
		$rest  = '[^\s"\'<>()]';
		$kinds = array(
			"(?:https?:)?//$rest+",
			'mailto:[^\s"\'<>]+',
			'[^\s"\'<>(){}:=]+@[^\s"\'<>(){}]+\.\p{L}{2,}',
			"\\bwww\\.$rest+",
			// A name or a number with a path after it.
			"$start(?:(?:$label\\.)+(?:\\p{L}{2,}|xn--[a-z0-9-]+)|(?:\\d{1,3}\\.){3}\\d{1,3}|localhost)(?::\\d+)?[/?#]$rest*",
			// A bare name: at least two characters before a known ending.
			"$start(?:$label\\.)*[\\p{L}\\p{N}][\\p{L}\\p{N}-]*[\\p{L}\\p{N}]\\.(?:" . self::ENDINGS . '|' . strtoupper( self::ENDINGS ) . ')(?![\p{L}\p{N}-])',
		);
		preg_match_all( '~' . implode( '|', $kinds ) . '~u', $text, $found );
		return $found[0];
	}

	/** Every address in any text of a document that holds a tag, with the place it is in. */
	public static function tagged( array $doc ) {
		// By name, so that moving something is not adding it.
		foreach ( array( 'fields' => 'key', 'notifications' => 'id', 'confirmations' => 'id' ) as $part => $name ) {
			if ( isset( $doc[ $part ] ) ) {
				$doc[ $part ] = array_column( $doc[ $part ], null, $name );
			}
		}
		unset( $doc['translation_sources'] );
		$found    = array();
		$patterns = array(
			// An attribute that names an address.
			'/\b(?:href|src|srcset|poster|background|style|action)\s*=\s*(?:"[^"]*(?:\{|%7B)[^"]*"|\'[^\']*(?:\{|%7B)[^\']*\'|[^\s>"\']*(?:\{|%7B)[^\s>]*)/i',
			// An address written out, and a link of a label.
			'#(?:(?:https?:)?//|mailto:)[^\s"\'<>()]*(?:\{|%7B)[^\s"\'<>()]*#i',
			'/\]\([^)\s]*(?:\{|%7B)[^)\s]*\)/i',
		);
		$walk     = static function ( $value, $path ) use ( &$walk, &$found, $patterns ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				foreach ( (array) $value as $key => $item ) {
					$walk( $item, "$path.$key" );
				}
				return;
			}
			if ( ! is_string( $value ) ) {
				return;
			}
			// Also as a browser reads it. Both: decoding can move the end of an attribute.
			foreach ( array_unique( array( $value, self::as_read( $value ) ) ) as $text ) {
				foreach ( $patterns as $pattern ) {
					if ( preg_match_all( $pattern, $text, $matches ) ) {
						foreach ( $matches[0] as $match ) {
							$found[ "$path $match" ] = "$path $match";
						}
					}
				}
			}
		};
		$walk( $doc, '' );
		return array_values( $found );
	}

	/**
	 * A browser drops tabs and encoded line breaks in an address and takes a backslash for a
	 * slash. A written line break stays: an address ends there for whoever reads plain text.
	 */
	private static function as_read( $text ) {
		$text = preg_replace( '/&(?:#0*(?:9|10|13)(?![0-9]);?|#x0*[9ad](?![0-9a-f]);?|Tab;|NewLine;)/i', '', $text );
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// Characters nobody sees are dropped from a name, and other full stops are full stops.
		$text = str_replace( array( "\u{00AD}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{2060}", "\u{FEFF}" ), '', $text );
		$text = str_replace( array( "\u{3002}", "\u{FF0E}", "\u{FF61}" ), '.', $text );
		return str_replace( array( "\t", '\\' ), array( '', '/' ), $text );
	}
}
