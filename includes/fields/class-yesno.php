<?php
/**
 * Yes or no.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Two radio buttons; no answer stays apart from "no".
 */
class Yesno extends Input {

	/** Type key. */
	public function type(): string {
		return 'yesno';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Yes or no', 'openforms' );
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
		return __( 'Choose yes or no.', 'openforms' );
	}

	/**
	 * The two buttons.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$html = '<span class="opf-choices">';
		foreach ( array( '1' => __( 'Yes', 'openforms' ), '0' => __( 'No', 'openforms' ) ) as $key => $label ) {
			$own       = $ctx;
			$own['id'] = 1 === $key ? $ctx['id'] : $ctx['id'] . '-1';
			$html     .= '<label class="opf-choice"><input type="radio" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own ) )
				. ' value="' . $key . '"' . ( (string) $key === $value ? ' checked' : '' ) . '> <span>' . esc_html( $label ) . '</span></label>';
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
		if ( '1' === $value ) {
			return __( 'Yes', 'openforms' );
		}

		return '0' === $value ? __( 'No', 'openforms' ) : '';
	}
}
