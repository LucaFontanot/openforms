<?php
/**
 * A line.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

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
		return __( 'Line', 'openforms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'line_style',
				'type'    => 'select',
				'label'   => __( 'Line', 'openforms' ),
				'choices' => array(
					'solid'  => __( 'Solid', 'openforms' ),
					'dashed' => __( 'Dashed', 'openforms' ),
					'dotted' => __( 'Dotted', 'openforms' ),
					'double' => __( 'Double', 'openforms' ),
				),
				'default' => 'solid',
				'group'   => 'look',
			),
			array( 'key' => 'line_width', 'type' => 'number', 'label' => __( 'Thickness in pixels', 'openforms' ), 'default' => 1, 'min' => 1, 'max' => 12, 'group' => 'look' ),
			array( 'key' => 'line_color', 'type' => 'color', 'label' => __( 'Colour', 'openforms' ), 'default' => '', 'group' => 'look' ),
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
		$style = '--opf-line:' . $width . 'px ' . $field['line_style'] . ( $field['line_color'] ? ' ' . $field['line_color'] : ' var(--opf-border)' );
		if ( '' === $field['label'] ) {
			return '<hr class="opf-line" style="' . esc_attr( $style ) . '">';
		}

		return '<div class="opf-line opf-line-word" style="' . esc_attr( $style ) . '"><span>' . esc_html( $field['label'] ) . '</span></div>';
	}
}
