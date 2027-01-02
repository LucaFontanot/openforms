<?php
/**
 * Which styles a text of the owner may bring onto a page or into an e-mail.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress lets a post place an element over the whole page. The texts of a form are also written
 * by people, and assistants, who may not write posts: here a style changes how a text looks and
 * never where it stands.
 */
class Safe_Style {

	const ALLOWED = array(
		'color',
		'background',
		'background-color',
		'opacity',
		'font',
		'font-family',
		'font-size',
		'font-style',
		'font-variant',
		'font-weight',
		'letter-spacing',
		'line-height',
		'text-align',
		'text-decoration',
		'text-indent',
		'text-transform',
		'vertical-align',
		'direction',
		'list-style-type',
		'margin',
		'margin-top',
		'margin-right',
		'margin-bottom',
		'margin-left',
		'padding',
		'padding-top',
		'padding-right',
		'padding-bottom',
		'padding-left',
		'border',
		'border-top',
		'border-right',
		'border-bottom',
		'border-left',
		'border-color',
		'border-style',
		'border-width',
		'border-radius',
		'border-collapse',
		'border-spacing',
		'width',
		'max-width',
		'height',
		'max-height',
		'float',
		'display',
	);

	/** Largest length of a property that can push others away, in any unit; "width" and "height" go up to 2000. */
	const LARGEST = 200;

	/**
	 * The HTML allowed in posts, with these styles only.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function kses( $html ) {
		// An address in a style would be fetched by whoever reads the text. WordPress allows it, and then
		// refuses a declaration with a function it does not know.
		$html = (string) preg_replace_callback(
			'~\bstyle\s*=\s*(?:"[^"]*"|\'[^\']*\')~i',
			static function ( $m ) {
				return preg_replace( '~url\s*\(~i', 'no-address(', $m[0] );
			},
			$html
		);
		// What is asked for by the caller, a colour only say, stays the shorter list.
		add_filter( 'safe_style_css', array( self::class, 'properties' ), PHP_INT_MAX );
		add_filter( 'safecss_filter_attr_allow_css', array( self::class, 'fits' ), PHP_INT_MAX, 2 );
		try {
			return wp_kses_post( $html );
		} finally {
			remove_filter( 'safe_style_css', array( self::class, 'properties' ), PHP_INT_MAX );
			remove_filter( 'safecss_filter_attr_allow_css', array( self::class, 'fits' ), PHP_INT_MAX );
		}
	}

	/**
	 * Properties.
	 *
	 * @param string[] $list Those allowed so far.
	 * @return string[]
	 */
	public static function properties( $list ) {
		return array_values( array_intersect( self::ALLOWED, (array) $list ) );
	}

	/**
	 * Whether one declaration is within reason.
	 *
	 * @param bool   $allow What WordPress says.
	 * @param string $css   "property: value", from which WordPress took calc() and the like.
	 * @return bool
	 */
	public static function fits( $allow, $css ) {
		list( $name, $value ) = array_pad( array_map( 'trim', explode( ':', strtolower( (string) $css ), 2 ) ), 2, '' );
		if ( ! $allow ) {
			return false;
		}
		if ( false !== strpos( $name, 'color' ) || 'background' === $name ) {
			return true;
		}
		// A length that is worked out cannot be judged, nor one that follows the window.
		if ( '' === $value || preg_match( '/(?<![\w.])-[\d.]|\d(?:vw|vh|vmin|vmax|[sld]v[wh])\b/', $value ) ) {
			return false;
		}
		preg_match_all( '/(\d*\.?\d+)(?=px|pt|pc|em|rem|ex|ch|cm|mm|in|%)/', $value, $found );
		$most = preg_match( '/^(max-)?(width|height)$/D', $name ) ? 2000 : self::LARGEST;

		return ! $found[1] || max( array_map( 'floatval', $found[1] ) ) <= $most;
	}
}
