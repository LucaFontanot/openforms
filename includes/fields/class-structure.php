<?php
/**
 * Shared base of what only shows something.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * No answer, no required mark.
 */
abstract class Structure extends Field {

	/** Group in the panel. */
	public function group(): string {
		return 'structure';
	}

	/** Collects nothing. */
	public function is_input(): bool {
		return false;
	}

	/**
	 * Never a value.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return '';
	}

	/**
	 * Nothing to check.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		return array();
	}

	/**
	 * Nothing to show.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '';
	}

	/**
	 * Nothing to write.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return '';
	}
}
