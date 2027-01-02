<?php
/**
 * Whether a translation is only a translation.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A translated text is shown to visitors and sent by mail as if the owner had written it,
 * so it may hold nothing that its original does not: no placeholder, element, attribute,
 * shortcode or address. Only a link may lead to another address of the same site.
 */
class Translation_Shape {

	/** Attributes whose value is words. */
	const WORDS = array( 'alt', 'title', 'aria-label' );

	/** Languages differ in length, not by this much. */
	public static function too_long( $original, $text ) {
		return strlen( (string) $text ) > max( 2000, 4 * strlen( (string) $original ) );
	}

	/** Why a translation cannot be kept, or ''. */
	public static function problem( $original, $text ) {
		$original = (string) $original;
		$text     = (string) $text;
		// First: what follows is not made for a text of any size.
		if ( self::too_long( $original, $text ) ) {
			return __( 'It is much longer than the original.', 'liberonda-forms' );
		}
		$new      = array_diff( self::found( Merge_Tags::PATTERN, $text ), self::found( Merge_Tags::PATTERN, $original ) );
		if ( $new ) {
			/* translators: %s: placeholder such as {field:email}. */
			return sprintf( __( 'The original has no placeholder %s.', 'liberonda-forms' ), reset( $new ) );
		}
		$comments = '/<[!?].*?(?:-->|>|$)|<(script|style)\b.*?(?:<\/\1\s*>|$)/is';
		if ( array_diff( self::found( $comments, $text ), self::found( $comments, $original ) ) ) {
			return __( 'Comments, styles and scripts cannot be added or changed.', 'liberonda-forms' );
		}
		if ( ! self::elements_fit( $original, $text ) ) {
			return __( 'It has an element or an attribute that the original has not.', 'liberonda-forms' );
		}
		$address = self::new_address( $original, $text );
		if ( '' !== $address ) {
			/* translators: %s: web address. */
			return sprintf( __( 'The address %s is not in the original and is not on this site.', 'liberonda-forms' ), $address );
		}
		// A link written as [words](address) is not a shortcode.
		$links = '/\[[^\]\[]*\]\([^()\s]*\)/u';
		$short = '/\[\/?[A-Za-z][A-Za-z0-9_-]*[^\[\]]*\]/';
		$had   = self::found( $short, (string) preg_replace( $links, '', $original ) );
		foreach ( array_diff( self::found( $short, (string) preg_replace( $links, '', $text ) ), $had ) as $code ) {
			preg_match( '/[A-Za-z][A-Za-z0-9_-]*/', $code, $name );
			if ( shortcode_exists( $name[0] ) || false !== strpos( $code, '=' ) ) {
				/* translators: %s: shortcode. */
				return sprintf( __( 'The original has no shortcode %s.', 'liberonda-forms' ), $code );
			}
		}
		return '';
	}

	private static function found( $pattern, $text ) {
		preg_match_all( $pattern, $text, $m );
		return $m[0];
	}

	/** Opening tags with their attributes; null when the text ends inside one. */
	private static function elements( $html ) {
		$out  = array();
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$attributes = array();
			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
				$attributes[ $name ] = $tags->get_attribute( $name );
			}
			$out[] = array( $tags->get_tag(), $attributes );
		}
		return $tags->paused_at_incomplete_token() ? null : $out;
	}

	private static function elements_fit( $original, $text ) {
		// Names also of what a parser would not call a tag yet.
		$name = '~<([A-Za-z][A-Za-z0-9:-]*)~';
		preg_match_all( $name, $original, $had );
		preg_match_all( $name, $text, $has );
		if ( array_diff( array_map( 'strtolower', $has[1] ), array_map( 'strtolower', $had[1] ), array( 'p', 'br' ) ) ) {
			return false;
		}
		$mine = self::elements( $text );
		if ( null === $mine ) {
			return false;
		}
		$theirs = (array) self::elements( $original );
		foreach ( $mine as $element ) {
			list( $tag, $attributes ) = $element;
			// Line breaks and paragraphs carry nothing by themselves.
			if ( ! $attributes && ( 'P' === $tag || 'BR' === $tag ) ) {
				continue;
			}
			$fits = false;
			foreach ( $theirs as $other ) {
				if ( $other[0] === $tag && self::attributes_fit( $tag, $attributes, $other[1] ) ) {
					$fits = true;
					break;
				}
			}
			if ( ! $fits ) {
				return false;
			}
		}
		return true;
	}

	private static function attributes_fit( $tag, array $mine, array $theirs ) {
		foreach ( $mine as $name => $value ) {
			if ( ! array_key_exists( $name, $theirs ) ) {
				return false;
			}
			if ( $value === $theirs[ $name ] || in_array( $name, self::WORDS, true ) ) {
				continue;
			}
			if ( 'href' !== $name || ( 'A' !== $tag && 'AREA' !== $tag ) || ! self::own( (string) $value ) ) {
				return false;
			}
		}
		return true;
	}

	/** An address written in a text that the original has not and that leads elsewhere, or ''. */
	private static function new_address( $original, $text ) {
		$pattern = '~(?:[a-z][a-z0-9+.\-]*:)?//[^\s"\'<>()\[\]]+|\bwww\.[^\s"\'<>()\[\]]+|\b(?:mailto|javascript|data|vbscript|tel):[^\s"\'<>]+|[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.\p{L}{2,}|(?<=\]\()[^)]+~iu';
		$list    = static function ( $source ) use ( $pattern ) {
			preg_match_all( $pattern, html_entity_decode( $source, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $m );
			return array_map(
				static function ( $address ) {
					return rtrim( trim( $address ), '.,;:!?' );
				},
				$m[0]
			);
		};
		foreach ( array_diff( $list( $text ), $list( $original ) ) as $address ) {
			if ( false !== strpos( $address, '@' ) || ! self::own( 0 === stripos( $address, 'www.' ) ? 'http://' . $address : $address ) ) {
				return $address;
			}
		}
		return '';
	}

	/** Whether an address leads to this site. */
	private static function own( $url ) {
		// A browser reads a backslash as a slash and drops tabs and line breaks. The address comes
		// here with its entities read: one look at what a browser would be given.
		if ( preg_match( '/[\x00-\x20\x7F\\\\{}]/', $url ) ) {
			return false;
		}
		$home = wp_parse_url( home_url() );
		if ( preg_match( '~^([a-z][a-z0-9+.\-]*:)?//~i', $url ) ) {
			$there = wp_parse_url( $url );
			return is_array( $there ) && ! isset( $there['user'] )
				&& ( ! isset( $there['scheme'] ) || in_array( strtolower( $there['scheme'] ), array( 'http', 'https' ), true ) )
				&& isset( $there['host'] ) && 0 === strcasecmp( $there['host'], $home['host'] )
				&& ( isset( $there['port'] ) ? $there['port'] : 0 ) === ( isset( $home['port'] ) ? $home['port'] : 0 );
		}
		return ! preg_match( '~^[^/?#]*:~', $url );
	}
}
