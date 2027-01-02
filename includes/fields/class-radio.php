<?php
/**
 * One choice with all options in sight.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One choice with all options in sight.
 */
class Radio extends Choice {

	/** Type key. */
	public function type(): string {
		return 'radio';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Single choice', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'radio';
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
		return $this->ticks( 'radio', $field, $value, $ctx );
	}
}
