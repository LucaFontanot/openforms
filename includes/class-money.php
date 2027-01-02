<?php
/**
 * Amounts of money in words and signs.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Fields\Number;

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
			'EUR' => __( 'Euro (EUR)', 'liberonda-forms' ),
			'USD' => __( 'US dollar (USD)', 'liberonda-forms' ),
			'GBP' => __( 'British pound (GBP)', 'liberonda-forms' ),
			'CHF' => __( 'Swiss franc (CHF)', 'liberonda-forms' ),
			'AED' => __( 'Emirati dirham (AED)', 'liberonda-forms' ),
			'ARS' => __( 'Argentine peso (ARS)', 'liberonda-forms' ),
			'AUD' => __( 'Australian dollar (AUD)', 'liberonda-forms' ),
			'BGN' => __( 'Bulgarian lev (BGN)', 'liberonda-forms' ),
			'BRL' => __( 'Brazilian real (BRL)', 'liberonda-forms' ),
			'CAD' => __( 'Canadian dollar (CAD)', 'liberonda-forms' ),
			'CLP' => __( 'Chilean peso (CLP)', 'liberonda-forms' ),
			'CNY' => __( 'Chinese yuan (CNY)', 'liberonda-forms' ),
			'COP' => __( 'Colombian peso (COP)', 'liberonda-forms' ),
			'CZK' => __( 'Czech koruna (CZK)', 'liberonda-forms' ),
			'DKK' => __( 'Danish krone (DKK)', 'liberonda-forms' ),
			'EGP' => __( 'Egyptian pound (EGP)', 'liberonda-forms' ),
			'HKD' => __( 'Hong Kong dollar (HKD)', 'liberonda-forms' ),
			'HUF' => __( 'Hungarian forint (HUF)', 'liberonda-forms' ),
			'IDR' => __( 'Indonesian rupiah (IDR)', 'liberonda-forms' ),
			'ILS' => __( 'Israeli shekel (ILS)', 'liberonda-forms' ),
			'INR' => __( 'Indian rupee (INR)', 'liberonda-forms' ),
			'ISK' => __( 'Icelandic krona (ISK)', 'liberonda-forms' ),
			'JPY' => __( 'Japanese yen (JPY)', 'liberonda-forms' ),
			'KRW' => __( 'South Korean won (KRW)', 'liberonda-forms' ),
			'MAD' => __( 'Moroccan dirham (MAD)', 'liberonda-forms' ),
			'MXN' => __( 'Mexican peso (MXN)', 'liberonda-forms' ),
			'MYR' => __( 'Malaysian ringgit (MYR)', 'liberonda-forms' ),
			'NGN' => __( 'Nigerian naira (NGN)', 'liberonda-forms' ),
			'NOK' => __( 'Norwegian krone (NOK)', 'liberonda-forms' ),
			'NZD' => __( 'New Zealand dollar (NZD)', 'liberonda-forms' ),
			'PEN' => __( 'Peruvian sol (PEN)', 'liberonda-forms' ),
			'PHP' => __( 'Philippine peso (PHP)', 'liberonda-forms' ),
			'PLN' => __( 'Polish zloty (PLN)', 'liberonda-forms' ),
			'RON' => __( 'Romanian leu (RON)', 'liberonda-forms' ),
			'RSD' => __( 'Serbian dinar (RSD)', 'liberonda-forms' ),
			'SAR' => __( 'Saudi riyal (SAR)', 'liberonda-forms' ),
			'SEK' => __( 'Swedish krona (SEK)', 'liberonda-forms' ),
			'SGD' => __( 'Singapore dollar (SGD)', 'liberonda-forms' ),
			'THB' => __( 'Thai baht (THB)', 'liberonda-forms' ),
			'TRY' => __( 'Turkish lira (TRY)', 'liberonda-forms' ),
			'UAH' => __( 'Ukrainian hryvnia (UAH)', 'liberonda-forms' ),
			'VND' => __( 'Vietnamese dong (VND)', 'liberonda-forms' ),
			'ZAR' => __( 'South African rand (ZAR)', 'liberonda-forms' ),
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
