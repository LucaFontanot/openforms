<?php
/**
 * A rating from 1 to a maximum the owner chooses.
 */

defined( 'ABSPATH' ) || exit;

class Liberonda_Forms_Sample_Rating extends Liberonda\Forms\Api\Field {

	public function type(): string {
		return 'sample_rating';
	}

	public function name(): string {
		return 'Sample rating';
	}

	public function settings(): array {
		return array(
			array(
				'key'   => 'max',
				'type'  => 'number',
				'label' => 'Highest rating',
			),
			array(
				'key'       => 'hint',
				'type'      => 'text',
				// Offered to translators, with the label and the help.
				'translate' => true,
				'label' => 'Words beside the box',
			),
		);
	}

	public function defaults(): array {
		return array(
			'max'  => 5,
			'hint' => '',
		);
	}

	public function sanitize_config( array $field ): array {
		$field['max']  = min( 10, max( 2, (int) $field['max'] ) );
		$field['hint'] = sanitize_text_field( $field['hint'] );
		return $field;
	}

	public function parse( $raw, array $field ) {
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		return ctype_digit( $raw ) ? (int) $raw : ( '' === $raw ? '' : '!' . $raw );
	}

	public function validate( $value, array $field, array $ctx ): array {
		if ( $this->is_empty( $value ) ) {
			return parent::validate( $value, $field, $ctx );
		}
		if ( ! is_int( $value ) || $value < 1 || $value > $field['max'] ) {
			return array( 'rating' => $this->error( $field, 'rating', sprintf( 'Choose from 1 to %d.', $field['max'] ) ) );
		}
		return array();
	}

	public function control( array $field, $value, array $ctx ): string {
		$input = '<input' . $this->attrs(
			$field,
			$ctx,
			array(
				'type'  => 'number',
				'min'   => 1,
				'max'   => (int) $field['max'],
				'class' => 'lbf-input',
				'value' => is_int( $value ) ? (string) $value : '',
			)
		) . '>';
		return $input . '<span class="lbf-rating-hint">' . esc_html( $field['hint'] ) . '</span>';
	}

	public function format( $value, array $field, string $lang ): string {
		return is_int( $value ) ? $value . '/' . (int) $field['max'] : '';
	}
}
