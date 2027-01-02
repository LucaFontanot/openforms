<?php
/**
 * The field nobody can see.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * A person cannot fill in the trap, but a browser that fills everything by itself
 * can, so it leads to quarantine and never to loss.
 */
class Trap extends Signal {

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		$name  = Guard::trap( $ctx['form_id'] );
		$value = isset( $ctx['post'][ $name ] ) ? $ctx['post'][ $name ] : '';
		if ( '' === $value || array() === $value ) {
			return array();
		}
		// Alone, next to the marks of a person, it is what a password manager does: ask for the calculation.
		return array( $this->reason( 'trap', self::human( $ctx ) ? 30 : 60, __( 'A hidden field that people cannot see was filled in.', 'liberonda-forms' ) ) );
	}

	private static function human( array $ctx ) {
		$signals = $ctx['signals'];
		return $ctx['js'] && ( 'ok' === $ctx['token_state'] || 'old' === $ctx['token_state'] ) && empty( $signals['webdriver'] )
			&& ( ! empty( $signals['keys'] ) || ! empty( $signals['pointer'] ) || ! empty( $signals['paste'] ) );
	}
}
