<?php
/**
 * State, province or region.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * A list where the country is known and has one, free text elsewhere.
 */
class State extends Regional {

	/** Type key. */
	public function type(): string {
		return 'state';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'State or province', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'state';
	}

	/**
	 * The code, when the country is fixed and the name or code is known.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = substr( self::state_text( self::clean( $raw ) ), 0, 100 );
		$code = empty( $field['country_field'] ) && ! empty( $field['country'] ) ? Countries::find_state( $field['country'], $text ) : '';

		return '' !== $code ? $code : $text;
	}

	/**
	 * Must be in the list of the country, when it has one.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$country = self::applies( $field, $ctx );
		$data    = Countries::get( $country );

		if ( empty( $data['states'] ) || ! in_array( $country, Countries::STRICT, true ) || '' !== Countries::find_state( $country, $value ) ) {
			return array();
		}

		return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose one from the list, or write its full name.', 'liberonda-forms' ) ) );
	}

	/**
	 * A select when the list is known at render time.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value  = is_string( $value ) ? $value : '';
		$states = empty( $field['country_field'] ) && ! empty( $field['country'] ) ? Countries::states( $field['country'], $ctx['lang'] ) : array();

		if ( ! $states ) {
			return $this->input( 'text', $field, $value, $ctx, array( 'autocomplete' => 'address-level1', 'maxlength' => 100 ) );
		}

		return $this->select_state(
			trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx, array( 'class' => 'lbf-input', 'autocomplete' => 'address-level1' ) ) ),
			$field['country'],
			$states,
			$value
		);
	}

	/**
	 * The script lets a state that is not in the list be typed.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return empty( $field['country_field'] ) && ! empty( $field['country'] ) && ! in_array( $field['country'], Countries::STRICT, true )
			&& Countries::states( $field['country'], 'en_US' ) ? array( 'address' ) : array();
	}

	/**
	 * Name of the state when the country is fixed.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$states = empty( $field['country_field'] ) && ! empty( $field['country'] ) ? Countries::states( $field['country'], $lang ) : array();
		$value  = is_string( $value ) ? $value : '';

		return isset( $states[ $value ] ) ? $states[ $value ] : $value;
	}
}
