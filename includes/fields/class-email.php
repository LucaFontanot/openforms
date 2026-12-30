<?php
/**
 * E-mail address.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Email_Address;

defined( 'ABSPATH' ) || exit;

/**
 * E-mail address, typed twice when asked.
 */
class Email extends Input {

	/** Type key. */
	public function type(): string {
		return 'email';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'E-mail', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'email';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'confirm', 'type' => 'toggle', 'label' => __( 'Ask to type it twice', 'openforms' ), 'default' => false ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array( 'confirm' => false );
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field['confirm'] = ! empty( $field['confirm'] );

		return $field;
	}

	/**
	 * The address in its stored form.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return Email_Address::stored( self::clean( self::main( $raw ) ) );
	}

	/**
	 * A plausible address, equal to its copy.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! is_email( $value ) && Email_Address::compatibility( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write the address with ordinary letters: full-width letters cannot be used.', 'openforms' ) ) );
		}
		if ( strlen( $value ) > 254 || ! is_email( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write an e-mail address, for example name@example.com.', 'openforms' ) ) );
		}

		if ( ! empty( $field['confirm'] ) && 0 !== strcasecmp( Email_Address::stored( self::clean( isset( $ctx['confirm'] ) ? $ctx['confirm'] : '' ) ), $value ) ) {
			return array( 'confirm' => $this->error( $field, 'confirm', __( 'Write the same address in both boxes.', 'openforms' ) ) );
		}

		return array();
	}

	/**
	 * One input, or two.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value = Email_Address::readable( $value );
		$extra = array(
			'autocomplete' => 'email',
			'inputmode'    => 'email',
			'maxlength'    => 254,
			'spellcheck'   => 'false',
		);

		if ( empty( $field['confirm'] ) ) {
			return $this->input( 'email', $field, $value, $ctx, $extra );
		}

		$main         = $ctx;
		$main['name'] = $ctx['name'] . '[value]';

		$again         = $ctx;
		$again['name'] = $ctx['name'] . '[confirm]';
		$again['id']   = $ctx['id'] . '-confirm';

		return $this->input( 'email', $field, $value, $main, $extra )
			. '<span class="opf-part opf-part-confirm"><label for="' . esc_attr( $again['id'] ) . '">'
			. esc_html__( 'Write the address again', 'openforms' ) . '</label>'
			// What was typed here is not sent back: after an error it is typed again only if wrong.
			. $this->input( 'email', array_merge( $field, array( 'placeholder' => '' ) ), $value, $again, $extra )
			. '</span>';
	}

	/**
	 * The address as people write it.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return Email_Address::readable( $value );
	}
}
