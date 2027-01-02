<?php
/**
 * How many.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A whole number with a button to take one away and one to add one.
 */
class Quantity extends Number {

	use Probes;

	/** Most pieces when the owner sets no limit. */
	const MOST = 9999;

	/** Type key. */
	public function type(): string {
		return 'quantity';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Quantity', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'price';
	}

	/** Icon name. */
	public function icon(): string {
		return 'quantity';
	}

	/** Extra settings. */
	public function settings(): array {
		return array_merge(
			self::limits(),
			array(
				array(
					'key'     => 'product_field',
					'type'    => 'field',
					'types'   => array( 'select', 'radio' ),
					'label'   => __( 'How many of what', 'liberonda-forms' ),
					'help'    => __( 'A choice whose options have an amount: the total counts the chosen one this many times.', 'liberonda-forms' ),
					'default' => '',
					'group'   => 'advanced',
				),
			)
		);
	}

	/** Fewest, most and step. */
	protected static function limits(): array {
		return array(
			array( 'key' => 'min', 'type' => 'text', 'label' => __( 'Fewest', 'liberonda-forms' ), 'default' => '0', 'group' => 'limits' ),
			array( 'key' => 'max', 'type' => 'text', 'label' => __( 'Most', 'liberonda-forms' ), 'default' => '', 'group' => 'limits' ),
			array( 'key' => 'step', 'type' => 'text', 'label' => __( 'Step', 'liberonda-forms' ), 'help' => __( 'For example 6, when bottles are sold in boxes of six.', 'liberonda-forms' ), 'default' => '1', 'group' => 'limits' ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'min'           => '0',
			'max'           => '',
			'step'          => '1',
			'product_field' => '',
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array(
			'min'     => 'whole',
			'max'     => 'whole',
			'step'    => 'whole',
			'default' => 'whole',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		foreach ( array( 'min', 'max', 'step' ) as $limit ) {
			$value           = $this->keep_number( $field, $limit, 'step' === $limit ? '1' : '' );
			$field[ $limit ] = is_int( $value ) ? (string) $value : $value;
		}
		$key                    = isset( $field['product_field'] ) ? $field['product_field'] : '';
		$field['product_field'] = is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $key ) ? $key : '';

		return $field;
	}

	/** The limits as numbers. */
	private function bounds( array $field ): array {
		return array(
			max( 0, $this->number_setting( $field, 'min', 0 ) ),
			min( 1000000, $this->number_setting( $field, 'max', static::MOST ) ),
			max( 1, $this->number_setting( $field, 'step', 1 ) ),
		);
	}

	/**
	 * Limits between which there is no number that can be chosen.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		list( $min, $max ) = $this->bounds( $field );
		if ( ! $out && $min > $max ) {
			/* translators: 1: field label, 2: largest number a field may ask. */
			$out['min'] = sprintf( __( 'The field "%1$s" can accept no answer: it asks for more than %2$s.', 'liberonda-forms' ), Fields::called( $field ), $max );
		}

		return $out;
	}

	/**
	 * Within the limits and on a step. None at all is no answer, not a mistake.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! is_string( $value ) || ! preg_match( '/^-?\d{1,9}$/D', $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write a whole number.', 'liberonda-forms' ) ) );
		}
		list( $min, $max, $step ) = $this->bounds( $field );
		if ( (int) $value < $min ) {
			/* translators: %s: number. */
			return array( 'min' => $this->error( $field, 'min', sprintf( __( 'Choose at least %s.', 'liberonda-forms' ), self::show( $min, $ctx['lang'], true ) ) ) );
		}
		if ( (int) $value > $max ) {
			/* translators: %s: number. */
			return array( 'max' => $this->error( $field, 'max', sprintf( __( 'Choose at most %s.', 'liberonda-forms' ), self::show( $max, $ctx['lang'], true ) ) ) );
		}
		if ( ( (int) $value - $min ) % $step ) {
			/* translators: %s: number. */
			return array( 'step' => $this->error( $field, 'step', sprintf( __( 'Choose a number that goes up in steps of %s.', 'liberonda-forms' ), self::show( $step, $ctx['lang'], true ) ) ) );
		}

		return array();
	}

	/**
	 * Nothing of it is no answer.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return is_scalar( $value ) && in_array( (string) $value, array( '', '0' ), true );
	}

	/** What to say when there is none. */
	protected function missing(): string {
		return __( 'Choose how many.', 'liberonda-forms' );
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'invalid', 'min', 'max', 'step' ) );
	}

	/**
	 * Limits and words for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		list( $min, $max, $step ) = $this->bounds( $field );

		return array(
			'data'     => array(
				'min'  => $min,
				'max'  => $max,
				'step' => $step,
			),
			'messages' => $this->said( $field, $lang, array( '', '!x', (string) ( $min - 1 ), (string) ( $max + 1 ), (string) ( $min + 1 ) ) ),
		);
	}

	/**
	 * The box between its two buttons. The buttons wait for the script.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value  = is_scalar( $value ) && preg_match( '/^\d{1,9}$/D', (string) $value ) ? (string) $value : '';
		$name   = '' !== $field['label'] ? $field['label'] : $this->name();
		$button = static function ( $by, $sign, $text ) use ( $ctx ) {
			return '<button type="button" class="lbf-step lbf-box" data-lbf-step="' . $by . '" aria-controls="' . esc_attr( $ctx['id'] ) . '" aria-label="' . esc_attr( $text ) . '" hidden><span aria-hidden="true">' . $sign . '</span></button>';
		};

		return '<span class="lbf-stepper">'
			/* translators: %s: name of a field or product. */
			. $button( -1, '&minus;', sprintf( __( 'Fewer: %s', 'liberonda-forms' ), $name ) )
			. $this->input( 'text', $field, '' === $value ? '' : self::show( $value, $ctx['lang'] ), $ctx, array( 'inputmode' => 'numeric', 'maxlength' => 12, 'autocomplete' => 'off' ) )
			/* translators: %s: name of a field or product. */
			. $button( 1, '+', sprintf( __( 'More: %s', 'liberonda-forms' ), $name ) ) . '</span>';
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'slider' );
	}
}
