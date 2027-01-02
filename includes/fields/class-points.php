<?php
/**
 * A vote on a line of points.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Formula;

defined( 'ABSPATH' ) || exit;

/**
 * Radio buttons in a row, dressed as stars or numbers. They work without a script and with
 * the arrow keys.
 */
abstract class Points extends Input {

	use Probes;

	/** Group in the panel. */
	public function group(): string {
		return 'rating';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/**
	 * The points one can choose.
	 *
	 * @param array $field Field.
	 * @return array Value => what it is called.
	 */
	abstract protected function points( array $field ): array;

	/**
	 * One of the points, in one way of writing.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = self::figures( $raw );

		return preg_match( \Liberonda\Forms\Logic::DECIMAL, $text ) && strlen( $text ) < 10 ? Formula::decimal( (float) $text, 3, true ) : $text;
	}

	/**
	 * Only what is offered.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		// Numbers become integers as keys of a list.
		if ( ! is_string( $value ) || ! in_array( $value, array_map( 'strval', array_keys( $this->points( $field ) ) ), true ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose one of the points.', 'liberonda-forms' ) ) );
		}

		return array();
	}

	/** What to say when nothing is chosen. */
	protected function missing(): string {
		return __( 'Choose a point.', 'liberonda-forms' );
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'invalid' ) );
	}

	/** One radio button. */
	protected function point( array $field, $key, $value, array $ctx, $first, $name ): string {
		$ctx['id'] = $first ? $ctx['id'] : $ctx['id'] . '-' . str_replace( '.', '_', $key );

		return '<input type="radio" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx, array( 'aria-label' => $name ) ) )
			. ' value="' . self::val( $key ) . '"' . ( (string) $key === (string) $value ? ' checked' : '' ) . '>';
	}

	/** Lines of a setting: the names of the points, the first for the lowest. */
	protected static function lines( $text ): array {
		return '' === trim( (string) $text ) ? array() : array_map( 'trim', explode( "\n", trim( (string) $text ) ) );
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'rating' );
	}
}
