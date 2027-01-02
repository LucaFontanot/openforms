<?php
/**
 * Reading telephone numbers.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * From what people type to E.164. The tables are constants of Phone.
 */
trait Phone_Numbers {

	/**
	 * Turns a typed number into E.164. Returns the text unchanged when it cannot.
	 *
	 * @param string $typed   What was typed.
	 * @param string $country Country of a number written without prefix.
	 */
	public static function e164( $typed, $country ): string {
		$text = Countries::digits( (string) $typed );
		$text = (string) preg_replace( '/[\s\x{00A0}\x{202F}\x{200E}\x{200F}\x{061C}]+/u', '', $text );
		$text = (string) preg_replace( '/[\p{Pd}\x{2212}]/u', '-', $text );
		// "(+39) 06" is "+39 06".
		$text = (string) preg_replace( '/^\((\+|00)(\d+)\)/', '$1$2', $text );

		if ( ! preg_match( '~^\+?[0-9().\-/]+$~', $text ) ) {
			return (string) $typed;
		}

		$rules = Countries::get( $country );
		// From North America other countries are dialled with 011.
		if ( $rules && '1' === $rules['phone'] && '011' === substr( $text, 0, 3 ) ) {
			$text = '00' . substr( $text, 3 );
		}

		if ( '+' !== substr( $text, 0, 1 ) && '00' !== substr( $text, 0, 2 ) ) {
			if ( ! $rules ) {
				return (string) $typed;
			}

			return self::domestic( (string) preg_replace( '/\D/', '', $text ), $rules, (string) $typed );
		}

		$skip   = '+' === substr( $text, 0, 1 ) ? 0 : 2;
		$digits = substr( (string) preg_replace( '/\D/', '', $text ), $skip );
		$code   = self::calling_code( $digits );
		if ( '' === $code ) {
			return (string) $typed;
		}
		if ( ! $rules || $rules['phone'] !== $code ) {
			$sharing = array_keys(
				array_filter(
					Countries::index(),
					static function ( $short ) use ( $code ) {
						return $short[0] === $code;
					}
				)
			);
			$main    = array_values( array_intersect( self::MAIN, $sharing ) );
			$rules   = Countries::get( $main ? $main[0] : $sharing[0] );
		}

		$rest = substr( $digits, strlen( $code ) );
		// "+44 (0)20": the bracketed zero is dialled only inside the country.
		if ( '' !== $rules['phone_trunk'] && false !== strpos( $text, '(0)' ) ) {
			$rest = substr( (string) preg_replace( '/\D/', '', str_replace( '(0)', '', $text ) ), $skip + strlen( $code ) );
		}

		return '+' . $code . self::national( $rest, $rules, true );
	}

	/**
	 * A number typed without a plus, in a chosen country. Returns the text as typed when the
	 * result would not fit the country.
	 *
	 * @param string $digits Digits typed.
	 * @param array  $rules  Rules of the country.
	 * @param string $typed  What was typed.
	 */
	private static function domestic( $digits, array $rules, $typed ): string {
		$code  = (string) $rules['phone'];
		$usual = isset( $rules['phone_usual'] ) ? $rules['phone_usual'] : $rules['phone_max'];
		$own   = self::national( $digits, $rules, false );
		$fits  = strlen( $own ) >= $rules['phone_min'] && strlen( $own ) <= $rules['phone_max'];
		$kept  = $fits ? '+' . $code . $own : $typed;

		if ( 0 !== strpos( $digits, $code ) ) {
			// "011" reaches this point only where it is not how one calls abroad.
			return 0 === strpos( $digits, '011' ) && strlen( $own ) > $usual ? $typed : $kept;
		}

		// "39 06 ..." may be the calling code typed without its plus.
		$after  = substr( $digits, strlen( $code ) );
		$rest   = self::national( $after, $rules, true );
		$length = strlen( $rest );
		$other  = $length >= $rules['phone_min'] && $length <= $usual ? '+' . $code . $rest : '';
		if ( '' === $other ) {
			return $kept;
		}

		if ( ! isset( self::USUAL[ $code ] ) ) {
			return strlen( $own ) > $usual ? $other : $kept;
		}

		$pattern = '/^(?:' . self::USUAL[ $code ] . ')$/D';
		$as_own  = 1 === preg_match( $pattern, $own );
		$as_rest = 1 === preg_match( $pattern, $rest );
		if ( $as_own !== $as_rest ) {
			return $as_own ? $kept : $other;
		}
		if ( $as_own ) {
			// Both are usual: only a written trunk prefix tells.
			return '' !== (string) $rules['phone_trunk'] && 0 === strpos( $after, (string) $rules['phone_trunk'] ) ? $other : $typed;
		}

		// Neither is certain: a long one is the code typed twice, otherwise ask.
		return strlen( $own ) > $usual ? $other : $typed;
	}

