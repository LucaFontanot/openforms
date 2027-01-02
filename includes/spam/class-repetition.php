<?php
/**
 * The same thing written over and over.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Letters;

defined( 'ABSPATH' ) || exit;

/**
 * Repeated words or characters.
 */
class Repetition extends Signal {

	/** {@inheritDoc} Only long texts: a list of choices or many short answers repeat by nature. */
	public function check( array $ctx ) {
		$out = array();
		foreach ( $ctx['long'] as $text ) {
			$text = mb_substr( $text, 0, 20000 );
			if ( ! isset( $out['chars'] ) && preg_match( '/([^\s\-_=.*#])\1{29,}/u', $text ) ) {
				$out['chars'] = $this->reason( 'repeated_chars', 15, __( 'The same character is repeated many times.', 'liberonda-forms' ) );
			}
			if ( ! isset( $out['words'] ) && self::repeats( $text ) ) {
				$out['words'] = $this->reason( 'repeated_words', 25, __( 'The same words are repeated many times.', 'liberonda-forms' ) );
			}
		}
		return array_values( $out );
	}

	/** Few words, and the same runs of four over and over: an order list has the first, not the second. */
	private static function repeats( $text ) {
		$words = preg_split( '/[^\p{L}\p{M}\p{N}]+/u', Letters::lower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || count( $words ) < 20 || count( array_unique( $words ) ) >= 0.3 * count( $words ) ) {
			return false;
		}
		$runs = array();
		for ( $i = 0, $n = count( $words ) - 3; $i < $n; $i++ ) {
			$runs[ implode( ' ', array_slice( $words, $i, 4 ) ) ] = true;
		}
		return count( $runs ) < 0.5 * ( count( $words ) - 3 );
	}
}
