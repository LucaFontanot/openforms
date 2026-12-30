<?php
/**
 * Single line of text.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Text.
 */
class Text extends Field {

	/**
	 * Name used in documents.
	 */
	public function type(): string {
		return 'text';
	}

	/**
	 * Translated name.
	 */
	public function name(): string {
		return __( 'Text', 'openforms' );
	}

	/**
	 * Length limits and autofill.
	 */
	public function settings(): array {
		return array(
			array(
				'key'     => 'minlength',
				'type'    => 'number',
				'label'   => __( 'Minimum length', 'openforms' ),
				'help'    => __( '0 means no minimum.', 'openforms' ),
				'default' => 0,
			),
			array(
				'key'     => 'maxlength',
				'type'    => 'number',
				'label'   => __( 'Maximum length', 'openforms' ),
				'help'    => __( '0 means no maximum.', 'openforms' ),
				'default' => 0,
			),
			array(
				'key'      => 'autocomplete',
				'type'     => 'text',
				'label'    => __( 'Autofill', 'openforms' ),
				'help'     => __( 'What the browser may fill in, for example organization.', 'openforms' ),
				'default'  => '',
				'advanced' => true,
			),
		);
	}

	/**
	 * Always one line.
	 *
	 * @param mixed $raw   Posted value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return Schema::line( $raw );
	}

	/**
	 * Checks required and length.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		$errors = parent::validate( $value, $field, $ctx );
		if ( $errors || $this->is_empty( $value ) ) {
			return $errors;
		}
		$length = mb_strlen( (string) $value, 'UTF-8' );
		$min    = $this->number_setting( $field, 'minlength', 0 );
		if ( $min && $length < $min ) {
			/* translators: %d: number of characters. */
			$errors['minlength'] = $this->error( $field, 'minlength', sprintf( __( 'Enter at least %d characters.', 'openforms' ), $min ) );
		}
		$max = $this->number_setting( $field, 'maxlength', 0 );
		if ( $max && $length > $max ) {
			/* translators: %d: number of characters. */
			$errors['maxlength'] = $this->error( $field, 'maxlength', sprintf( __( 'Enter no more than %d characters.', 'openforms' ), $max ) );
		}
		return $errors;
	}

	/**
	 * A text input with its limits.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<input' . $this->attrs(
			$field,
			$ctx,
			array(
				'type'      => 'text',
				'class'     => 'opf-input',
				'value'     => is_scalar( $value ) ? (string) $value : '',
				'minlength' => $this->number_setting( $field, 'minlength' ) ? $this->number_setting( $field, 'minlength' ) : null,
				'maxlength' => $this->number_setting( $field, 'maxlength' ) ? $this->number_setting( $field, 'maxlength' ) : null,
			)
		) . '>';
	}
}
