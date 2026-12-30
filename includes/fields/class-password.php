<?php
/**
 * A new password.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Checked, then dropped: never stored, mailed, logged or printed back.
 */
class Password extends Input {

	/** Type key. */
	public function type(): string {
		return 'password';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Password', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'password';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'minlength', 'type' => 'number', 'label' => __( 'Fewest characters', 'openforms' ), 'default' => 8 ),
			array( 'key' => 'confirm', 'type' => 'toggle', 'label' => __( 'Ask to type it twice', 'openforms' ), 'default' => false ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'minlength' => 8,
			'confirm'   => false,
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array( 'minlength' => 'whole' );
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$min                = $this->keep_number( $field, 'minlength', 8 );
		$field['minlength'] = is_int( $min ) ? min( 128, max( 1, $min ) ) : $min;
		$field['confirm']   = ! empty( $field['confirm'] );

		return $field;
	}

	/**
	 * Exactly as typed: trimming or cleaning would change the password.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$raw = self::main( $raw );

		return is_string( $raw ) ? substr( $raw, 0, 4097 ) : '';
	}

	/**
	 * Length and confirmation.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$min = $this->number_setting( $field, 'minlength', 8 );

		if ( self::length( $value ) < $min || strlen( $value ) > 4096 ) {
			/* translators: %d: number of characters. */
			return array( 'minlength' => $this->error( $field, 'minlength', sprintf( __( 'Use at least %d characters.', 'openforms' ), $min ) ) );
		}

		if ( ! empty( $field['confirm'] ) && ( ! isset( $ctx['confirm'] ) || $ctx['confirm'] !== $value ) ) {
			return array( 'confirm' => $this->error( $field, 'confirm', __( 'Write the same password in both boxes.', 'openforms' ) ) );
		}

		return array();
	}

	/**
	 * Empty inputs, whatever was sent.
	 *
	 * @param array $field Field.
	 * @param mixed $value Never printed.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$extra = array(
			'autocomplete' => 'new-password',
			'maxlength'    => 4096,
		);

		if ( empty( $field['confirm'] ) ) {
			return $this->input( 'password', $field, '', $ctx, $extra );
		}

		$main         = $ctx;
		$main['name'] = $ctx['name'] . '[value]';

		$again         = $ctx;
		$again['name'] = $ctx['name'] . '[confirm]';
		$again['id']   = $ctx['id'] . '-confirm';

		return $this->input( 'password', $field, '', $main, $extra )
			. '<span class="opf-part opf-part-confirm"><label for="' . esc_attr( $again['id'] ) . '">'
			. esc_html__( 'Write the password again', 'openforms' ) . '</label>'
			. $this->input( 'password', array_merge( $field, array( 'placeholder' => '' ) ), '', $again, $extra )
			. '</span>';
	}

	/**
	 * Never shows the password.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return $this->is_empty( $value ) ? '' : '••••';
	}
}
