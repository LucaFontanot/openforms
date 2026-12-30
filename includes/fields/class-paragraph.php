<?php
/**
 * A text.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Written text between the fields, without any HTML to know.
 */
class Paragraph extends Display {

	/** Type key. */
	public function type(): string {
		return 'paragraph';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Text', 'openforms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'content', 'type' => 'rich', 'label' => __( 'Text', 'openforms' ), 'default' => '', 'group' => 'content' ),
			self::side(),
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
	 * The text.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<div class="opf-text opf-at-' . esc_attr( $field['text_align'] ) . '">' . wp_kses_post( wpautop( $field['content'] ) ) . '</div>';
	}
}
