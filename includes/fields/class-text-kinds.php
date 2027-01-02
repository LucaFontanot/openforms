<?php
/**
 * What a line of text may be asked to hold.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Codes with a check digit are checked with it, so a wrong digit is found. Nothing is looked up:
 * a code can be well written and belong to nobody.
 */
class Text_Kinds {

	/** Format of the VAT number of each country, without the country in front. */
	const VAT = array(
		'AT' => 'U\d{8}',
		'BE' => '[01]\d{9}',
		'BG' => '\d{9,10}',
		'CH' => 'E\d{9}(?:MWST|TVA|IVA)?',
		'CY' => '\d{8}[A-Z]',
		'CZ' => '\d{8,10}',
		'DE' => '\d{9}',
		'DK' => '\d{8}',
		'EE' => '\d{9}',
		'EL' => '\d{9}',
		'ES' => '[A-Z0-9]\d{7}[A-Z0-9]',
		'FI' => '\d{8}',
		'FR' => '[A-HJ-NP-Z0-9]{2}\d{9}',
		'GB' => '\d{9}(?:\d{3})?|(?:GD|HA)\d{3}',
		'HR' => '\d{11}',
		'HU' => '\d{8}',
		'IE' => '\d[A-Z0-9+*]\d{5}[A-Z]{1,2}',
		'IT' => '\d{11}',
		'LT' => '\d{9}(?:\d{3})?',
		'LU' => '\d{8}',
		'LV' => '\d{11}',
		'MT' => '\d{8}',
		'NL' => '\d{9}B\d{2}',
		'PL' => '\d{10}',
		'PT' => '\d{9}',
		'RO' => '\d{2,10}',
		'SE' => '\d{10}01',
		'SI' => '\d{8}',
		'SK' => '\d{10}',
	);

	/** Countries whose tax code is known here. */
	const TAX = array( 'IT', 'ES', 'FR', 'DE', 'PT' );

	/** Kind => name. */
	public static function names(): array {
		return array(
			''        => __( 'Anything', 'liberonda-forms' ),
			'letters' => __( 'Letters only', 'liberonda-forms' ),
			'digits'  => __( 'Digits only', 'liberonda-forms' ),
			'alnum'   => __( 'Letters and digits only', 'liberonda-forms' ),
			'iban'    => __( 'Bank account (IBAN)', 'liberonda-forms' ),
			'vat'     => __( 'VAT number', 'liberonda-forms' ),
			'tax'     => __( 'Tax code of a person', 'liberonda-forms' ),
			'pattern' => __( 'My own pattern', 'liberonda-forms' ),
		);
	}

	/** Whether a kind is a code, written in many ways and kept in one. */
	public static function is_code( $kind ): bool {
		return in_array( $kind, array( 'iban', 'vat', 'tax' ), true );
	}

	/** A code in capital letters, without spaces and signs. */
	public static function compact( $text ): string {
		return strtoupper( (string) preg_replace( '/[\s.\-\/\x{00A0}]+/u', '', (string) $text ) );
	}

	/**
	 * What the script can check, as a regular expression both languages read, or nothing.
	 *
	 * @param string $kind Kind.
	 */
	public static function shape( $kind ): string {
		$shapes = array(
			'letters' => "^[\\p{L}\\p{M} '’.\\-]+$",
			'digits'  => '^[0-9]+$',
			'alnum'   => '^[\p{L}\p{M}\p{N}]+$',
			'iban'    => '^[A-Za-z]{2}[ .\-]?[0-9]{2}[A-Za-z0-9 .\-]{11,45}$',
			'vat'     => '^[A-Za-z0-9+* .\-\/]{4,24}$',
			'tax'     => '^[A-Za-z0-9 .\-\/]{4,30}$',
		);

		return isset( $shapes[ $kind ] ) ? $shapes[ $kind ] : '';
	}

	/**
	 * What is wrong with a text, or nothing.
	 *
	 * @param string $text    Text; a code is compact.
	 * @param string $kind    Kind.
	 * @param string $country Country of a code, or empty for any.
	 */
	public static function wrong( $text, $kind, $country = '' ): string {
		$right = true;
		if ( 'iban' === $kind ) {
			$right = self::iban( $text );
		} elseif ( 'vat' === $kind ) {
			$right = self::vat( $text, $country );
		} elseif ( 'tax' === $kind ) {
			$right = self::tax( $text, $country );
		} elseif ( '' !== self::shape( $kind ) ) {
			$right = 1 === preg_match( '/' . self::shape( $kind ) . '/Du', $text );
		}

		return $right ? '' : self::message( $kind );
	}

