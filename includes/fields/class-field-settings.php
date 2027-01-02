<?php
/**
 * The settings of a field type: defaults, cleaning, and numbers that may not be readable.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Field. It works on what settings() says.
 */
trait Field_Settings {

	/**
	 * Settings of the type with their defaults. A key missing here is dropped from documents.
	 *
	 * @return array
	 */
	public function defaults(): array {
		$defaults = array();
		foreach ( $this->settings() as $setting ) {
			$defaults[ $setting['key'] ] = isset( $setting['default'] ) ? $setting['default'] : '';
		}
		return $defaults;
	}

	/**
	 * Cleans the settings of the type.
	 *
	 * @param array $field Field, common keys already clean.
	 * @return array The field.
	 */
	public function sanitize_config( array $field ): array {
		$settings = array();
		foreach ( $this->settings() as $setting ) {
			$settings[ $setting['key'] ] = $setting;
		}
		foreach ( $this->defaults() as $key => $default ) {
			// Common keys that a type only gives a default to are clean already.
			if ( in_array( $key, Schema::FIELD_KEYS, true ) ) {
				continue;
			}
			$value   = array_key_exists( $key, $field ) ? $field[ $key ] : $default;
			$setting = isset( $settings[ $key ] ) ? $settings[ $key ] : array();
			$type    = isset( $setting['type'] ) ? $setting['type'] : '';
			if ( 'toggle' === $type || ( '' === $type && is_bool( $default ) ) ) {
				$value = rest_sanitize_boolean( $value );
			} elseif ( 'number' === $type ) {
				$value = $this->keep_number( $field, $key, $default );
			} elseif ( '' === $type && ( is_int( $default ) || is_float( $default ) ) ) {
				$whole = \Liberonda\Forms\Cleaner::whole( $value );
				$value = is_int( $value ) || is_float( $value ) ? $value : ( null === $whole ? $default : $whole );
			} elseif ( 'page' === $type ) {
				$value = absint( is_scalar( $value ) ? $value : 0 );
			} elseif ( 'textarea' === $type ) {
				// Only "content" is HTML by contract.
				$value = 'content' === $key ? Schema::rich( $value ) : Schema::text( $value );
			} elseif ( 'select' === $type && ! empty( $setting['choices'] ) ) {
				$value = Schema::line( $value );
				$value = array_key_exists( $value, $setting['choices'] ) ? $value : $default;
			} elseif ( 'checks' === $type ) {
				$value = array_values( array_intersect( array_map( 'strval', array_keys( $setting['choices'] ) ), array_map( array( Schema::class, 'line' ), (array) $value ) ) );
			} elseif ( 'countries' === $type ) {
				$value = array_values( array_unique( preg_grep( '/^[A-Z]{2}$/', array_map( 'strtoupper', array_map( array( Schema::class, 'line' ), (array) $value ) ) ) ) );
			} elseif ( is_array( $default ) ) {
				$value = (array) Schema::deep( $value );
			} else {
				$value = Schema::line( $value );
			}
			$field[ $key ] = $value;
		}
		return $field;
	}

	/**
	 * The number settings of the type: key => "whole" or "decimal". A type with limits held in
	 * other kinds of settings, or a numeric default, says so here.
	 */
	protected function numbers(): array {
		$numbers = array();
		foreach ( $this->settings() as $setting ) {
			if ( isset( $setting['type'] ) && 'number' === $setting['type'] ) {
				$numbers[ $setting['key'] ] = isset( $setting['default'] ) && is_int( $setting['default'] ) ? 'whole' : 'decimal';
			}
		}

		return $numbers;
	}

	/**
	 * A number setting, or the default when it is empty or cannot be read. Every reader of such a
	 * setting goes through this: (int) would take "1.000" for one.
	 *
	 * @param array  $field   Field.
	 * @param string $key     Setting.
	 * @param mixed  $default Given back when there is no usable number.
	 * @return int|float|mixed
	 */
	public function number_setting( array $field, $key, $default = null ) {
		$kinds = $this->numbers();
		$value = isset( $field[ $key ] ) ? $field[ $key ] : '';
		if ( '' === $value || ! isset( $kinds[ $key ] ) || ! $this->readable( $value, $kinds[ $key ], $field ) ) {
			return $default;
		}

		return 'whole' === $kinds[ $key ] ? (int) $value : (float) $value;
	}

