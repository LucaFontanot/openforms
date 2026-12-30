<?php
/**
 * Amounts of money in words and signs.
 *
 * @package OpenForms
 */

namespace OpenForms;

use OpenForms\Fields\Number;

defined( 'ABSPATH' ) || exit;

/**
 * Currencies, their signs and where each language puts them.
 */
class Money {

	const SIGNS = array(
		'EUR' => '€',
		'USD' => '$',
		'GBP' => '£',
		'JPY' => '¥',
		'CNY' => 'CN¥',
		'INR' => '₹',
		'KRW' => '₩',
		'BRL' => 'R$',
		'CAD' => 'CA$',
		'AUD' => 'A$',
		'NZD' => 'NZ$',
		'MXN' => 'MX$',
		'PLN' => 'zł',
		'CZK' => 'Kč',
		'HUF' => 'Ft',
		'TRY' => '₺',
		'UAH' => '₴',
		'ILS' => '₪',
		'VND' => '₫',
		'PHP' => '₱',
		'NGN' => '₦',
	);

	/** Currencies without cents, as payment services count them. */
	const WHOLE = array( 'JPY', 'KRW', 'VND', 'CLP', 'ISK', 'PYG', 'UGX', 'XAF', 'XOF', 'XPF' );

	/**
	 * Code => name, for a list in the panel.
	 *
	 * @return array
	 */
	public static function currencies() {
		return array(
			'EUR' => __( 'Euro (EUR)', 'openforms' ),
			'USD' => __( 'US dollar (USD)', 'openforms' ),
			'GBP' => __( 'British pound (GBP)', 'openforms' ),
			'CHF' => __( 'Swiss franc (CHF)', 'openforms' ),
			'AED' => __( 'Emirati dirham (AED)', 'openforms' ),
			'ARS' => __( 'Argentine peso (ARS)', 'openforms' ),
			'AUD' => __( 'Australian dollar (AUD)', 'openforms' ),
			'BGN' => __( 'Bulgarian lev (BGN)', 'openforms' ),
			'BRL' => __( 'Brazilian real (BRL)', 'openforms' ),
			'CAD' => __( 'Canadian dollar (CAD)', 'openforms' ),
			'CLP' => __( 'Chilean peso (CLP)', 'openforms' ),
			'CNY' => __( 'Chinese yuan (CNY)', 'openforms' ),
			'COP' => __( 'Colombian peso (COP)', 'openforms' ),
			'CZK' => __( 'Czech koruna (CZK)', 'openforms' ),
			'DKK' => __( 'Danish krone (DKK)', 'openforms' ),
			'EGP' => __( 'Egyptian pound (EGP)', 'openforms' ),
			'HKD' => __( 'Hong Kong dollar (HKD)', 'openforms' ),
			'HUF' => __( 'Hungarian forint (HUF)', 'openforms' ),
			'IDR' => __( 'Indonesian rupiah (IDR)', 'openforms' ),
			'ILS' => __( 'Israeli shekel (ILS)', 'openforms' ),
			'INR' => __( 'Indian rupee (INR)', 'openforms' ),
			'ISK' => __( 'Icelandic krona (ISK)', 'openforms' ),
			'JPY' => __( 'Japanese yen (JPY)', 'openforms' ),
			'KRW' => __( 'South Korean won (KRW)', 'openforms' ),
			'MAD' => __( 'Moroccan dirham (MAD)', 'openforms' ),
			'MXN' => __( 'Mexican peso (MXN)', 'openforms' ),
			'MYR' => __( 'Malaysian ringgit (MYR)', 'openforms' ),
			'NGN' => __( 'Nigerian naira (NGN)', 'openforms' ),
			'NOK' => __( 'Norwegian krone (NOK)', 'openforms' ),
			'NZD' => __( 'New Zealand dollar (NZD)', 'openforms' ),
			'PEN' => __( 'Peruvian sol (PEN)', 'openforms' ),
			'PHP' => __( 'Philippine peso (PHP)', 'openforms' ),
			'PLN' => __( 'Polish zloty (PLN)', 'openforms' ),
			'RON' => __( 'Romanian leu (RON)', 'openforms' ),
			'RSD' => __( 'Serbian dinar (RSD)', 'openforms' ),
			'SAR' => __( 'Saudi riyal (SAR)', 'openforms' ),
			'SEK' => __( 'Swedish krona (SEK)', 'openforms' ),
			'SGD' => __( 'Singapore dollar (SGD)', 'openforms' ),
			'THB' => __( 'Thai baht (THB)', 'openforms' ),
			'TRY' => __( 'Turkish lira (TRY)', 'openforms' ),
			'UAH' => __( 'Ukrainian hryvnia (UAH)', 'openforms' ),
			'VND' => __( 'Vietnamese dong (VND)', 'openforms' ),
			'ZAR' => __( 'South African rand (ZAR)', 'openforms' ),
		);
	}

	/**
	 * A currency code, or the euro.
	 *
	 * @param mixed $code Code.
	 * @return string
	 */
	public static function code( $code ) {
		$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';
		return preg_match( '/^[A-Z]{3}$/D', $code ) ? $code : 'EUR';
	}

	/**
	 * Where the number stands beside the sign: "€%s" or "%s €".
	 *
	 * @param string $code Currency.
	 * @param string $lang Locale.
	 * @return string With one %s.
	 */
	public static function pattern( $code, $lang ) {
		$sign = isset( self::SIGNS[ $code ] ) ? self::SIGNS[ $code ] : $code;
		// Letters need a space: "CHF 10".
		$gap = preg_match( '/[A-Za-z]$/', $sign ) ? "\u{00A0}" : '';
		if ( preg_match( '/^(en|ja|zh|ko|hi|th|ga|mt|cy)(_|$)/', $lang ) ) {
			return $sign . $gap . '%s';
		}
		if ( preg_match( '/^(nl|pt_BR|de_(CH|AT|LI)|it_CH|es_(MX|AR|CO|CL|PE|EC|UY|PR|GT|DO)|tr|nb|nn|da)/', $lang ) ) {
			return $sign . "\u{00A0}" . '%s';
		}
		return '%s' . "\u{00A0}" . $sign;
	}

	/**
	 * An amount as people of a language write it.
	 *
	 * @param string $amount Decimal with a point.
	 * @param string $code   Currency.
	 * @param string $lang   Locale.
	 * @return string
	 */
	public static function show( $amount, $code, $lang ) {
		if ( ! is_scalar( $amount ) || ! preg_match( Logic::DECIMAL, (string) $amount ) ) {
			return '';
		}
		return self::put( self::pattern( $code, $lang ), (string) $amount, $lang );
	}

	/**
	 * A number with the signs of a language inside a pattern, the minus first.
	 *
	 * @param string $pattern Text with %s.
	 * @param string $number  Decimal with a point.
	 * @param string $lang    Locale.
	 * @return string
	 */
	public static function put( $pattern, $number, $lang ) {
		$minus = '-' === $number[0] ? '-' : '';
		return $minus . str_replace( '%s', Number::show( ltrim( $number, '-' ), $lang, true ), $pattern );
	}

	/**
	 * Decimal places of a currency.
	 *
	 * @param string $code Currency.
	 * @return int
	 */
	public static function decimals( $code ) {
		return in_array( $code, self::WHOLE, true ) ? 0 : 2;
	}
}
