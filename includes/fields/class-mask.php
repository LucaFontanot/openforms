<?php
/**
 * Text with a fixed shape.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A pattern of 9 (digit), a (letter), * (either) and literal characters.
 */
class Mask extends Input {

	use Affixed;

	/** Type key. */
	public function type(): string {
		return 'mask';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Fixed format', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'mask';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'mask', 'type' => 'text', 'label' => __( 'Format', 'liberonda-forms' ), 'help' => __( '9 is a digit, a is a letter, * is either. Anything else is written as it is.', 'liberonda-forms' ), 'default' => '', 'group' => 'format' ),
			self::unique_setting(),
		);
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + self::unique_error();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field         = parent::sanitize_config( $field );
		$field['mask'] = substr( self::clean( isset( $field['mask'] ) ? $field['mask'] : '' ), 0, 100 );

		return $field;
	}

	/**
	 * Digits of any script.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return self::figures( $raw );
	}

	/**
	 * The value must follow the pattern.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$mask = isset( $field['mask'] ) ? (string) $field['mask'] : '';

		if ( '' === $mask ) {
			return $this->check_length( $value, $field, 200 );
		}

		$pattern = '';
		foreach ( (array) preg_split( '//u', $mask, -1, PREG_SPLIT_NO_EMPTY ) as $sign ) {
			$classes  = array(
				'9' => '[0-9]',
				'a' => '\p{L}',
				'*' => '[\p{L}0-9]',
			);
			$pattern .= isset( $classes[ $sign ] ) ? $classes[ $sign ] : preg_quote( $sign, '~' );
		}

		if ( preg_match( '~^' . $pattern . '$~Du', $value ) ) {
			return array();
		}

		/* translators: %s: pattern such as 99-aa. */
		$message = sprintf( __( 'Use this format: %s (9 is a digit, a is a letter).', 'liberonda-forms' ), $mask );

		return array( 'invalid' => $this->error( $field, 'invalid', $message ) );
	}

	/**
	 * The input, with the pattern for the script.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$mask = isset( $field['mask'] ) ? (string) $field['mask'] : '';

		return $this->input(
			'text',
			$field,
			$value,
			$ctx,
			array(
				'data-lbf-mask' => $mask,
				// The numeric keypad has no dashes or dots.
				'inputmode'     => preg_match( '/^9+$/', $mask ) ? 'numeric' : '',
				'maxlength'     => '' === $mask ? 200 : self::length( $mask ),
			)
		);
	}

	/** Script. */
	public function scripts( array $field ): array {
		return empty( $field['mask'] ) ? array() : array( 'mask' );
	}
}
