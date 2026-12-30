<?php
/**
 * What every field type can do.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A field type. One object serves every field of that type, so it keeps no state.
 */
abstract class Field {

	/** A number setting in plain form: what the panel stores. */
	const PLAIN = '/^-?\d{1,15}(\.\d{1,10})?$/D';

	/**
	 * Name used in documents.
	 *
	 * @return string
	 */
	abstract public function type(): string;

	/**
	 * Translated name.
	 *
	 * @return string
	 */
	abstract public function name(): string;

	/**
	 * Group in the panel: text, number, choice, date, place, consent, structure or data.
	 *
	 * @return string
	 */
	public function group(): string {
		return 'text';
	}

	/**
	 * Icon name.
	 *
	 * @return string
	 */
	public function icon(): string {
		return $this->type();
	}

	/**
	 * Whether it collects an answer.
	 *
	 * @return bool
	 */
	public function is_input(): bool {
		return true;
	}

	/**
	 * Whether it has several controls, so needs a fieldset and a legend.
	 *
	 * @return bool
	 */
	public function is_group(): bool {
		return false;
	}

	/**
	 * Whether the owner gives it a list of options.
	 *
	 * @return bool
	 */
	public function has_options(): bool {
		return false;
	}

	/**
	 * Parts of a composed value.
	 *
	 * @return array Part => translated name.
	 */
	public function parts(): array {
		return array();
	}

	/**
	 * Extra settings, from which the panel builds its controls. A text or textarea setting with
	 * "translate" => true is also translatable.
	 *
	 * @return array[] Each with key, type, label, help, choices, default, advanced.
	 */
	public function settings(): array {
		return array();
	}

	/**
	 * Whether the field may start with a value taken from the address of the page. The script
	 * writes it, so only a field with one answer of its own can.
	 *
	 * @return bool
	 */
	public function prefillable(): bool {
		return $this->is_input() && 'consent' !== $this->group()
			&& ! in_array( $this->type(), array( 'password', 'name', 'address', 'daterange' ), true );
	}

