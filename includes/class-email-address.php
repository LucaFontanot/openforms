<?php
/**
 * One stored and one readable form of an e-mail address.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * International domains are stored in punycode and shown in their own letters.
 *
 * Email_Address::stored() is the form that goes in the database: convert with it whatever is
 * typed to search, export, erase or count. Email_Address::readable() is the form people see.
 * The intl extension is not used, so every host gives the same result.
 */
class Email_Address {

	/**
	 * The stored form: a domain in other letters becomes punycode. Anything else is returned
	 * as it is, without outer spaces.
	 *
	 * @param mixed $address Address.
	 */
	public static function stored( $address ): string {
		$address = is_string( $address ) ? trim( $address ) : '';
		$at      = strrpos( $address, '@' );
		if ( false === $at ) {
			return $address;
		}

		$domain = substr( $address, $at + 1 );
		if ( ! preg_match( '/[^\x00-\x7F]/', $domain ) || preg_match( '/[\s\x00-\x1F]/', $domain ) || ! preg_match( '//u', $domain ) ) {
			return $address;
		}

		// The dots of Chinese and Japanese keyboards.
		$domain = str_replace( array( '。', '．', '｡' ), '.', $domain );
		if ( class_exists( '\Normalizer' ) ) {
			// Full-width and other look-alike letters become the ordinary ones.
			$domain = (string) \Normalizer::normalize( $domain, \Normalizer::FORM_KC );
		} elseif ( self::compatibility( '@' . $domain ) ) {
			// Without intl they would give another domain: the address stays and is refused.
			return $address;
		}
		$domain = function_exists( 'mb_strtolower' ) ? mb_strtolower( $domain, 'UTF-8' ) : strtolower( $domain );

		$labels = array();
		foreach ( explode( '.', $domain ) as $label ) {
			if ( preg_match( '/[^\x00-\x7F]/', $label ) ) {
				$code = self::encode( $label );
				if ( '' === $code ) {
					return $address;
				}
				$label = 'xn--' . $code;
			}
			$labels[] = $label;
		}

		return substr( $address, 0, $at + 1 ) . implode( '.', $labels );
	}

	/**
	 * Whether a domain holds full-width or other look-alike letters, which only intl can read.
	 *
	 * @param string $address Address.
	 */
	public static function compatibility( $address ): bool {
		$domain = str_replace( array( '。', '．', '｡' ), '.', (string) substr( (string) strrchr( (string) $address, '@' ), 1 ) );

		return 1 === preg_match( '/[\x{2100}-\x{214F}\x{2460}-\x{24FF}\x{FB00}-\x{FB06}\x{FF00}-\x{FFEF}\x{1D400}-\x{1D7FF}]/u', $domain );
	}

	/**
	 * The readable form: punycode labels in their own letters.
	 *
	 * @param mixed $address Address.
	 */
	public static function readable( $address ): string {
		$address = is_string( $address ) ? $address : '';
		$at      = strrpos( $address, '@' );
		if ( false === $at || false === stripos( substr( $address, $at ), 'xn--' ) ) {
			return $address;
		}

		$labels = explode( '.', substr( $address, $at + 1 ) );
		foreach ( $labels as $i => $label ) {
			if ( 0 !== stripos( $label, 'xn--' ) || strlen( $label ) > 63 ) {
				continue;
			}
			$code  = strtolower( substr( $label, 4 ) );
			$plain = self::decode( $code );
			// Only what converts back to the same label, so that both forms always agree.
			if ( preg_match( '/^[\p{L}\p{M}\p{N}\p{So}\-]+$/u', $plain ) && self::encode( $plain ) === $code ) {
				$labels[ $i ] = $plain;
			}
		}

		return substr( $address, 0, $at + 1 ) . implode( '.', $labels );
	}

