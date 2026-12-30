<?php
/**
 * A title.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * A title with a line of text under it. Unlike a section it holds no fields.
 */
class Heading extends Display {

	/** Type key. */
	public function type(): string {
		return 'heading';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Title', 'openforms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'level',
				'type'    => 'select',
				'label'   => __( 'Level', 'openforms' ),
				'help'    => __( 'Screen readers use it to find their way: do not skip levels.', 'openforms' ),
				'choices' => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
				),
				'default' => 'h3',
				'group'   => 'content',
			),
			self::side(),
		);
	}

	/**
	 * The title.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$icon = Icons::svg( isset( $field['icon'] ) ? $field['icon'] : '' );

		return '<div class="opf-heading opf-at-' . esc_attr( $field['text_align'] ) . '"><' . $field['level'] . ' class="opf-heading-title">' . $icon . esc_html( $field['label'] ) . '</' . $field['level'] . '>'
			. ( '' === $field['help'] ? '' : '<div class="opf-heading-text">' . wp_kses_post( $field['help'] ) . '</div>' ) . '</div>';
	}
}
