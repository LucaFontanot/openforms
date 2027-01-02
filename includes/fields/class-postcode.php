<?php
/**
 * Postal code.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * Checked against the rule of its country.
 */
class Postcode extends Regional {

	/** Type key. */
	public function type(): string {
		return 'postcode';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Postal code', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'postcode';
	}

	/**
	 * Upper case, separators where the fixed country puts them.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = substr( self::figures( $raw ), 0, 40 );
		$code = empty( $field['country_field'] ) && ! empty( $field['country'] ) ? Countries::postcode( $field['country'], $text ) : '';

		return '' !== $code ? $code : $text;
	}

	/**
	 * The rule of the country, a loose one when there is none.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$data = Countries::get( self::applies( $field, $ctx ) );

		if ( ! empty( $data['postcode']['regex'] ) ) {
			if ( '' !== Countries::postcode( self::applies( $field, $ctx ), $value ) ) {
				return array();
			}
			/* translators: %s: example of a postal code. */
			$message = sprintf( __( 'Check the postal code. Example: %s.', 'liberonda-forms' ), $data['postcode']['example'] );
		} elseif ( preg_match( '/^[\p{L}\p{N} \-]{2,12}$/u', $value ) ) {
			return array();
		} else {
			$message = __( 'Check the postal code: 2 to 12 letters, digits, spaces or dashes.', 'liberonda-forms' );
		}

		return array( 'invalid' => $this->error( $field, 'invalid', $message ) );
	}

	/**
	 * A text input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return $this->input( 'text', $field, $value, $ctx, array( 'autocomplete' => 'postal-code', 'maxlength' => 20 ) );
	}
}
