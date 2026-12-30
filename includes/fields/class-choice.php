<?php
/**
 * Shared base of the fields with a list of options.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Only listed values are accepted, plus the free text of "other" when switched on.
 */
abstract class Choice extends Input {

	/** What the browser sends when "other" is picked. */
	const OTHER = '__other__';

	/** Group in the panel. */
	public function group(): string {
		return 'choice';
	}

	/** Options are edited in the panel. */
	public function has_options(): bool {
		return true;
	}

	/**
	 * Whether several values can be picked.
	 */
	protected function multiple(): bool {
		return false;
	}

	/** Extra settings. */
	public function settings(): array {
		$settings = array(
			array( 'key' => 'other', 'type' => 'toggle', 'label' => __( 'Allow another answer', 'openforms' ), 'default' => false ),
			array( 'key' => 'other_label', 'type' => 'text', 'label' => __( 'Text of the other answer', 'openforms' ), 'default' => '', 'translate' => true ),
		);

		if ( $this->multiple() ) {
			$settings[] = array( 'key' => 'min_choices', 'type' => 'number', 'label' => __( 'Fewest choices', 'openforms' ), 'default' => 0 );
			$settings[] = array( 'key' => 'max_choices', 'type' => 'number', 'label' => __( 'Most choices', 'openforms' ), 'default' => 0 );
		}

		if ( $this->laid_out() ) {
			$settings[] = array(
				'key'     => 'layout',
				'type'    => 'select',
				'label'   => __( 'Arrange the choices', 'openforms' ),
				'help'    => __( 'On a narrow screen they are always in one column.', 'openforms' ),
				'choices' => array(
					'1'   => __( 'One column', 'openforms' ),
					'2'   => __( 'Two columns', 'openforms' ),
					'3'   => __( 'Three columns', 'openforms' ),
					'row' => __( 'In a row', 'openforms' ),
				),
				'default' => '1',
			);
		}

		return $settings;
	}

	/** Whether the owner arranges the choices in columns. */
	private function laid_out(): bool {
		return in_array( $this->type(), array( 'radio', 'checkboxes' ), true );
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		$defaults = array(
			'other'       => false,
			'other_label' => '',
		);

		if ( $this->multiple() ) {
			$defaults['min_choices'] = 0;
			$defaults['max_choices'] = 0;
		}

		if ( $this->laid_out() ) {
			$defaults['layout'] = '1';
		}

		return $defaults;
	}

	/** Number settings. */
	protected function numbers(): array {
		return $this->multiple() ? array(
			'min_choices' => 'whole',
			'max_choices' => 'whole',
		) : array();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field['other']       = ! empty( $field['other'] );
		$field['other_label'] = self::clean( isset( $field['other_label'] ) ? $field['other_label'] : '' );

		if ( $this->multiple() ) {
			foreach ( array( 'min_choices', 'max_choices' ) as $limit ) {
				$field[ $limit ] = $this->keep_number( $field, $limit, 0 );
			}
		}

		if ( $this->laid_out() ) {
			$layout          = isset( $field['layout'] ) && is_scalar( $field['layout'] ) ? (string) $field['layout'] : '';
			$field['layout'] = in_array( $layout, array( '2', '3', 'row' ), true ) ? $layout : '1';
		}

		return $field;
	}

	/**
	 * Value => label of the options.
	 *
	 * @param array $field Field.
	 */
	protected static function options( array $field ): array {
		$options = array();
		foreach ( isset( $field['options'] ) ? (array) $field['options'] : array() as $option ) {
			if ( isset( $option['value'] ) && '' !== (string) $option['value'] ) {
				$options[ (string) $option['value'] ] = isset( $option['label'] ) && '' !== $option['label'] ? (string) $option['label'] : (string) $option['value'];
			}
		}

		return $options;
	}

