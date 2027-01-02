<?php
/**
 * Shared base of the fields with a list of options.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Only listed values are accepted, plus the free text of "other" when switched on.
 */
abstract class Choice extends Input {

	use Choice_Looks;
	use Choice_Controls;

	/** What the browser sends when "other" is picked. */
	const OTHER = '__other__';

	/** The answer "none of these". */
	const NONE = '__none__';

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
		$settings = array_merge(
			Option_Sources::settings(),
			array(
				array( 'key' => 'other', 'type' => 'toggle', 'label' => __( 'Allow another answer', 'liberonda-forms' ), 'default' => false, 'group' => 'choices' ),
				array( 'key' => 'other_label', 'type' => 'text', 'label' => __( 'Text of the other answer', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'choices', 'show_if' => array( 'other' => true ) ),
			)
		);

		if ( $this->multiple() ) {
			$settings[] = array( 'key' => 'none', 'type' => 'toggle', 'label' => __( 'Offer “None of these”', 'liberonda-forms' ), 'help' => __( 'Choosing it clears the other choices.', 'liberonda-forms' ), 'default' => false, 'group' => 'choices' );
			$settings[] = array( 'key' => 'none_label', 'type' => 'text', 'label' => __( 'Text of “None of these”', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'choices', 'show_if' => array( 'none' => true ) );
			$settings[] = array( 'key' => 'min_choices', 'type' => 'number', 'label' => __( 'Fewest choices', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' );
			$settings[] = array( 'key' => 'max_choices', 'type' => 'number', 'label' => __( 'Most choices', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' );
		}
		if ( $this->laid_out() ) {
			if ( $this->multiple() ) {
				$settings[] = array( 'key' => 'select_all', 'type' => 'toggle', 'label' => __( 'Offer “Select all”', 'liberonda-forms' ), 'default' => false, 'group' => 'choices' );
			}
			$settings[] = array( 'key' => 'shuffle', 'type' => 'toggle', 'label' => __( 'Random order', 'liberonda-forms' ), 'help' => __( 'Another order at each visit, so that none is favoured.', 'liberonda-forms' ), 'default' => false, 'group' => 'choices' );

			return array_merge( $settings, $this->look_settings() );
		}
		$settings[] = array( 'key' => 'searchable', 'type' => 'toggle', 'label' => __( 'Search in the list', 'liberonda-forms' ), 'help' => __( 'People can type to find a choice, and see its picture and description.', 'liberonda-forms' ), 'default' => $this->multiple(), 'group' => 'look' );

		return $settings;
	}

	/** Whether the choices are all in view. */
	private function laid_out(): bool {
		return in_array( $this->type(), array( 'radio', 'checkboxes' ), true );
	}

	/**
	 * Lists saved by the first version stay the plain ones.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return $old && ! $this->laid_out() ? array( 'searchable' => false ) : array();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		return Option_Sources::sanitize( parent::sanitize_config( $field ) );
	}

	/**
	 * Every choice that can be answered, those of the site included.
	 *
	 * @param array $field Field, in the wanted language.
	 * @return array[] value, label, and what an option may carry.
	 */
	public static function choices( array $field ): array {
		$options = empty( $field['choices_from'] ) ? ( isset( $field['options'] ) ? (array) $field['options'] : array() ) : Option_Sources::options( $field );
		if ( ! empty( $field['none'] ) ) {
			$options[] = array(
				'value' => self::NONE,
				'label' => ! empty( $field['none_label'] ) ? $field['none_label'] : __( 'None of these', 'liberonda-forms' ),
			);
		}

		return $options;
	}

	/**
	 * Value => label of the choices.
	 *
	 * @param array $field Field.
	 */
	protected static function options( array $field ): array {
		$options = array();
		foreach ( self::choices( $field ) as $option ) {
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
			$allowed = array_intersect( $allowed, array_merge( array( self::NONE ), array_map( 'strval', $ctx['options'] ) ) );
		}

		$free = array();
		foreach ( (array) $value as $item ) {
			if ( self::OTHER === $item && ! empty( $field['other'] ) ) {
				return array( 'other' => $this->error( $field, 'other', __( 'Write your answer next to “Other”.', 'liberonda-forms' ) ) );
			}
			if ( ! in_array( $item, $allowed, true ) && ! ( isset( $field['stored'] ) && in_array( $item, (array) $field['stored'], true ) ) ) {
				// Free text, but never an option that is not offered now.
				if ( empty( $field['other'] ) || isset( $options[ $item ] ) || self::length( $item ) > 200 ) {
					return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose one of the options in the list.', 'liberonda-forms' ) ) );
				}
				$free[] = $item;
			}
		}

		if ( count( $free ) > 1 ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose one of the options in the list.', 'liberonda-forms' ) ) );
		}

		if ( in_array( self::NONE, (array) $value, true ) ) {
			return 1 === count( (array) $value ) ? array() : array( 'none' => $this->error( $field, 'none', __( '“None of these” cannot be chosen together with other answers.', 'liberonda-forms' ) ) );
		}
		if ( $this->multiple() ) {
			$count = count( (array) $value );
			$min = $this->number_setting( $field, 'min_choices', 0 );
			if ( $min && $count < $min ) {
				/* translators: %d: number of choices. */
				return array( 'min_choices' => $this->error( $field, 'min_choices', sprintf( __( 'Choose at least %d.', 'liberonda-forms' ), $min ) ) );
			}
			$max = $this->number_setting( $field, 'max_choices', 0 );
			if ( $max && $count > $max ) {
				/* translators: %d: number of choices. */
				return array( 'max_choices' => $this->error( $field, 'max_choices', sprintf( __( 'Choose no more than %d.', 'liberonda-forms' ), $max ) ) );
			}
		}

		return array();
	}

	/**
	 * More choices asked than there are. Those the site makes are not counted: they change.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out   = parent::problems( $field );
		$least = $this->multiple() ? $this->number_setting( $field, 'min_choices', 0 ) : 0;
		$offer = count( self::options( array( 'none' => false ) + $field ) ) + ( empty( $field['other'] ) ? 0 : 1 );
		if ( ! $out && empty( $field['choices_from'] ) && $offer && $least > $offer ) {
			/* translators: 1: field label, 2: number of choices asked, 3: number of choices offered. */
			$out['min_choices'] = sprintf( __( 'The field "%1$s" asks for at least %2$d choices, but offers only %3$d.', 'liberonda-forms' ), Fields::called( $field ), $least, $offer );
		}

		return $out;
	}

	/** What to say when nothing is chosen. */
	protected function missing(): string {
		return __( 'Choose an option.', 'liberonda-forms' );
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
}
