<?php
/**
 * The fake itself. A text with FAILNOW fails the request, with SKIPME is left out, with SLOW waits.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Translate;

defined( 'ABSPATH' ) || exit;

class API {

	public static function translate_texts( $lang, array $texts, $from = '' ) {
		$all = implode( ' ', $texts );
		if ( false !== strpos( $all, 'SLOW' ) ) {
			sleep( 4 );
		}
		if ( false !== strpos( $all, 'FAILNOW' ) ) {
			return new \WP_Error( 'liberonda_translate_provider', 'The translation service said no.' );
		}
		$out = array();
		foreach ( $texts as $key => $text ) {
			if ( false === strpos( $text, 'SKIPME' ) ) {
				$out[ $key ] = "[$lang] $text";
			}
		}
		return $out;
	}
}
