<?php
/**
 * What every field type can do.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A field type. One object serves every field of that type, so it keeps no state.
 */
abstract class Field {

	use Field_Settings;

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
	 * Boxes the owner may rename with "part_labels" and "part_placeholders": the parts, and those
	 * that are not part of the value, such as the one to type an address again.
	 *
	 * @return array Box => translated name.
	 */
	public function boxes(): array {
		return $this->parts();
	}

	/**
	 * Settings a document does not have, when the default of a new field is not what it means.
	 *
	 * @param array $field Field as given, not clean.
	 * @param bool  $old   Whether it was saved by a version without these settings: it keeps its look.
	 * @return array Setting => value.
	 */
	public function inherited( array $field, bool $old ): array {
		return array();
	}

	/**
	 * What the script of the page needs besides the usual limits.
	 *
	 * @param array  $field Field, in the language of the page.
	 * @param string $lang  Locale.
	 * @return array data (added to the field), messages (error code => text), words (for all fields).
	 */
	public function client( array $field, string $lang ): array {
		return array();
	}

	/**
	 * Whether the visitor never sees the field, as with a number the site gives by itself.
	 *
	 * @param array $field Field.
	 * @return bool
	 */
	public function silent( array $field ): bool {
		return 'hidden' === $this->type();
	}

	/**
	 * Longest answer in bytes that is read at all.
	 *
	 * @return int
	 */
	public function longest(): int {
		return \Liberonda\Forms\Answers::MAX_BYTES;
	}

	/**
	 * What the panel may make of a stored answer. Files can go but not come, a result cannot be written.
	 *
	 * @param mixed $value New value, canonical.
	 * @param mixed $old   Stored value.
	 * @return mixed
	 */
	public function revised( $value, $old ) {
		return $value;
	}

	/**
	 * Whether a value is something the visitor did. A form where nobody did anything is not sent.
	 *
	 * @param mixed $value Canonical value, not empty.
	 * @param array $field Field.
	 * @return bool
	 */
	public function answered( $value, array $field ): bool {
		return ! $this->silent( $field );
	}

	/**
	 * Extra settings, from which the panel builds its controls. A text or textarea setting with
	 * "translate" => true is also translatable. "group" says where the panel puts it: content,
	 * choices, format, limits, look or advanced. "show_if" is setting => value, or a list of values.
	 *
	 * @return array[] Each with key, type, label, help, choices, default, advanced, group, show_if.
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
			'invalid'     => __( 'Message when the answer is not in the right form', 'liberonda-forms' ),
			'minlength'   => __( 'Message when too short', 'liberonda-forms' ),
			'maxlength'   => __( 'Message when too long', 'liberonda-forms' ),
			'min'         => __( 'Message when too small or too early', 'liberonda-forms' ),
			'max'         => __( 'Message when too large or too late', 'liberonda-forms' ),
			'min_choices' => __( 'Message when too few are chosen', 'liberonda-forms' ),
			'max_choices' => __( 'Message when too many are chosen', 'liberonda-forms' ),
		);
		$codes = isset( $types[ $this->type() ] ) ? explode( ' ', $types[ $this->type() ] ) : array();

		return array_intersect_key( array_merge( array_flip( $codes ), $names ), array_flip( $codes ) );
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
			return empty( $ctx['required'] ) ? array() : array( 'required' => $this->error( $field, 'required', __( 'This field is required.', 'liberonda-forms' ) ) );
		}
		if ( $this->has_options() ) {
			$allowed = isset( $ctx['options'] ) ? $ctx['options'] : wp_list_pluck( isset( $field['options'] ) ? $field['options'] : array(), 'value' );
			if ( array_diff( array_map( 'strval', (array) $value ), array_map( 'strval', $allowed ) ) ) {
				return array( 'option' => $this->error( $field, 'option', __( 'Choose one of the options.', 'liberonda-forms' ) ) );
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
				'class' => 'lbf-input',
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
		$said = isset( $ctx['describedby'] ) ? $ctx['describedby'] : '';
		if ( '' !== $part && ! empty( $ctx['part_errors'][ $part ] ) ) {
			$said = trim( $said . ' ' . $ctx['id'] . '-' . $part . '-error' );
		}
		$attrs = array(
			'name'             => $ctx['name'] . ( '' === $part ? '' : '[' . $part . ']' ),
			'id'               => $ctx['id'] . ( '' === $part ? '' : '-' . $part ),
			'form'             => $ctx['form'],
			'aria-describedby' => '' === $said ? null : $said,
			'aria-invalid'     => $invalid ? 'true' : null,
			'required'         => ! empty( $ctx['required'] ),
			'autocomplete'     => empty( $field['autocomplete'] ) || '' !== $part ? null : $field['autocomplete'],
			'placeholder'      => self::hint( $field, $part ),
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
	 * The grey example of a box, or nothing.
	 *
	 * @param array  $field Field.
	 * @param string $part  Part of a composed value.
	 * @return string|null
	 */
	private static function hint( array $field, $part ) {
		$text = '' === $part ? ( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ) : ( isset( $field['part_placeholders'][ $part ] ) ? $field['part_placeholders'][ $part ] : '' );
		return '' === $text ? null : $text;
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
