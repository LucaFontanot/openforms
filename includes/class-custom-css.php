<?php
/**
 * CSS written by the owner, for one form or for all forms of the site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Kept as typed, and made safe each time it is printed: every selector is tied to the form, so a
 * rule for "input" never reaches the search box of the theme.
 *
 * In the code "&", ".lbf" and ":root" are the form itself. Rules inside rules, @import and
 * @charset are left out, as is every declaration that could run a script.
 */
class Custom_Css {

	const MAX = 50000;

	/** At-rules that hold rules, and are kept with the selectors in them tied to the form. */
	const GROUPS = array( 'media', 'supports', 'container' );

	/** Add the group of settings. */
	public static function init() {
		Form_Parts::add( 'css', array( self::class, 'clean' ) );
	}

	/**
	 * The settings.css group.
	 *
	 * @param array $given Anything.
	 * @return array code.
	 */
	public static function clean( array $given ): array {
		return array( 'code' => self::text( isset( $given['code'] ) ? $given['code'] : '' ) );
	}

	/**
	 * CSS as it is stored: text of a limited length that cannot close a style element.
	 *
	 * @param mixed $code Value.
	 * @return string
	 */
	public static function text( $code ): string {
		$code = is_string( $code ) ? wp_check_invalid_utf8( $code ) : '';
		$code = str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), $code );
		do {
			$before = $code;
			$code   = (string) preg_replace( '~</?\s*(?:style|script)\b[^>]*>?|<!--|-->~i', '', $code );
		} while ( $before !== $code );
		return trim( Letters::cut( $code, self::MAX ) );
	}

	/**
	 * Whether the person at work may write CSS. Code without a user (WP-CLI, cron) may.
	 *
	 * @return bool
	 */
	public static function allowed(): bool {
		return ! is_user_logged_in() || current_user_can( 'unfiltered_html' );
	}

	/**
	 * The document with the CSS it had, when who saves it may not write any.
	 *
	 * @param array $doc Clean document to store.
	 * @param array $old Stored document, empty for a new form.
	 * @return array
	 */
	public static function keep( array $doc, array $old ): array {
		if ( isset( $doc['settings']['css'] ) && ! self::allowed() ) {
			$doc['settings']['css'] = self::clean( isset( $old['settings']['css'] ) ? (array) $old['settings']['css'] : array() );
		}
		return $doc;
	}

	/**
	 * What a form prints: the CSS of the site, then its own.
	 *
	 * @param array $form id and doc.
	 * @return string
	 */
	public static function for_form( array $form ): string {
		$site = (string) Settings::get( 'custom_css' );
		$own  = isset( $form['doc']['settings']['css']['code'] ) ? (string) $form['doc']['settings']['css']['code'] : '';
		return ( '' === $site ? '' : self::scope( $site, '.lbf' ) ) . ( '' === $own ? '' : self::scope( $own, '.lbf.lbf-f-' . (int) $form['id'] ) );
	}

	/**
	 * Safe CSS whose rules reach only what is inside an element.
	 *
	 * @param string $code CSS from the owner.
	 * @param string $root Selector of the element.
	 * @return string
	 */
	public static function scope( $code, $root ): string {
		static $done = array();
		$key = md5( $root . '|' . $code );
		if ( ! isset( $done[ $key ] ) ) {
			// An id that is nowhere: with it these rules win over every rule of the plugin.
			$done[ $key ] = self::rules( self::uncomment( self::text( $code ) ), $root . ':not(#lbf-)', 0 );
		}
		return $done[ $key ];
	}

	/** Comments out, but not what looks like one inside quotes. */
	private static function uncomment( $code ) {
		return (string) preg_replace_callback(
			'~"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'|/\*.*?(?:\*/|\z)~s',
			static function ( $m ) {
				return '/' === $m[0][0] ? ' ' : $m[0];
			},
			$code
		);
	}

	/**
	 * Position of the first of some characters outside quotes, brackets and escapes.
	 *
	 * @param string $code  CSS.
	 * @param int    $from  Where to start.
	 * @param string $chars Characters looked for.
	 * @return int Length of the code when there is none.
	 */
	private static function find( $code, $from, $chars ) {
		$quote = '';
		$depth = 0;
		$end   = strlen( $code );
		for ( $i = $from; $i < $end; $i++ ) {
			$c = $code[ $i ];
			if ( '\\' === $c ) {
				++$i;
			} elseif ( '' !== $quote ) {
				// A line that ends closes a string that was left open.
				$quote = $c === $quote || "\n" === $c ? '' : $quote;
			} elseif ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( 0 === $depth && false !== strpos( $chars, $c ) ) {
				return $i;
			} elseif ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ( ')' === $c || ']' === $c ) && $depth > 0 ) {
				--$depth;
			}
		}
		return $end;
	}

	/** Position of the brace that closes the one before $from. */
	private static function close( $code, $from ) {
		$open = 1;
		$end  = strlen( $code );
		$at   = $from;
		while ( $at < $end ) {
			$at = self::find( $code, $at, '{}' );
			if ( $at < $end ) {
				$open += '{' === $code[ $at ] ? 1 : -1;
				if ( 0 === $open ) {
					return $at;
				}
				++$at;
			}
		}
		return $end;
	}

	/** Rules, one after the other. $root is empty inside @keyframes, whose steps are no selectors. */
	private static function rules( $code, $root, $level ) {
		$out = '';
		$end = strlen( $code );
		$at  = 0;
		while ( $at < $end && $level < 5 ) {
			$stop = self::find( $code, $at, '{};' );
			if ( $stop >= $end ) {
				break;
			}
			$head = trim( substr( $code, $at, $stop - $at ) );
			if ( '{' !== $code[ $stop ] ) {
				// An @import, or something that was never a rule.
				$at = $stop + 1;
				continue;
			}
			$close = self::close( $code, $stop + 1 );
			$body  = substr( $code, $stop + 1, $close - $stop - 1 );
			$at    = $close + 1;
			if ( '' === $head || preg_match( '/[<>]\s*\/|<|[\x00-\x08]/', $head ) ) {
				continue;
			}
			if ( '@' !== $head[0] ) {
				$selector = '' === $root ? ( preg_match( '/^(from|to|[\d.]+%)(\s*,\s*(from|to|[\d.]+%))*$/iD', $head ) ? $head : '' ) : self::selectors( $head, $root );
				$inside   = self::declarations( $body );
				$out     .= '' === $selector || '' === $inside ? '' : $selector . '{' . $inside . '}';
				continue;
			}
			if ( ! preg_match( '/^@(-webkit-)?([a-z-]+)(.*)$/isD', $head, $m ) ) {
				continue;
			}
			$name = strtolower( $m[2] );
			if ( in_array( $name, self::GROUPS, true ) && '' !== $root ) {
				$inside = self::rules( $body, $root, $level + 1 );
			} elseif ( 'keyframes' === $name && preg_match( '/^\s+[\w-]+\s*$/D', $m[3] ) ) {
				$inside = self::rules( $body, '', $level + 1 );
			} elseif ( 'font-face' === $name && '' === trim( $m[3] ) ) {
				$inside = self::declarations( $body );
			} else {
				continue;
			}
			$out .= '' === $inside ? '' : '@' . $m[1] . $name . rtrim( $m[3] ) . '{' . $inside . '}';
		}
		return $out;
	}

	/** Each selector of a list, tied to the form. */
	private static function selectors( $head, $root ) {
		$out  = array();
		$from = 0;
		$end  = strlen( $head );
		while ( $from <= $end ) {
			$stop = self::find( $head, $from, ',' );
			$one  = trim( (string) preg_replace( '/\s+/', ' ', substr( $head, $from, $stop - $from ) ) );
			$from = $stop + 1;
			if ( '' === $one || preg_match( '/^[>+~]/', $one ) ) {
				continue;
			}
			// The form itself, also when only the start of the selector names it.
			$own   = preg_replace( '/^(?:&|:root|\.lbf(?![\w-]))/', '', $one, 1, $count );
			$out[] = $count ? $root . $own : $root . ' ' . $one;
		}
		return implode( ',', array_unique( $out ) );
	}

	/** The safe declarations of a rule. */
	private static function declarations( $body ) {
		$out  = '';
		$from = 0;
		$end  = strlen( $body );
		while ( $from < $end ) {
			$stop = self::find( $body, $from, ';{' );
			$one  = trim( substr( $body, $from, $stop - $from ) );
			if ( $stop < $end && '{' === $body[ $stop ] ) {
				// A rule inside a rule.
				$from = self::close( $body, $stop + 1 ) + 1;
				continue;
			}
			$from = $stop + 1;
			if ( preg_match( '/^([*_]?-{0,2}[a-z][\w-]*)\s*:\s*(\S.*)$/isD', $one, $m ) && self::is_safe( $m[1], $m[2] ) ) {
				$out .= $m[1] . ':' . str_replace( '<', '\3c ', $m[2] ) . ';';
			}
		}
		return $out;
	}

	private static function is_safe( $name, $value ) {
		// As a browser reads it, whatever is written with escapes.
		$plain = (string) preg_replace_callback(
			'/\\\\([0-9a-f]{1,6})\s?|\\\\(.)/is',
			static function ( $m ) {
				return isset( $m[2] ) ? $m[2] : ( hexdec( $m[1] ) < 128 ? chr( hexdec( $m[1] ) ) : '?' );
			},
			$value
		);
		$tight = strtolower( (string) preg_replace( '/[\s\x00-\x1f]+/', '', $plain ) );
		if ( preg_match( '/behaviou?r|binding/i', $name ) || preg_match( '/expression\(|javascript:|vbscript:|-moz-binding|@import/', $tight ) ) {
			return false;
		}
		// Quotes and brackets that are left open would take in what follows.
		if ( strlen( $value ) !== self::find( $value, 0, "\0" ) || ! self::is_closed( $value ) ) {
			return false;
		}
		preg_match_all( '/(?:url|image-set|src)\(["\']?([^"\')]*)/', $tight, $urls );
		foreach ( $urls[1] as $url ) {
			if ( preg_match( '/^[a-z][a-z0-9+.-]*:/', $url ) && ! preg_match( '~^(?:https?://|data:(?:image|font)/)~', $url ) ) {
				return false;
			}
		}
		return true;
	}

	private static function is_closed( $value ) {
		$bare = (string) preg_replace( '~\\\\.|"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'~s', '', $value );
		return ! preg_match( '/["\'{}\\\\]/', $bare ) && substr_count( $bare, '(' ) === substr_count( $bare, ')' );
	}
}