	/**
	 * Settings that hold something that is not a plain number.
	 *
	 * @param array $field Clean field.
	 * @return array Setting => message.
	 */
	public function problems( array $field ): array {
		$labels = array( 'default' => __( 'Default value', 'liberonda-forms' ) ) + array_column( $this->settings(), 'label', 'key' );
		$out    = array();

		foreach ( $this->numbers() as $key => $kind ) {
			$value = isset( $field[ $key ] ) ? $field[ $key ] : '';
			// A default may be a placeholder, filled in when the page is shown.
			if ( '' === $value || ( 'default' === $key && is_string( $value ) && false !== strpos( $value, '{' ) ) || $this->readable( $value, $kind, $field ) ) {
				continue;
			}
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
			/* translators: 1: field label, 2: name of the setting, 3: what it holds. */
			$out[ $key ] = sprintf( __( 'The field "%1$s": "%3$s" in "%2$s" cannot be read as a number. Write it like 1000 or 2000.5, without thousands separators.', 'liberonda-forms' ), Fields::called( $field ), $label, is_scalar( $value ) ? $value : '' );
		}
		foreach ( array(
			'min'         => 'max',
			'minlength'   => 'maxlength',
			'min_words'   => 'max_words',
			'min_days'    => 'max_days',
			'min_choices' => 'max_choices',
		) as $least => $most ) {
			$low  = $this->number_setting( $field, $least );
			$high = $this->number_setting( $field, $most );
			// Everywhere but in "max", zero means no limit.
			if ( null !== $low && null !== $high && ( $high || 'max' === $most ) && $low > $high ) {
				$out += array( $most => $this->crossed( $field, $least, $most ) );
			}
		}

		return $out;
	}

	/**
	 * Two limits no answer can meet together, in words.
	 *
	 * @param array  $field Field.
	 * @param string $least Setting of the lower limit.
	 * @param string $most  Setting of the upper limit.
	 */
	protected function crossed( array $field, $least, $most ): string {
		$labels = array_column( $this->settings(), 'label', 'key' );
		/* translators: 1: field label, 2: name of a setting, such as Smallest number, 3: its value, 4: name of the other setting, such as Largest number, 5: its value. */
		return sprintf( __( 'The field "%1$s" can accept no answer: "%2$s" is %3$s, but "%4$s" is %5$s. Change one of the two.', 'liberonda-forms' ), Fields::called( $field ), isset( $labels[ $least ] ) ? $labels[ $least ] : $least, $field[ $least ], isset( $labels[ $most ] ) ? $labels[ $most ] : $most, $field[ $most ] );
	}

	/**
	 * Whether a value is a plain number of a kind.
	 *
	 * @param mixed  $value Value.
	 * @param string $kind  "whole" or "decimal".
	 * @param array  $field Field.
	 */
	private function readable( $value, $kind, array $field ): bool {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return false;
		}
		if ( 'whole' === $kind ) {
			return null !== \Liberonda\Forms\Cleaner::whole( $value );
		}
		if ( ! preg_match( self::PLAIN, $value ) ) {
			return false;
		}

		// "1.000" is how many write a thousand. It counts as one and a bit only where the field has
		// three decimals, and never with three zeros.
		$decimals = isset( $field['decimals'] ) ? (string) $field['decimals'] : '0';

		return ! preg_match( '/^-?[1-9]\d{0,2}\.\d{3}$/D', $value ) || ( '000' !== substr( $value, -3 ) && (int) $decimals >= 3 );
	}

	/**
	 * A number setting as it is stored: a readable one typed, anything else as written.
	 *
	 * @param array  $field   Field.
	 * @param string $key     Setting.
	 * @param mixed  $default Value of an empty one.
	 * @return mixed
	 */
	protected function keep_number( array $field, $key, $default ) {
		$raw = isset( $field[ $key ] ) && is_scalar( $field[ $key ] ) && ! is_bool( $field[ $key ] ) ? Schema::line( $field[ $key ] ) : '';
		if ( '' === $raw ) {
			return $default;
		}
		$kinds = $this->numbers();

		return 'whole' === $kinds[ $key ] && $this->readable( $raw, 'whole', $field ) ? (int) $raw : substr( $raw, 0, 50 );
	}
}