	/**
	 * Removes what is dialled inside a country but is not part of the number.
	 *
	 * @param string $digits National digits as typed.
	 * @param array  $rules  Rules of the country.
	 * @param bool   $abroad Whether they followed a calling code.
	 */
	private static function national( $digits, array $rules, $abroad ): string {
		$trunk = (string) $rules['phone_trunk'];

		switch ( $rules['phone'] ) {
			case '52':
				// Old mobile prefixes of Mexico.
				if ( $abroad && preg_match( '/^1(\d{10})$/', $digits, $m ) ) {
					return $m[1];
				}
				if ( ! $abroad && preg_match( '/^(?:044|045|01)(\d{10})$/', $digits, $m ) ) {
					return $m[1];
				}
				return $digits;

			case '54':
				return self::argentina( $digits );

			case '375':
				// "8 0" then the area code; "800" numbers start like it.
				if ( preg_match( '/^80([1-9]\d{6,})$/', $digits, $m ) ) {
					return $m[1];
				}
				if ( '0' === substr( $digits, 0, 1 ) ) {
					return substr( $digits, 1 );
				}
				return preg_match( '/^8([1-9]\d{8,})$/', $digits, $m ) ? $m[1] : $digits;

			case '241':
				// Only the nine-digit writing has a prefix; in eight digits the zero is part of the number.
				return preg_match( '/^0\d{8}$/', $digits ) ? substr( $digits, 1 ) : $digits;

			case '250':
				// Fixed lines of Rwanda begin with 06, zero included.
				return preg_match( '/^0(?!6)/', $digits ) ? substr( $digits, 1 ) : $digits;
		}

		if ( '' === $trunk ) {
			return $digits;
		}
		if ( 0 === strpos( $digits, $trunk ) && '0' === $trunk[0] ) {
			return substr( $digits, strlen( $trunk ) );
		}
		if ( '0' === substr( $digits, 0, 1 ) ) {
			return substr( $digits, 1 );
		}
		// A prefix such as 1 or 8 only when the number is longer than usual: some start with it.
		if ( 0 === strpos( $digits, $trunk ) && strlen( $digits ) > strlen( $rules['phone_example'] ) ) {
			return substr( $digits, strlen( $trunk ) );
		}

		return $digits;
	}

	/**
	 * Argentina dials mobiles as area, 15, number; abroad it is 9, area, number.
	 *
	 * @param string $digits National digits as typed.
	 */
	private static function argentina( $digits ): string {
		$digits = ltrim( $digits, '0' );
		$nine   = 13 === strlen( $digits ) && '9' === $digits[0];
		$number = $nine ? substr( $digits, 1 ) : $digits;

		if ( 12 === strlen( $number ) ) {
			// Buenos Aires has an area code of two digits, elsewhere three or four.
			foreach ( '11' === substr( $number, 0, 2 ) ? array( 2 ) : array( 3, 4 ) as $area ) {
				if ( '15' === substr( $number, $area, 2 ) ) {
					return '9' . substr( $number, 0, $area ) . substr( $number, $area + 2 );
				}
			}
		}

		return $digits;
	}

	/**
	 * The calling code a row of digits starts with. Codes never overlap.
	 *
	 * @param string $digits Digits after the plus.
	 */
	private static function calling_code( $digits ): string {
		$codes = array_flip( array_column( Countries::index(), 0 ) );
		for ( $length = 1; $length <= 3; $length++ ) {
			$code = substr( $digits, 0, $length );
			if ( isset( $codes[ $code ] ) ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Countries among the allowed ones where the number has a right length.
	 *
	 * @param string   $number  E.164.
	 * @param string[] $allowed Allowed countries, empty for all.
	 */
	public static function countries_of( $number, array $allowed = array() ): array {
		$digits = substr( (string) $number, 1 );
		$code   = self::calling_code( $digits );
		$length = strlen( $digits ) - strlen( $code );
		$found  = array();

		if ( '' === $code || strlen( $digits ) > 15 ) {
			return $found;
		}

		foreach ( Countries::index() as $country => $rules ) {
			if ( $rules[0] !== $code || ( $allowed && ! in_array( $country, $allowed, true ) ) ) {
				continue;
			}
			// An add-on may have corrected the lengths.
			if ( has_filter( 'liberonda_forms_country' ) ) {
				$data  = Countries::get( $country );
				$rules = array( $code, $data['phone_min'], $data['phone_max'] );
			}
			if ( $length < $rules[1] || $length > $rules[2] ) {
				continue;
			}
			if ( in_array( $country, self::MAIN, true ) ) {
				array_unshift( $found, $country );
			} else {
				$found[] = $country;
			}
		}

		return $found;
	}
}
