<?php
/**
 * From one date to another.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Two dates, the second not before the first.
 */
class Daterange extends Date {

	/** Type key. */
	public function type(): string {
		return 'daterange';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Date range', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'daterange';
	}

	/** Two controls. */
	public function is_group(): bool {
		return true;
	}

	/** Parts of the value. */
	public function parts(): array {
		return array(
			'from' => __( 'From', 'openforms' ),
			'to'   => __( 'To', 'openforms' ),
		);
	}

	/**
	 * Both dates.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = array();
		foreach ( array( 'from', 'to' ) as $part ) {
			$value[ $part ] = substr( self::figures( is_array( $raw ) && isset( $raw[ $part ] ) ? $raw[ $part ] : '' ), 0, 20 );
		}

		return $value;
	}

	/**
	 * Empty when both are.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return ! is_array( $value ) || ( empty( $value['from'] ) && empty( $value['to'] ) );
	}

	/**
	 * Each date as a date field, then their order.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		if ( $this->is_empty( $value ) && empty( $ctx['required'] ) ) {
			return array();
		}

		$errors = array();
		foreach ( array( 'from', 'to' ) as $part ) {
			$date = isset( $value[ $part ] ) ? $value[ $part ] : '';
			if ( '' === $date ) {
				$errors[ $part . ':required' ] = $this->error( $field, 'required', __( 'Choose a date.', 'openforms' ) );
				continue;
			}
			foreach ( $this->check( $date, $field, $ctx ) as $code => $message ) {
				$errors[ $part . ':' . $code ] = $message;
			}
		}

		if ( ! $errors && $value['from'] > $value['to'] ) {
			$errors['to:order'] = $this->error( $field, 'order', __( 'The end date cannot be before the start date.', 'openforms' ) );
		}

		return $errors;
	}

	/**
	 * Two date inputs.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$html = '<span class="opf-parts">';
		foreach ( $this->parts() as $part => $label ) {
			$html .= '<span class="opf-part opf-part-' . $part . '" data-opf-part="' . $part . '"><label for="' . esc_attr( $ctx['id'] . '-' . $part ) . '">'
				. esc_html( $label ) . '</label>'
				. $this->input( 'date', $field, isset( $value[ $part ] ) ? $value[ $part ] : '', $ctx, self::limits( $field ), $part )
				. '</span>';
		}

		return $html . '</span>';
	}

	/**
	 * Both dates.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		if ( $this->is_empty( $value ) ) {
			return '';
		}

		return self::show( isset( $value['from'] ) ? $value['from'] : '' ) . ' – ' . self::show( isset( $value['to'] ) ? $value['to'] : '' );
	}
}
