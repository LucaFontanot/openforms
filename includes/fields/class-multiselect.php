<?php
/**
 * Several choices from a list.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Several choices from a list.
 */
class Multiselect extends Choice {

	/** Type key. */
	public function type(): string {
		return 'multiselect';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Multiple choice menu', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'multiselect';
	}

	/** Several values. */
	protected function multiple(): bool {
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
		return $this->dropdown( $field, $value, $ctx );
	}
}