	/**
	 * One value or a list; the text of "other" takes the place of its marker.
	 *
	 * @param mixed $raw   String, list, or with "other" array( value, other ) / list plus other.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$other  = '';
		$picked = $raw;

		if ( is_array( $raw ) && ! empty( $field['other'] ) ) {
			$other = isset( $raw['other'] ) ? substr( self::clean( $raw['other'] ), 0, 1000 ) : '';
			unset( $raw['other'] );
			$picked = isset( $raw['value'] ) ? $raw['value'] : $raw;
		}

		if ( ! $this->multiple() ) {
			// A list where one value is expected is not an answer.
			$value = self::clean( is_array( $picked ) ? '' : $picked );
			if ( self::OTHER === $value ) {
				return '' === $other ? self::OTHER : $other;
			}

			// Without JavaScript the text may be written without ticking "other".
			return '' === $value ? $other : $value;
		}

		$values = array();
		$marked = false;
		foreach ( array_slice( (array) $picked, 0, 500 ) as $item ) {
			$item = self::clean( $item );
			if ( self::OTHER === $item ) {
				$marked = true;
			} elseif ( '' !== $item ) {
				$values[] = $item;
			}
		}
		if ( '' !== $other ) {
			$values[] = $other;
		} elseif ( $marked ) {
			$values[] = self::OTHER;
		}

		return array_values( array_unique( $values ) );
	}

	/**
	 * Allowed values only, then the number of choices.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$options = self::options( $field );
		$allowed = array_map( 'strval', array_keys( $options ) );
		if ( isset( $ctx['options'] ) && is_array( $ctx['options'] ) ) {
			$allowed = array_intersect( $allowed, array_map( 'strval', $ctx['options'] ) );
		}

		$free = array();
		foreach ( (array) $value as $item ) {
			if ( self::OTHER === $item && ! empty( $field['other'] ) ) {
				return array( 'other' => $this->error( $field, 'other', __( 'Write your answer next to “Other”.', 'openforms' ) ) );
			}
			if ( ! in_array( $item, $allowed, true ) ) {
				// Free text, but never an option that is not offered now.
				if ( empty( $field['other'] ) || isset( $options[ $item ] ) || self::length( $item ) > 200 ) {
					return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose one of the options in the list.', 'openforms' ) ) );
				}
				$free[] = $item;
			}
		}

		if ( count( $free ) > 1 ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose one of the options in the list.', 'openforms' ) ) );
		}

		if ( $this->multiple() ) {
			$count = count( (array) $value );
			$min = $this->number_setting( $field, 'min_choices', 0 );
			if ( $min && $count < $min ) {
				/* translators: %d: number of choices. */
				return array( 'min_choices' => $this->error( $field, 'min_choices', sprintf( __( 'Choose at least %d.', 'openforms' ), $min ) ) );
			}
			$max = $this->number_setting( $field, 'max_choices', 0 );
			if ( $max && $count > $max ) {
				/* translators: %d: number of choices. */
				return array( 'max_choices' => $this->error( $field, 'max_choices', sprintf( __( 'Choose no more than %d.', 'openforms' ), $max ) ) );
			}
		}

		return array();
	}

	/** What to say when nothing is chosen. */
	protected function missing(): string {
		return __( 'Choose an option.', 'openforms' );
	}

	/**
	 * Labels of the chosen options.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$options = self::options( $field );
		$labels  = array();
		foreach ( (array) $value as $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$labels[] = isset( $options[ $item ] ) ? $options[ $item ] : (string) $item;
			}
		}

		return implode( ', ', $labels );
	}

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
		return ! empty( $field['other_label'] ) ? $field['other_label'] : __( 'Other', 'openforms' );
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

		return '<input type="text" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'class' => 'opf-input', 'maxlength' => 200, 'aria-label' => self::other_label( $field ) ) ) )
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
		$options = self::options( $field );
		$chosen  = array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) );
		$other   = ! empty( $field['other'] );
		$name    = $ctx['name'];
		if ( 'checkbox' === $type ) {
			$name .= '[]';
		} elseif ( $other ) {
			$name .= '[value]';
		}

		if ( $other ) {
			$options[ self::OTHER ] = self::other_label( $field );
			if ( '' !== self::free( $value, $field ) ) {
				$chosen[] = self::OTHER;
			}
		}

		$columns = isset( $field['layout'] ) ? (string) $field['layout'] : '1';
		$html    = '<span class="opf-choices' . ( in_array( $columns, array( '2', '3', 'row' ), true ) ? ' opf-cols-' . $columns : '' ) . '">';
		$i       = 0;
		foreach ( $options as $key => $label ) {
			$own         = $ctx;
			$own['id']   = $i ? $ctx['id'] . '-' . $i : $ctx['id'];
			$own['name'] = $name;
			// "required" on every checkbox would ask to tick all of them.
			$own['required'] = 'radio' === $type && ! empty( $ctx['required'] );

			$html .= '<label class="opf-choice"><input type="' . $type . '" '
				. trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own ) )
				. ' value="' . self::val( $key ) . '"' . ( in_array( (string) $key, $chosen, true ) ? ' checked' : '' ) . '> <span>'
				. esc_html( $label ) . '</span></label>';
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
		$options  = self::options( $field );
		$chosen   = array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) );
		$own      = $ctx;

		if ( ! empty( $field['other'] ) ) {
			$own['name']            = $ctx['name'] . ( $multiple ? '' : '[value]' );
			$options[ self::OTHER ] = self::other_label( $field );
			if ( '' !== self::free( $value, $field ) ) {
				$chosen[] = self::OTHER;
			}
		}
		if ( $multiple ) {
			$own['name'] .= '[]';
		}

		$html = '<select ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'class' => 'opf-input' ) ) ) . ( $multiple ? ' multiple' : '' ) . '>';
		if ( ! $multiple ) {
			$html .= '<option value="">' . esc_html( ! empty( $field['placeholder'] ) ? $field['placeholder'] : __( 'Choose…', 'openforms' ) ) . '</option>';
		}
		foreach ( $options as $key => $label ) {
			$html .= '<option value="' . self::val( $key ) . '"' . ( in_array( (string) $key, $chosen, true ) ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';

		return $html . ( ! empty( $field['other'] ) ? $this->other_input( $field, $value, $ctx ) : '' );
	}
}
