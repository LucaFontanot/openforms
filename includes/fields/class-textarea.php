<?php
/**
 * Text on several lines.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A text area.
 */
class Textarea extends Input {

	/** Longest text when the field sets none. */
	const MAX = 10000;

	/** Type key. */
	public function type(): string {
		return 'textarea';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Text area', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'textarea';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'rows', 'type' => 'number', 'label' => __( 'Visible lines', 'openforms' ), 'default' => 5 ),
			array( 'key' => 'minlength', 'type' => 'number', 'label' => __( 'Fewest characters', 'openforms' ), 'default' => 0, 'advanced' => true ),
			array( 'key' => 'maxlength', 'type' => 'number', 'label' => __( 'Most characters', 'openforms' ), 'default' => 0, 'advanced' => true ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'rows'      => 5,
			'minlength' => 0,
			'maxlength' => 0,
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array(
			'rows'      => 'whole',
			'minlength' => 'whole',
			'maxlength' => 'whole',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$rows               = $this->keep_number( $field, 'rows', 5 );
		$field['rows']      = is_int( $rows ) ? min( 40, max( 2, $rows ) ) : $rows;
		$field['minlength'] = $this->keep_number( $field, 'minlength', 0 );
		$field['maxlength'] = $this->keep_number( $field, 'maxlength', 0 );

		return $field;
	}

	/**
	 * Keeps line breaks.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return self::clean( $raw, true );
	}

	/**
	 * Length limits.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		return $this->check_length( $value, $field, self::MAX );
	}

	/**
	 * The text area.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$extra = array(
			'class'     => 'opf-input',
			'rows'      => $this->number_setting( $field, 'rows', 5 ),
			'maxlength' => $this->number_setting( $field, 'maxlength', 0 ) ? $this->number_setting( $field, 'maxlength' ) : self::MAX,
		);

		// The first line break after the tag is dropped by the browser.
		return '<textarea ' . trim( $this->attrs( $field, $ctx, $extra ) ) . ">\n"
			. esc_textarea( is_string( $value ) ? $value : '' ) . '</textarea>';
	}
}
