<?php
/**
 * Several choices with all options in sight.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Several choices with all options in sight.
 */
class Checkboxes extends Choice {

	/** Type key. */
	public function type(): string {
		return 'checkboxes';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Checkboxes', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'checkboxes';
	}

	/** Several values. */
	protected function multiple(): bool {
		return true;
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/**
	 * The control.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return $this->ticks( 'checkbox', $field, $value, $ctx );
	}
}
