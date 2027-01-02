<?php
/**
 * Discount codes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * They live in the settings of the form and never reach the page: the site is asked about one code
 * at a time.
 *
 * @internal
 */
class Codes {

	/** A code as it is compared: capitals, no spaces. */
	public static function plain( $code ) {
		$code = is_scalar( $code ) ? strtoupper( (string) $code ) : '';
		return substr( (string) preg_replace( '/[^A-Z0-9_-]+/', '', $code ), 0, 40 );
	}

	/** The code somebody typed, among those of the form. */
	public static function find( array $set, $typed ) {
		$typed = self::plain( $typed );
		foreach ( '' === $typed || empty( $set['codes'] ) ? array() : $set['codes'] as $item ) {
			if ( hash_equals( $item['code'], $typed ) ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Why a code does not count, or ''.
	 *
	 * @param array|null $item    Code of the form.
	 * @param int        $form_id Form.
	 * @param int        $units   Amount before the discount.
	 * @param string     $code    Currency.
	 * @param string     $lang    Locale.
	 */
	public static function refusal( $item, $form_id, $units, $code, $lang = '' ) {
		if ( ! $item || '' === $item['value'] ) {
			return __( 'This discount code does not exist.', 'liberonda-forms' );
		}
		$today = wp_date( 'Y-m-d' );
		if ( '' !== $item['from'] && $today < $item['from'] ) {
			return __( 'This discount code cannot be used yet.', 'liberonda-forms' );
		}
		if ( '' !== $item['until'] && $today > $item['until'] ) {
			return __( 'This discount code has expired.', 'liberonda-forms' );
		}
		$least = '' === $item['minimum'] ? 0 : (int) Units::of( $item['minimum'], $code );
		if ( $units < $least ) {
			/* translators: %s: amount. */
			return sprintf( __( 'This discount code needs a total of at least %s.', 'liberonda-forms' ), Units::show( $least, $code, $lang ) );
		}
		if ( $item['limit'] && $form_id && Store::used( $form_id, $item['code'] ) >= $item['limit'] ) {
			return __( 'This discount code has been used up.', 'liberonda-forms' );
		}
		return '';
	}

	/** What it takes off. */
	public static function off( array $item, $units, $code ) {
		return min( $units, 'percent' === $item['kind'] ? Units::share( $units, Units::points( $item['value'] ) ) : (int) Units::of( $item['value'], $code ) );
	}
}
