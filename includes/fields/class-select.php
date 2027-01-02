<?php
/**
 * One choice from a drop-down menu.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One choice from a drop-down menu.
 */
class Select extends Choice {

	/** Type key. */
	public function type(): string {
		return 'select';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Menu', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'select';
	}

	/**
	 * The control.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return $this->dropdown( $field, $value, $ctx );
	}
}
