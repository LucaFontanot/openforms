<?php
/**
 * A text that should not be missed.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Icons;
use Liberonda\Forms\Schema;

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
		return __( 'Notice box', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'tone',
				'type'    => 'select',
				'label'   => __( 'Kind', 'liberonda-forms' ),
				'choices' => array(
					'info'    => __( 'Information', 'liberonda-forms' ),
					'success' => __( 'Good news', 'liberonda-forms' ),
					'warning' => __( 'Take care', 'liberonda-forms' ),
					'danger'  => __( 'Important', 'liberonda-forms' ),
				),
				'default' => 'info',
				'group'   => 'content',
			),
			array( 'key' => 'content', 'type' => 'rich', 'label' => __( 'Text', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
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

		return '<div class="lbf-alert lbf-alert-' . esc_attr( $field['tone'] ) . '" role="note">' . Icons::svg( $icon ) . '<div class="lbf-alert-body">'
			. ( '' === $field['label'] ? '' : '<strong class="lbf-alert-title">' . esc_html( $field['label'] ) . '</strong>' )
			. wp_kses_post( wpautop( $field['content'] ) ) . '</div></div>';
	}
}
