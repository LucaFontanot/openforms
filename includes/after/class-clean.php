<?php
/**
 * Small cleaners the parts share.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Every part of the settings goes through these, whoever wrote the document.
 *
 * @internal
 */
class Clean {

	/** What every part has: whether it is on, and when. */
	public static function base( array $part ) {
		return array(
			'enabled' => self::flag( $part, 'enabled' ),
			'when'    => Cleaner::group( Cleaner::at( $part, 'when', null ) ),
		);
	}

	/** Yes or no. */
	public static function flag( array $part, $key, $default = false ) {
		$value = Cleaner::at( $part, $key, $default );
		return is_scalar( $value ) && rest_sanitize_boolean( $value );
	}

	/** One line, not too long. */
	public static function line( array $part, $key, $length = 200 ) {
		return mb_substr( Cleaner::line( Cleaner::at( $part, $key ) ), 0, $length, 'UTF-8' );
	}

	/** The key of a field, or ''. */
	public static function key( array $part, $key ) {
		$value = Cleaner::at( $part, $key );
		return self::is_key( $value ) ? $value : '';
	}

	/** Whether a text can be the key of a field. */
	public static function is_key( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $value );
	}

	/** Keys of fields, each once. */
	public static function keys( array $part, $key ) {
		$out = array();
		foreach ( (array) Cleaner::at( $part, $key, array() ) as $value ) {
			if ( self::is_key( $value ) ) {
				$out[ $value ] = $value;
			}
		}
		return array_slice( array_values( $out ), 0, 200 );
	}

	/** A whole number between two. */
	public static function number( array $part, $key, $default, $min, $max ) {
		$value = Cleaner::whole( Cleaner::at( $part, $key, $default ) );
		return min( $max, max( $min, null === $value ? $default : $value ) );
	}

	/** A colour as #rrggbb, or ''. */
	public static function color( array $part, $key ) {
		$value = Cleaner::at( $part, $key );
		return is_string( $value ) && preg_match( '/^#[0-9a-f]{6}$/Di', $value ) ? strtolower( $value ) : '';
	}

	/** Rows of a list, at most so many. */
	public static function rows( array $part, $key, $most ) {
		return array_slice( array_values( array_filter( (array) Cleaner::at( $part, $key, array() ), 'is_array' ) ), 0, $most );
	}

	/** An address of the web, or ''. */
	public static function url( array $part, $key ) {
		return esc_url_raw( Cleaner::line( Cleaner::at( $part, $key ) ), array( 'http', 'https' ) );
	}

	/** The type of a field in a document, or ''. */
	public static function type_of( array $doc, $key ) {
		foreach ( $doc['fields'] as $field ) {
			if ( $field['key'] === $key ) {
				return $field['type'];
			}
		}
		return '';
	}

	/** An answer as one line of text; '' for a password or a value that is not there. */
	public static function answer( array $doc, array $entry, $key ) {
		foreach ( $doc['fields'] as $field ) {
			if ( $field['key'] === $key && 'password' !== $field['type'] && isset( $entry['data'][ $key ] ) && ! in_array( $entry['data'][ $key ], array( '', array() ), true ) ) {
				return trim( \Liberonda\Forms\Merge_Tags::format( $entry['data'][ $key ], $field, $entry['lang'] ) );
			}
		}
		return '';
	}

	/** The e-mail address a part writes to: of the chosen field, else of the first that has one. */
	public static function address( array $doc, array $entry, $key ) {
		foreach ( $doc['fields'] as $field ) {
			if ( 'email' === $field['type'] && ( '' === $key || $field['key'] === $key ) && isset( $entry['data'][ $field['key'] ] ) ) {
				$address = \Liberonda\Forms\Mailer::address( $entry['data'][ $field['key'] ] );
				if ( $address ) {
					return $address;
				}
			}
		}
		return '';
	}
}