	/**
	 * Punycode of one label (RFC 3492), without "xn--". Empty when too long.
	 *
	 * @param string $label UTF-8 label.
	 */
	private static function encode( $label ): string {
		if ( '' === $label || strlen( $label ) > 252 || ! preg_match_all( '/./su', $label, $found ) ) {
			return '';
		}

		$points = array();
		$output = '';
		foreach ( $found[0] as $char ) {
			$bytes = array_values( unpack( 'C*', $char ) );
			$point = 1 === count( $bytes ) ? $bytes[0] : $bytes[0] & ( 0xFF >> ( count( $bytes ) + 1 ) );
			foreach ( array_slice( $bytes, 1 ) as $byte ) {
				$point = ( $point << 6 ) | ( $byte & 0x3F );
			}
			$points[] = $point;
			if ( $point < 128 ) {
				$output .= chr( $point );
			}
		}

		$basic   = strlen( $output );
		$handled = $basic;
		$output .= $basic ? '-' : '';
		$n       = 128;
		$delta   = 0;
		$bias    = 72;
		$total   = count( $points );

		while ( $handled < $total ) {
			$next = PHP_INT_MAX;
			foreach ( $points as $point ) {
				if ( $point >= $n && $point < $next ) {
					$next = $point;
				}
			}
			$delta += ( $next - $n ) * ( $handled + 1 );
			$n      = $next;

			foreach ( $points as $point ) {
				if ( $point < $n ) {
					++$delta;
				}
				if ( $point !== $n ) {
					continue;
				}
				$q = $delta;
				for ( $k = 36; ; $k += 36 ) {
					$t = min( 26, max( 1, $k - $bias ) );
					if ( $q < $t ) {
						break;
					}
					$output .= self::digit( $t + ( $q - $t ) % ( 36 - $t ) );
					$q       = intdiv( $q - $t, 36 - $t );
				}
				$output .= self::digit( $q );
				$bias    = self::adapt( $delta, $handled + 1, $handled === $basic );
				$delta   = 0;
				++$handled;
			}
			++$delta;
			++$n;
		}

		return strlen( $output ) <= 59 ? $output : '';
	}

	/**
	 * The label behind punycode, empty when it is not valid.
	 *
	 * @param string $code Lower case punycode without "xn--".
	 */
	private static function decode( $code ): string {
		if ( ! preg_match( '/^[a-z0-9\-]{1,59}$/D', $code ) ) {
			return '';
		}

		$split  = strrpos( $code, '-' );
		$points = $split ? array_map( 'ord', str_split( substr( $code, 0, $split ) ) ) : array();
		$in     = $split ? $split + 1 : 0;
		$length = strlen( $code );
		$n      = 128;
		$i      = 0;
		$bias   = 72;

		while ( $in < $length ) {
			$before = $i;
			$weight = 1;
			for ( $k = 36; ; $k += 36 ) {
				if ( $in >= $length ) {
					return '';
				}
				$char  = $code[ $in++ ];
				$digit = ctype_digit( $char ) ? (int) $char + 26 : ord( $char ) - 97;
				if ( $digit < 0 ) {
					return '';
				}
				$i += $digit * $weight;
				$t  = min( 26, max( 1, $k - $bias ) );
				// No real label comes near this: stops overflow.
				if ( $i > 0x7FFFFFF ) {
					return '';
				}
				if ( $digit < $t ) {
					break;
				}
				$weight *= 36 - $t;
				if ( $weight > 0x7FFFFFF ) {
					return '';
				}
			}
			$count = count( $points ) + 1;
			$bias  = self::adapt( $i - $before, $count, 0 === $before );
			$n    += intdiv( $i, $count );
			$i    %= $count;
			if ( $n > 0x10FFFF || ( $n >= 0xD800 && $n <= 0xDFFF ) ) {
				return '';
			}
			array_splice( $points, $i++, 0, array( $n ) );
		}

		$text = '';
		foreach ( $points as $point ) {
			$text .= html_entity_decode( '&#' . $point . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		return $text;
	}

	/**
	 * The character of a punycode digit.
	 *
	 * @param int $digit 0 to 35.
	 */
	private static function digit( $digit ): string {
		return chr( $digit < 26 ? 97 + $digit : 22 + $digit );
	}

	/**
	 * Bias adaptation of RFC 3492.
	 *
	 * @param int  $delta Delta.
	 * @param int  $count Characters so far.
	 * @param bool $first Whether it is the first one.
	 */
	private static function adapt( $delta, $count, $first ): int {
		$delta  = intdiv( $delta, $first ? 700 : 2 );
		$delta += intdiv( $delta, $count );
		for ( $k = 0; $delta > 455; $k += 36 ) {
			$delta = intdiv( $delta, 35 );
		}

		return $k + intdiv( 36 * $delta, $delta + 38 );
	}
}
