<?php
/**
 * Yes or no.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Two radio buttons; no answer stays apart from "no".
 */
class Yesno extends Input {

	use Choice_Looks;

	/** Type key. */
	public function type(): string {
		return 'yesno';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Yes or no', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'choice';
	}

	/** Icon name. */
	public function icon(): string {
		return 'yesno';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** Extra settings. */
	public function settings(): array {
		return array_merge(
			array(
				array( 'key' => 'yes_label', 'type' => 'text', 'label' => __( 'Text of “Yes”', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'choices' ),
				array( 'key' => 'no_label', 'type' => 'text', 'label' => __( 'Text of “No”', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'choices' ),
			),
			$this->look_settings( false )
		);
	}

	/**
	 * The words of the two answers.
	 *
	 * @param array $field Field.
	 */
	private static function words( array $field ): array {
		return array(
			'1' => ! empty( $field['yes_label'] ) ? $field['yes_label'] : __( 'Yes', 'liberonda-forms' ),
			'0' => ! empty( $field['no_label'] ) ? $field['no_label'] : __( 'No', 'liberonda-forms' ),
		);
	}

	/**
	 * Keeps anything else as typed, for validate to refuse.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return substr( self::clean( $raw ), 0, 10 );
	}

	/**
	 * Only "1" and "0".
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		return '1' === $value || '0' === $value ? array() : array( 'invalid' => $this->error( $field, 'invalid', $this->missing() ) );
	}

	/** What to say when not answered. */
	protected function missing(): string {
		return __( 'Choose yes or no.', 'liberonda-forms' );
	}

	/**
	 * The two buttons.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$html = '<span class="' . esc_attr( self::list_class( $field ) ) . '">';
		foreach ( self::words( $field ) as $key => $label ) {
			$own       = $ctx;
			$own['id'] = 1 === $key ? $ctx['id'] : $ctx['id'] . '-1';
			$html     .= self::choice(
				array( 'value' => $key, 'label' => $label ),
				'<input type="radio" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own ) )
					. ' value="' . $key . '"' . ( (string) $key === $value ? ' checked' : '' ) . '>',
				$field
			);
		}

		return $html . '</span>';
	}

	/**
	 * Yes, No, or nothing.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$words = self::words( $field );

		return '1' === $value || '0' === $value ? $words[ $value ] : '';
	}
}
