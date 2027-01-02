<?php
/**
 * What the script saw in the browser.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * Weak signals: anybody can fake them, but plain automation does not.
 */
class Browser extends Signal {

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		$signals = $ctx['signals'];
		if ( ! $signals ) {
			return $ctx['js'] ? array( $this->reason( 'no_signals', 10, __( 'The browser sent no information about how the form was filled in.', 'liberonda-forms' ) ) ) : array();
		}
		$out = array();
		if ( ! empty( $signals['webdriver'] ) ) {
			$out[] = $this->reason( 'webdriver', 35, __( 'The browser says it is driven by a program.', 'liberonda-forms' ) );
		}
		if ( empty( $signals['keys'] ) && empty( $signals['pointer'] ) && empty( $signals['paste'] ) ) {
			$out[] = $this->reason( 'no_input', 10, __( 'No key, mouse or touch was used to fill in the form.', 'liberonda-forms' ) );
		}
		return $out;
	}
}
