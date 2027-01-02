<?php
/**
 * Title and text above a group of fields.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * The title is the label; the control is the text below it.
 */
class Section extends Structure {

	/** Type key. */
	public function type(): string {
		return 'section';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Section', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'section';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'content', 'type' => 'textarea', 'label' => __( 'Text', 'liberonda-forms' ), 'default' => '' ),
		);
	}

	/**
	 * The text as paragraphs.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return empty( $field['content'] ) ? '' : '<div class="lbf-section-text">' . wpautop( wp_kses_post( $field['content'] ) ) . '</div>';
	}
}
