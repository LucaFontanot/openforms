<?php
/**
 * Shared base of the fields about places.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * Country lists, country selects and the country another field gives.
 */
abstract class Place extends Input {

	/** The choice for a state missing from an open list; the script turns it into a text input. */
	const UNLISTED = '__type__';

	/**
	 * The text stored for that choice, when no script took its place.
	 *
	 * @param string $state What was sent.
	 */
	protected static function state_text( $state ): string {
		return self::UNLISTED === $state ? __( 'Not in the list', 'liberonda-forms' ) : (string) $state;
	}

	/** Group in the panel. */
	public function group(): string {
		return 'place';
	}

	/**
	 * Known country codes of a list.
	 *
	 * @param mixed $list List.
	 */
	protected static function codes( $list ): array {
		return array_values( array_filter( (array) $list, array( Countries::class, 'exists' ) ) );
	}

	/**
	 * The countries that may be chosen, none for all. A list left from before the country was
	 * taken from elsewhere counts for nothing.
	 *
	 * @param array $field Field.
	 */
	protected static function listed( array $field ): array {
		$chosen = ! isset( $field['country_mode'] ) || 'choose' === $field['country_mode'];

		return self::codes( $chosen && isset( $field['countries'] ) ? $field['countries'] : array() );
	}

	/**
	 * Country names by code, only the allowed ones.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	protected static function allowed( array $field, $lang ): array {
		$names   = Countries::all( $lang );
		$allowed = self::listed( $field );

		return $allowed ? array_intersect_key( $names, array_flip( $allowed ) ) : $names;
	}

	/**
	 * The country a field of a given key holds: a country field or an address.
	 *
	 * @param string $key Key.
	 * @param array  $ctx Context of validate().
	 */
	protected static function country_of( $key, array $ctx ): string {
		$value = '' !== (string) $key && isset( $ctx['values'][ $key ] ) ? $ctx['values'][ $key ] : '';
		if ( is_array( $value ) ) {
			$value = isset( $value['country'] ) ? $value['country'] : '';
		}

		return Countries::exists( $value ) ? $value : '';
	}

	/**
	 * A state select. Where the list may be out of date, a value not in it is kept
	 * and the script offers to type another.
	 *
	 * @param string $attrs    Attributes of the element.
	 * @param string $country  Country code.
	 * @param array  $states   Code => name.
	 * @param string $selected Code or typed text.
	 * @param string $first    What the empty choice says.
	 */
	protected function select_state( $attrs, $country, array $states, $selected, $first = '' ): string {
		$open = ! in_array( $country, Countries::STRICT, true );
		$html = '<select ' . $attrs . ( $open ? ' data-lbf-unlisted="' . esc_attr__( 'Not in the list', 'liberonda-forms' ) . '"' : '' )
			. '><option value="">' . esc_html( '' !== $first ? $first : __( 'Choose…', 'liberonda-forms' ) ) . '</option>';

		if ( $open && __( 'Not in the list', 'liberonda-forms' ) === $selected ) {
			$selected = self::UNLISTED;
		} elseif ( $open && '' !== $selected && ! isset( $states[ $selected ] ) ) {
			$states[ $selected ] = $selected;
		}
		foreach ( $states as $code => $name ) {
			$html .= '<option value="' . self::val( $code ) . '"' . ( (string) $code === $selected ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
		}

		// In the HTML too: without the script a required state must not block anyone.
		if ( $open ) {
			$html .= '<option value="' . self::UNLISTED . '"' . ( self::UNLISTED === $selected ? ' selected' : '' ) . '>'
				. esc_html__( 'Not in the list', 'liberonda-forms' ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * A country select.
	 *
	 * @param array  $field    Field.
	 * @param string $selected Chosen code.
	 * @param array  $ctx      Context.
	 * @param string $part     Part of an address.
	 * @param string $first    What the empty choice says.
	 */
	protected function select_country( array $field, $selected, array $ctx, $part = '', $first = '' ): string {
		$html = '<select ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx, array( 'class' => 'lbf-input', 'autocomplete' => 'country' ), $part ) )
			. '><option value="">' . esc_html( '' !== $first ? $first : __( 'Choose…', 'liberonda-forms' ) ) . '</option>';
		foreach ( self::allowed( $field, $ctx['lang'] ) as $code => $name ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $selected, $code, false ) . '>' . esc_html( $name ) . '</option>';
		}

		return $html . '</select>';
	}
}
