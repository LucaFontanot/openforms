<?php
/**
 * User name.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A name to sign in with.
 */
class Username extends Input {

	use Affixed;

	/** Type key. */
	public function type(): string {
		return 'username';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'User name', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'username';
	}

	/** Extra settings. */
	public function settings(): array {
		return array( self::unique_setting() );
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + self::unique_error();
	}

	/**
	 * Characters WordPress accepts in a user name. Whether it is taken is never told.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( preg_match( '/^[\p{L}\p{M}\p{N} _.\-@]{3,60}$/Du', $value ) ) {
			return array();
		}

		return array( 'invalid' => $this->error( $field, 'invalid', __( 'Use 3 to 60 letters, digits, spaces or . _ - @', 'liberonda-forms' ) ) );
	}

	/**
	 * The input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return $this->input( 'text', $field, $value, $ctx, array( 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => 60 ) );
	}
}
