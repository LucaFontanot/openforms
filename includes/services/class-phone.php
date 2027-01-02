<?php
/**
 * Phone numbers as SMS services want them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Phone numbers as SMS services want them.
 *
 * @internal
 */
class Phone {

	/** "+39 347 123 4567" or "0039 347..." as +393471234567. */
	public static function clean( $number ) {
		$number = trim( (string) $number );
		$plus   = '+' === substr( $number, 0, 1 );
		$digits = (string) preg_replace( '/\D+/', '', $number );
		if ( ! $plus && 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			$plus   = true;
		}
		return ( $plus ? '+' : '' ) . $digits;
	}

	/** An international number, or an error that says what to do. */
	public static function international( $number ) {
		$clean = self::clean( $number );
		return preg_match( '/^\+[1-9]\d{6,14}$/', $clean ) ? $clean : new \WP_Error( 'liberonda_forms_phone', __( 'The phone number has no country prefix, such as +39. Switch on the country choice of the phone field.', 'liberonda-forms' ), array( 'retry' => false ) );
	}

	/**
	 * Whether one more text may go to a number. A form is open to everybody, and messages cost money:
	 * nobody should be able to make the site call an expensive number again and again.
	 */
	public static function allowed( $number ) {
		/**
		 * Most texts to the same number in a day.
		 *
		 * @param int    $most   50.
		 * @param string $number Number.
		 */
		$most = (int) \Liberonda\Forms\Submission::filtered( 'liberonda_forms_texts_per_number', 50, $number );
		if ( Counter::attempt( 'text' . md5( Counter::hash( $number ) ), $most, DAY_IN_SECONDS ) ) {
			return true;
		}
		return new \WP_Error( 'liberonda_forms_phone_limit', __( 'Not sent: this number has had too many texts today.', 'liberonda-forms' ), array( 'retry' => false ) );
	}
}
