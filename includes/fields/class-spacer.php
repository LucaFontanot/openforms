<?php
/**
 * Empty room.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Space between two fields.
 */
class Spacer extends Display {

	/** Type key. */
	public function type(): string {
		return 'spacer';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Space', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'space_height', 'type' => 'number', 'label' => __( 'Height in pixels', 'liberonda-forms' ), 'default' => 32, 'min' => 4, 'max' => 400, 'group' => 'look' ),
			array( 'key' => 'wide_only', 'type' => 'toggle', 'label' => __( 'Only where there is room: none on a phone', 'liberonda-forms' ), 'default' => false, 'group' => 'look' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field                 = parent::sanitize_config( $field );
		$field['space_height'] = is_int( $field['space_height'] ) ? max( 4, min( 400, $field['space_height'] ) ) : $field['space_height'];

		return $field;
	}

	/**
	 * The room.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<div class="lbf-space' . ( $field['wide_only'] ? ' lbf-space-wide' : '' ) . '" style="block-size:' . (int) $this->number_setting( $field, 'space_height', 32 ) . 'px" aria-hidden="true"></div>';
	}
}
