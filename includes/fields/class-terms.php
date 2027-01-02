<?php
/**
 * Acceptance of the terms.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Acceptance of the terms.
 */
class Terms extends Consent {

	/** Type key. */
	public function type(): string {
		return 'terms';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Terms', 'liberonda-forms' );
	}

	/** The text when the owner wrote none. */
	protected function sentence(): string {
		return __( 'I accept the [terms](terms).', 'liberonda-forms' );
	}
}
