<?php
/**
 * Free content between fields.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * HTML of the kind a post allows.
 */
class Html extends Structure {

	/** Type key. */
	public function type(): string {
		return 'html';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Free content', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'html';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'content', 'type' => 'textarea', 'label' => __( 'HTML', 'openforms' ), 'default' => '' ),
		);
	}

	/**
	 * Cleans the content when saved.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field['content'] = wp_kses_post( isset( $field['content'] ) && is_string( $field['content'] ) ? $field['content'] : '' );

		return $field;
	}

	/**
	 * The content, cleaned again: a translation may come from elsewhere.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<div class="opf-html">' . wp_kses_post( isset( $field['content'] ) ? $field['content'] : '' ) . '</div>';
	}
}
