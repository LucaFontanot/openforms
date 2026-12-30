<?php
/**
 * A text that should not be missed.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Icons;
use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A coloured box with an icon.
 */
class Alert extends Display {

	const ICONS = array(
		'info'    => 'info',
		'success' => 'circle-check',
		'warning' => 'triangle-alert',
		'danger'  => 'octagon-alert',
	);

	/** Type key. */
	public function type(): string {
		return 'alert';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Notice box', 'openforms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'tone',
				'type'    => 'select',
				'label'   => __( 'Kind', 'openforms' ),
				'choices' => array(
					'info'    => __( 'Information', 'openforms' ),
					'success' => __( 'Good news', 'openforms' ),
					'warning' => __( 'Take care', 'openforms' ),
					'danger'  => __( 'Important', 'openforms' ),
				),
				'default' => 'info',
				'group'   => 'content',
			),
			array( 'key' => 'content', 'type' => 'rich', 'label' => __( 'Text', 'openforms' ), 'default' => '', 'group' => 'content' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$content          = isset( $field['content'] ) ? $field['content'] : '';
		$field            = parent::sanitize_config( $field );
		$field['content'] = Schema::rich( $content );

		return $field;
	}

	/**
	 * The box. The kind is in the icon and the colour only, so the words must say it too.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$icon = Icons::has( isset( $field['icon'] ) ? $field['icon'] : '' ) ? $field['icon'] : self::ICONS[ $field['tone'] ];

		return '<div class="opf-alert opf-alert-' . esc_attr( $field['tone'] ) . '" role="note">' . Icons::svg( $icon ) . '<div class="opf-alert-body">'
			. ( '' === $field['label'] ? '' : '<strong class="opf-alert-title">' . esc_html( $field['label'] ) . '</strong>' )
			. wp_kses_post( wpautop( $field['content'] ) ) . '</div></div>';
	}
}
