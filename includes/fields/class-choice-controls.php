<?php
/**
 * The controls of a list of choices.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Boxes to tick, or a menu. Both work without JavaScript; the script adds the search, "select all",
 * the random order and "none of these".
 */
trait Choice_Controls {

	/**
	 * Free text in the value: what is not one of the options.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 */
	protected static function free( $value, array $field ): string {
		$options = self::options( $field );
		foreach ( (array) $value as $item ) {
			if ( is_string( $item ) && '' !== $item && self::OTHER !== $item && ! isset( $options[ $item ] ) ) {
				return $item;
			}
		}

		return '';
	}

	/**
	 * Label of the other answer.
	 *
	 * @param array $field Field.
	 */
	protected static function other_label( array $field ): string {
		return ! empty( $field['other_label'] ) ? $field['other_label'] : __( 'Other', 'liberonda-forms' );
	}

	/**
	 * The text input of "other".
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	protected function other_input( array $field, $value, array $ctx ): string {
		$own             = $ctx;
		$own['id']       = $ctx['id'] . '-other';
		$own['name']     = $ctx['name'] . '[other]';
		$own['required'] = false;

		return '<input type="text" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'class' => 'lbf-input', 'maxlength' => 200, 'aria-label' => self::other_label( $field ) ) ) )
			. ' value="' . self::val( self::free( $value, $field ) ) . '">';
	}

	/**
	 * Radio buttons or checkboxes.
	 *
	 * @param string $type  "radio" or "checkbox".
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 * @param array  $ctx   Context.
	 */
	protected function ticks( $type, array $field, $value, array $ctx ): string {
		$options = self::choices( $field );
		$chosen  = array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) );
		$other   = ! empty( $field['other'] );
		$name    = $ctx['name'];
		if ( 'checkbox' === $type ) {
			$name .= '[]';
		} elseif ( $other ) {
			$name .= '[value]';
		}

		if ( $other ) {
			$options[] = array(
				'value' => self::OTHER,
				'label' => self::other_label( $field ),
			);
			if ( '' !== self::free( $value, $field ) ) {
				$chosen[] = self::OTHER;
			}
		}

		$html = '<span class="' . esc_attr( self::list_class( $field ) ) . '"' . self::list_style( $field )
			. ( empty( $field['shuffle'] ) ? '' : ' data-lbf-shuffle' ) . ( empty( $field['select_all'] ) ? '' : ' data-lbf-all="' . esc_attr__( 'Select all', 'liberonda-forms' ) . '"' ) . '>';
		$i    = 0;
		foreach ( $options as $option ) {
			$key = (string) $option['value'];
			if ( '' === $key ) {
				continue;
			}
			$own         = $ctx;
			$own['id']   = $i ? $ctx['id'] . '-' . $i : $ctx['id'];
			$own['name'] = $name;
			// "required" on every checkbox would ask to tick all of them.
			$own['required'] = 'radio' === $type && ! empty( $ctx['required'] );

			$html .= self::choice(
				$option,
				'<input type="' . $type . '" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own ) )
					. ' value="' . self::val( $key ) . '"' . ( in_array( $key, $chosen, true ) ? ' checked' : '' ) . '>',
				$field
			);
			++$i;
		}

		return $html . ( $other ? $this->other_input( $field, $value, $ctx ) : '' ) . '</span>';
	}

	/**
	 * A select element.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	protected function dropdown( array $field, $value, array $ctx ): string {
		$multiple = $this->multiple();
		$options  = self::choices( $field );
		$chosen   = array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) );
		$own      = $ctx;
		$search   = ! empty( $field['searchable'] );

		if ( ! empty( $field['other'] ) ) {
			$own['name'] = $ctx['name'] . ( $multiple ? '' : '[value]' );
			$options[]   = array(
				'value' => self::OTHER,
				'label' => self::other_label( $field ),
			);
			if ( '' !== self::free( $value, $field ) ) {
				$chosen[] = self::OTHER;
			}
		}
		if ( $multiple ) {
			$own['name'] .= '[]';
		}

		$first = ! empty( $field['placeholder'] ) ? $field['placeholder'] : __( 'Choose…', 'liberonda-forms' );
		$html  = '<select ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'class' => 'lbf-input' ) ) ) . ( $multiple ? ' multiple' : '' )
			. ( $search ? ' data-lbf-combo="' . esc_attr( $first ) . '"' : '' ) . '>';
		if ( ! $multiple ) {
			$html .= '<option value="">' . esc_html( $first ) . '</option>';
		}
		foreach ( $options as $option ) {
			$key = (string) $option['value'];
			if ( '' !== $key ) {
				$html .= '<option value="' . self::val( $key ) . '"' . ( in_array( $key, $chosen, true ) ? ' selected' : '' )
					. ( $search ? self::option_data( $option ) : '' ) . '>' . esc_html( isset( $option['label'] ) && '' !== $option['label'] ? $option['label'] : $key ) . '</option>';
			}
		}
		$html .= '</select>';

		return $html . ( ! empty( $field['other'] ) ? $this->other_input( $field, $value, $ctx ) : '' );
	}

	/**
	 * What the script needs.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return empty( $field['searchable'] ) ? array() : array( 'words' => self::combo_words() );
	}

	/** Words of a list that can be searched. */
	protected static function combo_words(): array {
		return array(
			'comboFind'   => __( 'Search', 'liberonda-forms' ),
			'comboNone'   => __( 'Nothing found', 'liberonda-forms' ),
			/* translators: %s: a choice. */
			'comboRemove' => __( 'Remove %s', 'liberonda-forms' ),
			/* translators: %d: number of choices. */
			'comboCount'  => __( '%d results', 'liberonda-forms' ),
		);
	}

	/**
	 * Scripts.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		if ( ! empty( $field['searchable'] ) ) {
			return array( 'combobox' );
		}

		return empty( $field['shuffle'] ) && empty( $field['select_all'] ) && empty( $field['none'] ) ? array() : array( 'choices' );
	}
}
