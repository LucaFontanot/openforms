<?php
/**
 * A switch.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * On or off, with a price of its own when the owner gives one: "gift wrapping".
 */
class Toggle extends Input {

	/** Type key. */
	public function type(): string {
		return 'toggle';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Switch', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'choice';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'on_text', 'type' => 'text', 'label' => __( 'Words when it is on', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'off_text', 'type' => 'text', 'label' => __( 'Words when it is off', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'amount', 'type' => 'text', 'label' => __( 'Number for calculations', 'liberonda-forms' ), 'help' => __( 'What it counts when it is on, for example its price. Empty counts one.', 'liberonda-forms' ), 'default' => '', 'group' => 'advanced' ),
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array( 'amount' => 'decimal' );
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field           = parent::sanitize_config( $field );
		$field['amount'] = $this->keep_number( $field, 'amount', '' );

		return $field;
	}

	/**
	 * On is "1".
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return '1' === self::clean( $raw ) ? '1' : '0';
	}

	/**
	 * Off is no answer.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return '1' !== $value;
	}

	/** What to say when it must be on. */
	protected function missing(): string {
		return __( 'Switch this on to continue.', 'liberonda-forms' );
	}

	/** The words of a state. */
	private static function words( array $field, $on ): string {
		$own = $field[ $on ? 'on_text' : 'off_text' ];

		return '' !== $own ? $own : ( $on ? __( 'Yes', 'liberonda-forms' ) : __( 'No', 'liberonda-forms' ) );
	}

	/**
	 * A box to tick that looks like a switch.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<span class="lbf-switch"><input type="checkbox" role="switch" '
			. trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx ) )
			. ' value="1"' . ( '1' === $value ? ' checked' : '' ) . '><span class="lbf-switch-on" aria-hidden="true">' . esc_html( self::words( $field, true ) )
			. '</span><span class="lbf-switch-off" aria-hidden="true">' . esc_html( self::words( $field, false ) ) . '</span></span>';
	}

	/**
	 * The words the visitor saw.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return self::words( $field, '1' === $value );
	}
}