	/** What to say of a text that is not of a kind. */
	public static function message( $kind ): string {
		switch ( $kind ) {
			case 'letters':
				return __( 'Use letters only.', 'liberonda-forms' );
			case 'digits':
				return __( 'Use digits only.', 'liberonda-forms' );
			case 'alnum':
				return __( 'Use letters and digits only, without spaces.', 'liberonda-forms' );
			case 'iban':
				return __( 'Check the IBAN: a letter or a digit is wrong.', 'liberonda-forms' );
			case 'vat':
				return __( 'Check the VAT number.', 'liberonda-forms' );
			case 'tax':
				return __( 'Check the tax code.', 'liberonda-forms' );
		}

		return __( 'Write it in the form that is asked.', 'liberonda-forms' );
	}

	/** Whether an expression of the owner can be used. */
	public static function usable( $pattern ): bool {
		return null !== self::matches( $pattern, '' );
	}

	/**
	 * Whether a whole text follows an expression of the owner. Some expressions take ages with
	 * some texts, so PHP gives up early: null when it did, or when the expression is wrong.
	 *
	 * @param string $pattern Expression, without delimiters.
	 * @param string $text    Text.
	 * @return bool|null
	 */
	public static function matches( $pattern, $text ) {
		$before = array();
		foreach ( array(
			'pcre.jit'             => '0',
			'pcre.backtrack_limit' => '50000',
			'pcre.recursion_limit' => '5000',
		) as $name => $value ) {
			$before[ $name ] = ini_set( $name, $value ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- put back below.
		}
		// The delimiter is a sign that no cleaned text holds.
		$found = @preg_match( "\x01^(?:" . $pattern . ")\$\x01Du", (string) $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a wrong expression warns.
		foreach ( $before as $name => $value ) {
			if ( false !== $value ) {
				ini_set( $name, $value ); // phpcs:ignore WordPress.PHP.IniSet.Risky
			}
		}

		return false === $found ? null : 1 === $found;
	}

	/** Whether a text holds the number of a payment card. */
	public static function has_card( $text ): bool {
		preg_match_all( '/(?<![0-9])(?:[0-9][ .\-]?){12,18}[0-9](?![0-9])/', (string) $text, $found );
		foreach ( $found[0] as $one ) {
			$digits = (string) preg_replace( '/\D/', '', $one );
			// The first digit of the cards in use, and no row of equal digits.
			if ( preg_match( '/^[2-6]/', $digits ) && ! preg_match( '/^(\d)\1+$/', $digits ) && self::luhn( $digits ) ) {
				return true;
			}
		}

		return false;
	}

	/** The check digit of cards, of Italian VAT numbers and of French companies. */
	private static function luhn( $digits ): bool {
		$sum = 0;
		foreach ( array_reverse( str_split( $digits ) ) as $i => $digit ) {
			$n    = (int) $digit * ( $i % 2 ? 2 : 1 );
			$sum += $n > 9 ? $n - 9 : $n;
		}

		return 0 === $sum % 10;
	}

	private static function iban( $text ): bool {
		if ( ! preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $text ) ) {
			return false;
		}
		$rest = 0;
		foreach ( str_split( substr( $text, 4 ) . substr( $text, 0, 4 ) ) as $sign ) {
			$rest = ctype_digit( $sign ) ? ( $rest * 10 + (int) $sign ) % 97 : ( $rest * 100 + ord( $sign ) - 55 ) % 97;
		}

		return 1 === $rest;
	}

	private static function vat( $text, $country ): bool {
		if ( preg_match( '/^([A-Z]{2})(.+)$/D', $text, $m ) ) {
			$prefix = 'GR' === $m[1] ? 'EL' : $m[1];
			if ( isset( self::VAT[ $prefix ] ) && ( '' === $country || $prefix === $country ) && preg_match( '/^(?:' . self::VAT[ $prefix ] . ')$/D', $m[2] ) ) {
				return self::vat_digits( $prefix, $m[2] );
			}
		}
		if ( '' !== $country ) {
			return isset( self::VAT[ $country ] ) && preg_match( '/^(?:' . self::VAT[ $country ] . ')$/D', $text ) && self::vat_digits( $country, $text );
		}

		return 1 === preg_match( '/^[A-Z0-9]{4,20}$/D', $text ) && 1 === preg_match( '/\d{2}/', $text );
	}

	private static function vat_digits( $country, $text ): bool {
		switch ( $country ) {
			case 'IT':
				return self::luhn( $text ) && '00000000000' !== $text;
			case 'ES':
				return self::spanish( $text );
			case 'PT':
				return self::portuguese( $text );
			case 'DE':
				return self::iso_11_10( $text );
			case 'FR':
				if ( ! ctype_digit( $text ) ) {
					return true;
				}
				return (int) substr( $text, 0, 2 ) === ( 12 + 3 * ( (int) substr( $text, 2 ) % 97 ) ) % 97;
		}

		return true;
	}

	private static function tax( $text, $country ): bool {
		switch ( $country ) {
			case 'IT':
				return self::italian( $text );
			case 'ES':
				return 1 === preg_match( '/^[0-9XYZKLM]/', $text ) && self::spanish( $text );
			case 'PT':
				return 1 === preg_match( '/^\d{9}$/D', $text ) && self::portuguese( $text );
			case 'DE':
				return 1 === preg_match( '/^[1-9]\d{10}$/D', $text ) && self::iso_11_10( $text );
			case 'FR':
				return 1 === preg_match( '/^[0-3]\d{12}$/D', $text );
		}

		return 1 === preg_match( '/^[A-Z0-9]{4,20}$/D', $text );
	}

	/** Codice fiscale. Letters in place of digits tell apart people with the same code. */
	private static function italian( $text ): bool {
		if ( ! preg_match( '/^[A-Z]{6}[0-9LMNP-V]{2}[ABCDEHLMPRST][0-9LMNP-V]{2}[A-Z][0-9LMNP-V]{3}[A-Z]$/D', $text ) ) {
			return false;
		}
		$odd = array( 1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23 );
		$sum = 0;
		for ( $i = 0; $i < 15; $i++ ) {
			$n    = ctype_digit( $text[ $i ] ) ? (int) $text[ $i ] : ord( $text[ $i ] ) - 65;
			$sum += $i % 2 ? $n : $odd[ $n ];
		}

		return chr( 65 + $sum % 26 ) === $text[15];
	}

	/** DNI, NIE and the number of a company. */
	private static function spanish( $text ): bool {
		if ( preg_match( '/^([0-9XYZKLM])(\d{7})([A-Z])$/D', $text, $m ) ) {
			$first = str_replace( array( 'X', 'Y', 'Z', 'K', 'L', 'M' ), array( '0', '1', '2', '', '', '' ), $m[1] );
			return 'TRWAGMYFPDXBNJZSQVHLCKE'[ (int) ( $first . $m[2] ) % 23 ] === $m[3];
		}
		if ( ! preg_match( '/^[ABCDEFGHJNPQRSUVW](\d{7})([0-9A-J])$/D', $text, $m ) ) {
			return false;
		}
		$sum = 0;
		foreach ( str_split( $m[1] ) as $i => $digit ) {
			$n    = (int) $digit * ( $i % 2 ? 1 : 2 );
			$sum += $n > 9 ? $n - 9 : $n;
		}
		$check = ( 10 - $sum % 10 ) % 10;

		return (string) $check === $m[2] || 'JABCDEFGHI'[ $check ] === $m[2];
	}

	private static function portuguese( $text ): bool {
		$sum = 0;
		for ( $i = 0; $i < 8; $i++ ) {
			$sum += (int) $text[ $i ] * ( 9 - $i );
		}
		$check = 11 - $sum % 11;

		return ( $check > 9 ? 0 : $check ) === (int) $text[8];
	}

	/** The German check digit. */
	private static function iso_11_10( $text ): bool {
		$product = 10;
		$last    = strlen( $text ) - 1;
		for ( $i = 0; $i < $last; $i++ ) {
			$sum     = ( (int) $text[ $i ] + $product ) % 10;
			$product = ( 2 * ( $sum ? $sum : 10 ) ) % 11;
		}
		$check = 11 - $product;

		return ( 10 === $check ? 0 : $check ) === (int) $text[ $last ];
	}
}
