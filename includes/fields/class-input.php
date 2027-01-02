<?php
/**
 * Shared base of the field types that are not plain text.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Cleaning of raw input, the required check and the HTML of one control.
 */
abstract class Input extends Field {

	/** Longest text ever kept, far above any sensible limit. */
	const CAP = 100000;

	/**
	 * Raw input as clean UTF-8 text, empty for anything that is not text.
	 *
	 * @param mixed $raw   Raw value.
	 * @param bool  $lines Whether line breaks stay.
	 */
	protected static function clean( $raw, $lines = false ): string {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			$raw = (string) $raw;
		}
		if ( ! is_string( $raw ) ) {
			return '';
		}

		$text = substr( $raw, 0, self::CAP );
		// Schema keeps the good bytes on every supported version of WordPress.
		if ( ! preg_match( '//u', $text ) ) {
			$text = Schema::text( $text );
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );

		if ( ! $lines ) {
			$text = (string) preg_replace( '/[\t\n]+/', ' ', $text );
		}

		return trim( $text );
	}

	/**
	 * Clean text where only digits are meant: those of every script become 0-9.
	 *
	 * @param mixed $raw Raw value.
	 */
	protected static function figures( $raw ): string {
		return Countries::digits( self::clean( $raw ) );
	}

	/**
	 * The main value of a control that shares its name with a second one.
	 *
	 * With a confirmation or an "other" text the first control is named [value].
	 *
	 * @param mixed $raw Raw value.
	 * @return mixed
	 */
	protected static function main( $raw ) {
		if ( is_array( $raw ) ) {
			return isset( $raw['value'] ) ? $raw['value'] : '';
		}

		return $raw;
	}

	/**
	 * Characters in a text.
	 *
	 * @param string $text Text.
	 */
	protected static function length( $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : (int) preg_match_all( '/./su', (string) $text );
	}

	/**
	 * Escapes a value so that the browser shows exactly what was typed, entities included.
	 *
	 * @param mixed $value Value.
	 */
	protected static function val( $value ): string {
		return is_scalar( $value ) ? htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) : '';
	}

	/**
	 * HTML attributes. True prints the name alone, false and empty text nothing.
	 *
	 * @param array $attributes Name => value.
	 */
	protected static function html_attrs( array $attributes ): string {
		$html = '';
		foreach ( $attributes as $name => $value ) {
			if ( true === $value ) {
				$html .= ' ' . $name;
			} elseif ( false !== $value && null !== $value && '' !== $value ) {
				$html .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
			}
		}

		return $html;
	}

	/**
	 * One input element.
	 *
	 * @param string $type  Input type.
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 * @param array  $ctx   Context of control().
	 * @param array  $extra Further attributes.
	 * @param string $part  Part of a composed value.
	 */
	protected function input( $type, array $field, $value, array $ctx, array $extra = array(), $part = '' ): string {
		$extra = array_filter( $extra, 'strlen' ) + array( 'class' => 'lbf-input' );

		return '<input type="' . esc_attr( $type ) . '" ' . trim( $this->attrs( $field, $ctx, $extra, $part ) )
			. ' value="' . self::val( $value ) . '">';
	}

	/**
	 * Cleans one line of text.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return self::clean( $raw );
	}

	/**
	 * Whether nothing was filled in.
	 *
	 * @param mixed $value Canonical value.
	 */
	public function is_empty( $value ): bool {
		return '' === $value || null === $value || array() === $value;
	}

	/**
	 * Required check first, then the checks of the type.
	 *
	 * @param mixed $value Canonical value.
	 * @param array $field Field.
	 * @param array $ctx   Context of validate().
	 */
	public function validate( $value, array $field, array $ctx ): array {
		if ( $this->is_empty( $value ) ) {
			return empty( $ctx['required'] ) ? array() : array( 'required' => $this->error( $field, 'required', $this->missing() ) );
		}

		return $this->check( $value, $field, $ctx );
	}

	/**
	 * What to say when a required value is missing.
	 */
	protected function missing(): string {
		return __( 'Fill in this field.', 'liberonda-forms' );
	}

	/**
	 * Checks of a value that is not empty.
	 *
	 * @param mixed $value Canonical value.
	 * @param array $field Field.
	 * @param array $ctx   Context of validate().
	 */
	protected function check( $value, array $field, array $ctx ): array {
		return array();
	}

	/**
	 * Plain text for people.
	 *
	 * @param mixed  $value Canonical value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Error for text that is too short or too long, or nothing.
	 *
	 * @param string $value   Text.
	 * @param array  $field   Field.
	 * @param int    $default Longest text when the field sets none.
	 */
	protected function check_length( $value, array $field, $default ): array {
		$min    = $this->number_setting( $field, 'minlength', 0 );
		$max    = $this->number_setting( $field, 'maxlength', 0 );
		$max    = $max ? $max : $default;
		$length = self::length( $value );

		if ( $length < $min ) {
			/* translators: %d: number of characters. */
			return array( 'minlength' => $this->error( $field, 'minlength', sprintf( __( 'Write at least %d characters.', 'liberonda-forms' ), $min ) ) );
		}
		if ( $length > $max ) {
			/* translators: %d: number of characters. */
			return array( 'maxlength' => $this->error( $field, 'maxlength', sprintf( __( 'Write at most %d characters.', 'liberonda-forms' ), $max ) ) );
		}

		return array();
	}
}
