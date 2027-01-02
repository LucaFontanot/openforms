<?php
/**
 * How long the form took to fill in.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Forms filled in faster than a person can type.
 */
class Timing extends Signal {

	/** {@inheritDoc} */
	public function check( array $ctx ) {
		$ms = isset( $ctx['signals']['ms'] ) && is_numeric( $ctx['signals']['ms'] ) ? (float) $ctx['signals']['ms'] : null;
		// The token may be fetched just before sending, so its age counts only when the script said nothing.
		if ( null === $ms && 'ok' === $ctx['token_state'] ) {
			$ms = 1000 * max( 0, time() - (int) $ctx['token']['t'] );
		}
		if ( null === $ms ) {
			return array();
		}
		$seconds = max( 0, $ms / 1000 );
		$min     = max( 0, (int) Settings::get( 'spam.min_seconds' ) );
		if ( $seconds >= $min ) {
			return array();
		}
		/* translators: %s: seconds, for example 0.4. */
		$text = sprintf( __( 'Filled in %s seconds.', 'liberonda-forms' ), number_format_i18n( $seconds, 1 ) );
		return array( $this->reason( 'fast', $seconds < 1 ? 30 : 15, $text ) );
	}
}