	/**
	 * The errors whose text the owner may rewrite, besides "required".
	 *
	 * @return array Code => name of the setting.
	 */
	public function error_codes(): array {
		$types = array(
			'text'        => 'minlength maxlength',
			'textarea'    => 'minlength maxlength',
			'richtext'    => 'minlength maxlength',
			'password'    => 'minlength',
			'email'       => 'invalid',
			'phone'       => 'invalid',
			'url'         => 'invalid',
			'username'    => 'invalid',
			'mask'        => 'invalid',
			'country'     => 'invalid',
			'state'       => 'invalid',
			'postcode'    => 'invalid',
			'address'     => 'invalid maxlength',
			'name'        => 'maxlength',
			'number'      => 'invalid min max',
			'currency'    => 'invalid min max',
			'date'        => 'invalid min max',
			'time'        => 'invalid min max',
			'daterange'   => 'invalid min max',
			'select'      => 'invalid',
			'radio'       => 'invalid',
			'yesno'       => 'invalid',
			'multiselect' => 'invalid min_choices max_choices',
			'checkboxes'  => 'invalid min_choices max_choices',
		);
		$names = array(
			'invalid'     => __( 'Message when the answer is not in the right form', 'openforms' ),
			'minlength'   => __( 'Message when too short', 'openforms' ),
			'maxlength'   => __( 'Message when too long', 'openforms' ),
			'min'         => __( 'Message when too small or too early', 'openforms' ),
			'max'         => __( 'Message when too large or too late', 'openforms' ),
			'min_choices' => __( 'Message when too few are chosen', 'openforms' ),
			'max_choices' => __( 'Message when too many are chosen', 'openforms' ),
		);
		$codes = isset( $types[ $this->type() ] ) ? explode( ' ', $types[ $this->type() ] ) : array();

		return array_intersect_key( array_merge( array_flip( $codes ), $names ), array_flip( $codes ) );
	}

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
				$whole = \OpenForms\Cleaner::whole( $value );
				$value = is_int( $value ) || is_float( $value ) ? $value : ( null === $whole ? $default : $whole );
			} elseif ( 'page' === $type ) {
				$value = absint( is_scalar( $value ) ? $value : 0 );
			} elseif ( 'textarea' === $type ) {
				// Only "content" is HTML by contract.
				$value = 'content' === $key ? Schema::rich( $value ) : Schema::text( $value );
			} elseif ( 'select' === $type && ! empty( $setting['choices'] ) ) {
				$value = Schema::line( $value );
				$value = array_key_exists( $value, $setting['choices'] ) ? $value : $default;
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
		$labels = array( 'default' => __( 'Default value', 'openforms' ) ) + array_column( $this->settings(), 'label', 'key' );
		$out    = array();

		foreach ( $this->numbers() as $key => $kind ) {
			$value = isset( $field[ $key ] ) ? $field[ $key ] : '';
			// A default may be a placeholder, filled in when the page is shown.
			if ( '' === $value || ( 'default' === $key && is_string( $value ) && false !== strpos( $value, '{' ) ) || $this->readable( $value, $kind, $field ) ) {
				continue;
			}
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
			/* translators: 1: field key, 2: name of the setting, 3: what it holds. */
			$out[ $key ] = sprintf( __( 'The field "%1$s": "%3$s" in "%2$s" cannot be read as a number. Write it like 1000 or 2000.5, without thousands separators.', 'openforms' ), $field['key'], $label, is_scalar( $value ) ? $value : '' );
		}

		return $out;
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
			return null !== \OpenForms\Cleaner::whole( $value );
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

	/**
	 * Translatable texts of one field. A suffix is a key of the field, "option.{value}",
	 * "error.{code}" or "{array key}.{sub key}".
	 *
	 * @param array $field Field.
	 * @return array Suffix => text.
	 */
	public function texts( array $field ): array {
		$texts = Schema::common_texts( $field );
		foreach ( $this->settings() as $setting ) {
			$key = $setting['key'];
			if ( ! empty( $setting['translate'] ) && isset( $field[ $key ] ) && is_string( $field[ $key ] ) && '' !== $field[ $key ] ) {
				$texts[ $key ] = $field[ $key ];
			}
		}
		return $texts;
	}

	/**
	 * Turns what was posted into the canonical value.
	 *
	 * @param mixed $raw   Unslashed POST value.
	 * @param array $field Field.
	 * @return mixed
	 */
	public function parse( $raw, array $field ) {
		$parts = $this->parts();
		if ( $parts ) {
			$value = array();
			foreach ( array_keys( $parts ) as $part ) {
				$value[ $part ] = Schema::line( is_array( $raw ) && isset( $raw[ $part ] ) ? $raw[ $part ] : '' );
			}
			return $value;
		}
		if ( is_array( $raw ) ) {
			return array_values( array_filter( array_map( array( Schema::class, 'line' ), $raw ), 'strlen' ) );
		}
		return Schema::line( $raw );
	}

	/**
	 * Whether nothing was answered.
	 *
	 * @param mixed $value Canonical value.
	 * @return bool
	 */
	public function is_empty( $value ): bool {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( ! $this->is_empty( $item ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $value || '' === $value;
	}

	/**
	 * Checks a value.
	 *
	 * @param mixed $value Canonical value.
	 * @param array $field Field.
	 * @param array $ctx   lang, required, options, values, confirm.
	 * @return array Code (or part:code) => message.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		if ( $this->is_empty( $value ) ) {
			return empty( $ctx['required'] ) ? array() : array( 'required' => $this->error( $field, 'required', __( 'This field is required.', 'openforms' ) ) );
		}
		if ( $this->has_options() ) {
			$allowed = isset( $ctx['options'] ) ? $ctx['options'] : wp_list_pluck( isset( $field['options'] ) ? $field['options'] : array(), 'value' );
			if ( array_diff( array_map( 'strval', (array) $value ), array_map( 'strval', $allowed ) ) ) {
				return array( 'option' => $this->error( $field, 'option', __( 'Choose one of the options.', 'openforms' ) ) );
			}
		}
		return array();
	}

	/**
	 * The control alone, without label and messages.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value to show.
	 * @param array $ctx   name, id, form, lang, describedby, invalid, invalid_parts, required, label.
	 * @return string Escaped HTML.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<input' . $this->attrs(
			$field,
			$ctx,
			array(
				'type'  => 'text',
				'class' => 'opf-input',
				'value' => is_scalar( $value ) ? (string) $value : '',
			)
		) . '>';
	}

	/**
	 * The value as plain text for people.
	 *
	 * @param mixed  $value Canonical value.
	 * @param array  $field Field, in the wanted language.
	 * @param string $lang  Locale.
	 * @return string
	 */
	public function format( $value, array $field, string $lang ): string {
		if ( ! is_array( $value ) ) {
			return $this->has_options() ? $this->option_label( $field, (string) $value ) : (string) $value;
		}
		$items = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$items[] = $this->has_options() ? $this->option_label( $field, (string) $item ) : (string) $item;
			}
		}
		return implode( $this->parts() ? ' ' : ', ', $items );
	}

	/**
	 * Scripts the type needs.
	 *
	 * @param array $field Field.
	 * @return string[] Names of files in assets/public, without .js.
	 */
	public function scripts( array $field ): array {
		return array();
	}

	/**
	 * Attributes of a control, with a leading space.
	 *
	 * @param array  $field Field.
	 * @param array  $ctx   Context of control().
	 * @param array  $extra Attribute => value, winning over the standard ones. True prints the
	 *                      name alone; false or null removes the attribute.
	 * @param string $part  Part of a composed value.
	 * @return string
	 */
	protected function attrs( array $field, array $ctx, array $extra = array(), string $part = '' ): string {
		$invalid = ! empty( $ctx['invalid'] );
		if ( '' !== $part && ! empty( $ctx['invalid_parts'] ) ) {
			$invalid = in_array( $part, $ctx['invalid_parts'], true );
		}
		$attrs = array(
			'name'             => $ctx['name'] . ( '' === $part ? '' : '[' . $part . ']' ),
			'id'               => $ctx['id'] . ( '' === $part ? '' : '-' . $part ),
			'form'             => $ctx['form'],
			'aria-describedby' => empty( $ctx['describedby'] ) ? null : $ctx['describedby'],
			'aria-invalid'     => $invalid ? 'true' : null,
			'required'         => ! empty( $ctx['required'] ),
			'autocomplete'     => empty( $field['autocomplete'] ) || '' !== $part ? null : $field['autocomplete'],
			'placeholder'      => '' === $part && isset( $field['placeholder'] ) && '' !== $field['placeholder'] ? $field['placeholder'] : null,
		);
		$html  = '';
		foreach ( array_merge( $attrs, $extra ) as $name => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			// esc_attr() leaves entities as they are: what a person typed as "&amp;" would come back as "&".
			$html .= ' ' . esc_attr( $name ) . ( true === $value ? '' : '="' . ( 'value' === $name ? htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) : esc_attr( $value ) ) . '"' );
		}
		return $html;
	}

	/**
	 * The owner's error text, or the default.
	 *
	 * @param array  $field   Field.
	 * @param string $code    Error code.
	 * @param string $default Default message.
	 * @return string
	 */
	protected function error( array $field, string $code, string $default ): string {
		return empty( $field['errors'][ $code ] ) ? $default : (string) $field['errors'][ $code ];
	}

	/**
	 * Label of an option value, or the value itself.
	 *
	 * @param array  $field Field.
	 * @param string $value Value.
	 * @return string
	 */
	private function option_label( array $field, $value ) {
		foreach ( isset( $field['options'] ) ? $field['options'] : array() as $option ) {
			if ( (string) $option['value'] === $value ) {
				return (string) $option['label'];
			}
		}
		return $value;
	}
}
