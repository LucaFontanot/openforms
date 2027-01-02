<?php
/**
 * A title.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Icons;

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
		return __( 'Title', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'level',
				'type'    => 'select',
				'label'   => __( 'Level', 'liberonda-forms' ),
				'help'    => __( 'Screen readers use it to find their way: do not skip levels.', 'liberonda-forms' ),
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

		return '<div class="lbf-heading lbf-at-' . esc_attr( $field['text_align'] ) . '"><' . $field['level'] . ' class="lbf-heading-title">' . $icon . esc_html( $field['label'] ) . '</' . $field['level'] . '>'
			. ( '' === $field['help'] ? '' : '<div class="lbf-heading-text">' . wp_kses_post( $field['help'] ) . '</div>' ) . '</div>';
	}
}
