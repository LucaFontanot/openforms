<?php
/**
 * Consent about personal data.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Consent about personal data.
 */
class Privacy extends Consent {

	/** Type key. */
	public function type(): string {
		return 'privacy';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Privacy consent', 'liberonda-forms' );
	}

	/** The text when the owner wrote none. */
	protected function sentence(): string {
		return __( 'I have read the [privacy policy](privacy).', 'liberonda-forms' );
	}
}
