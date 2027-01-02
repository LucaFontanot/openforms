<?php
/**
 * A line.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A line across the form, with a word in the middle if there is a label.
 */
class Divider extends Display {

	/** Type key. */
	public function type(): string {
		return 'divider';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Line', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'line_style',
				'type'    => 'select',
				'label'   => __( 'Line', 'liberonda-forms' ),
				'choices' => array(
					'solid'  => __( 'Solid', 'liberonda-forms' ),
					'dashed' => __( 'Dashed', 'liberonda-forms' ),
					'dotted' => __( 'Dotted', 'liberonda-forms' ),
					'double' => __( 'Double', 'liberonda-forms' ),
				),
				'default' => 'solid',
				'group'   => 'look',
			),
			array( 'key' => 'line_width', 'type' => 'number', 'label' => __( 'Thickness in pixels', 'liberonda-forms' ), 'default' => 1, 'min' => 1, 'max' => 12, 'group' => 'look' ),
			array( 'key' => 'line_color', 'type' => 'color', 'label' => __( 'Colour', 'liberonda-forms' ), 'default' => '', 'group' => 'look' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field               = parent::sanitize_config( $field );
		$field['line_color'] = (string) sanitize_hex_color( $field['line_color'] );
		$field['line_width'] = is_int( $field['line_width'] ) ? max( 1, min( 12, $field['line_width'] ) ) : $field['line_width'];

		return $field;
	}

	/**
	 * The line.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		// A double line needs three pixels to be seen as two.
		$width = max( 'double' === $field['line_style'] ? 3 : 1, (int) $this->number_setting( $field, 'line_width', 1 ) );
		$style = '--lbf-line:' . $width . 'px ' . $field['line_style'] . ( $field['line_color'] ? ' ' . $field['line_color'] : ' var(--lbf-border)' );
		if ( '' === $field['label'] ) {
			return '<hr class="lbf-line" style="' . esc_attr( $style ) . '">';
		}

		return '<div class="lbf-line lbf-line-word" style="' . esc_attr( $style ) . '"><span>' . esc_html( $field['label'] ) . '</span></div>';
	}
}
