<?php
/**
 * A postal address.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * Parts, order and checks follow the country.
 *
 * Without JavaScript every part is shown with neutral words (the country's own
 * when the country is fixed) and the server applies the rules.
 */
class Address extends Place {

	const PARTS = array( 'country', 'line1', 'line2', 'city', 'state', 'postcode' );

	/** Type key. */
	public function type(): string {
		return 'address';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Address', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'address';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** Parts of the value. */
	public function parts(): array {
		return array(
			'country'  => __( 'Country', 'openforms' ),
			'line1'    => __( 'Address', 'openforms' ),
			'line2'    => __( 'Address, second line', 'openforms' ),
			'city'     => __( 'City', 'openforms' ),
			'state'    => __( 'State, province or region', 'openforms' ),
			'postcode' => __( 'Postal code', 'openforms' ),
		);
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'country_mode',
				'type'    => 'select',
				'label'   => __( 'Country', 'openforms' ),
				'choices' => array(
					'choose' => __( 'Chosen by the person', 'openforms' ),
					'fixed'  => __( 'Always the same', 'openforms' ),
					'field'  => __( 'Taken from another field', 'openforms' ),
				),
				'default' => 'choose',
			),
			array( 'key' => 'country', 'type' => 'select', 'label' => __( 'Fixed or first selected country', 'openforms' ), 'choices' => array( '' => __( 'None', 'openforms' ) ) + Countries::all( get_locale() ), 'default' => '' ),
			array( 'key' => 'country_field', 'type' => 'text', 'label' => __( 'Key of the field with the country', 'openforms' ), 'default' => '' ),
			array( 'key' => 'countries', 'type' => 'countries', 'label' => __( 'Allowed countries', 'openforms' ), 'help' => __( 'Leave empty to allow all.', 'openforms' ), 'default' => array() ),
			array( 'key' => 'show_line2', 'type' => 'toggle', 'label' => __( 'Offer a second address line', 'openforms' ), 'default' => true ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'country_mode'  => 'choose',
			'country'       => '',
			'country_field' => '',
			'countries'     => array(),
			'show_line2'    => true,
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$mode                   = isset( $field['country_mode'] ) ? $field['country_mode'] : 'choose';
		$country                = isset( $field['country'] ) ? $field['country'] : '';
		$key                    = self::clean( isset( $field['country_field'] ) ? $field['country_field'] : '' );
		$field['country']       = Countries::exists( $country ) ? $country : '';
		$field['country_field'] = preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $key ) ? $key : '';
		$field['countries']     = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );
		$field['show_line2']    = ! isset( $field['show_line2'] ) || ! empty( $field['show_line2'] );

		// A mode without what it needs would leave the address without a country.
		if ( ( 'fixed' === $mode && '' === $field['country'] ) || ( 'field' === $mode && '' === $field['country_field'] ) || ! in_array( $mode, array( 'choose', 'fixed', 'field' ), true ) ) {
			$mode = 'choose';
		}
		$field['country_mode'] = $mode;

		return $field;
	}

	/**
	 * The country of a fixed field, empty otherwise.
	 *
	 * @param array $field Field.
	 */
	public static function fixed( array $field ): string {
		if ( isset( $field['country_mode'] ) && 'fixed' === $field['country_mode'] ) {
			return Countries::exists( $field['country'] ) ? $field['country'] : '';
		}
		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );

		return 1 === count( $allowed ) ? $allowed[0] : '';
	}

	/**
	 * The six parts, state and postcode in the usual writing of the country.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = array();
		foreach ( self::PARTS as $part ) {
			$value[ $part ] = substr( self::clean( is_array( $raw ) && isset( $raw[ $part ] ) ? $raw[ $part ] : '' ), 0, 500 );
			if ( 'postcode' === $part ) {
				$value[ $part ] = Countries::digits( $value[ $part ] );
			}
		}

		$value['state']   = self::state_text( $value['state'] );
		$value['country'] = strtoupper( $value['country'] );
		if ( '' !== self::fixed( $field ) ) {
			$value['country'] = self::fixed( $field );
		}

		if ( Countries::exists( $value['country'] ) ) {
			$state    = Countries::find_state( $value['country'], $value['state'] );
			$postcode = Countries::postcode( $value['country'], $value['postcode'] );

			$value['state']    = '' !== $state ? $state : $value['state'];
			$value['postcode'] = '' !== $postcode ? $postcode : $value['postcode'];
		}

		return $value;
	}

	/**
	 * The country alone is not an address.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		if ( ! is_array( $value ) ) {
			return true;
		}
		unset( $value['country'] );

		return '' === implode( '', array_filter( $value, 'is_string' ) );
	}

	/**
	 * Required parts, lists and postcode of the country.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		if ( $this->is_empty( $value ) && empty( $ctx['required'] ) ) {
			return array();
		}

		$value  = array_merge( array_fill_keys( self::PARTS, '' ), (array) $value );
		$errors = array();
		$source = isset( $field['country_mode'] ) && 'field' === $field['country_mode'] ? self::country_of( $field['country_field'], $ctx ) : '';
		$code   = $value['country'];

		foreach ( self::PARTS as $part ) {
			if ( self::length( $value[ $part ] ) > 200 ) {
				$errors[ $part . ':maxlength' ] = $this->error( $field, 'maxlength', __( 'Write at most 200 characters.', 'openforms' ) );
			}
		}

		if ( '' === $code ) {
			$errors['country:required'] = $this->error( $field, 'required', __( 'Choose a country from the list.', 'openforms' ) );

			return $errors;
		}

		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );
		if ( ! Countries::exists( $code ) || ( $allowed && '' === self::fixed( $field ) && ! in_array( $code, $allowed, true ) ) ) {
			$errors['country:invalid'] = $this->error( $field, 'invalid', __( 'Choose a country from the list.', 'openforms' ) );

			return $errors;
		}
		if ( '' !== $source && $source !== $code ) {
			/* translators: %s: country name. */
			$errors['country:invalid'] = $this->error( $field, 'invalid', sprintf( __( 'Choose %s, as you did above.', 'openforms' ), Countries::name( $source, $ctx['lang'] ) ) );

			return $errors;
		}

		$data    = Countries::get( $code );
		$missing = array(
			'line1'    => __( 'Write the street and number.', 'openforms' ),
			'city'     => __( 'Write the city.', 'openforms' ),
			'state'    => __( 'Fill in the state, province or region.', 'openforms' ),
			'postcode' => __( 'Write the postal code.', 'openforms' ),
		);
		foreach ( $data['required'] as $part ) {
			if ( '' === $value[ $part ] && isset( $missing[ $part ] ) ) {
				$errors[ $part . ':required' ] = $this->error( $field, 'required', $missing[ $part ] );
			}
		}

		if ( '' !== $value['state'] && ! empty( $data['states'] ) && in_array( $code, Countries::STRICT, true ) && '' === Countries::find_state( $code, $value['state'] ) ) {
			$errors['state:invalid'] = $this->error( $field, 'invalid', __( 'Choose one from the list, or write its full name.', 'openforms' ) );
		}
		if ( '' !== $value['postcode'] && '' === Countries::postcode( $code, $value['postcode'] ) ) {
			/* translators: %s: example of a postal code. */
			$errors['postcode:invalid'] = $this->error( $field, 'invalid', sprintf( __( 'Check the postal code. Example: %s.', 'openforms' ), $data['postcode']['example'] ) );
		}

		return $errors;
	}

	/**
	 * One control for each part, in the order of the country when it is fixed.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value  = array_merge( array_fill_keys( self::PARTS, '' ), array_filter( (array) $value, 'is_string' ) );
		$mode   = isset( $field['country_mode'] ) ? $field['country_mode'] : 'choose';
		$fixed  = self::fixed( $field );
		$labels = $this->parts();
		$order  = self::PARTS;
		// Without a known country only what every country has can be required by the browser.
		$required = array( 'country', 'line1' );
		$states   = array();

		if ( '' !== $fixed ) {
			$data              = Countries::get( $fixed );
			$order             = $data['format'];
			$required          = $data['required'];
			$states            = Countries::states( $fixed, $ctx['lang'] );
			$labels['state']   = Countries::label( $data['labels']['state'] );
			$labels['city']    = Countries::label( $data['labels']['city'] );
			$labels['postcode'] = Countries::label( $data['labels']['postcode'] );
		} elseif ( '' === $value['country'] && ! empty( $field['country'] ) ) {
			$value['country'] = $field['country'];
		}

		$auto = array(
			'line1'    => 'address-line1',
			'line2'    => 'address-line2',
			'city'     => 'address-level2',
			'state'    => 'address-level1',
			'postcode' => 'postal-code',
		);
		$config = array(
			'mode'  => '' !== $fixed ? 'fixed' : $mode,
			'from'  => 'field' === $mode ? $field['country_field'] : '',
			'lang'  => $ctx['lang'],
			'ctx'   => ! empty( $ctx['required'] ),
		);
		$html   = '<span class="opf-parts opf-address" data-opf-address="' . esc_attr( wp_json_encode( $config ) ) . '">';

		if ( '' !== $fixed ) {
			$html .= '<input type="hidden" name="' . esc_attr( $ctx['name'] . '[country]' ) . '" form="' . esc_attr( $ctx['form'] )
				. '" value="' . esc_attr( $fixed ) . '" data-opf-country>';
		}

		foreach ( $order as $part ) {
			if ( ( 'country' === $part && '' !== $fixed ) || ( 'line2' === $part && isset( $field['show_line2'] ) && ! $field['show_line2'] ) ) {
				continue;
			}

			$own             = $ctx;
			$own['required'] = ! empty( $ctx['required'] ) && in_array( $part, $required, true );
			$bare            = array_merge( $field, array( 'placeholder' => '' ) );

			$html .= '<span class="opf-part opf-part-' . $part . '" data-opf-part="' . $part . '"><label for="' . esc_attr( $ctx['id'] . '-' . $part ) . '">'
				. esc_html( $labels[ $part ] ) . '</label>';

			if ( 'country' === $part ) {
				$html .= $this->select_country( $field, $value['country'], $own, $part );
			} elseif ( 'state' === $part && $states ) {
				$html .= $this->select_state(
					trim( $this->attrs( $bare, $own, array( 'class' => 'opf-input', 'autocomplete' => $auto[ $part ] ), $part ) ),
					$fixed,
					$states,
					$value['state']
				);
			} else {
				$html .= $this->input( 'text', $bare, $value[ $part ], $own, array( 'autocomplete' => $auto[ $part ], 'maxlength' => 'postcode' === $part ? 20 : 200 ), $part );
			}

			$html .= '</span>';
		}

		return $html . '</span>';
	}

	/**
	 * The script is needed when the country can change, or the state list is open.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		$fixed = self::fixed( $field );

		return '' === $fixed || ( ! in_array( $fixed, Countries::STRICT, true ) && Countries::states( $fixed, 'en_US' ) ) ? array( 'address' ) : array();
	}

	/**
	 * Lines as on an envelope.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		if ( $this->is_empty( $value ) ) {
			return '';
		}

		$value  = array_merge( array_fill_keys( self::PARTS, '' ), array_filter( (array) $value, 'is_string' ) );
		$code   = $value['country'];
		$states = Countries::states( $code, $lang );
		$place  = array_filter(
			array( $value['postcode'], $value['city'], isset( $states[ $value['state'] ] ) ? $states[ $value['state'] ] : $value['state'] ),
			'strlen'
		);

		return implode(
			"\n",
			array_filter( array( $value['line1'], $value['line2'], implode( ' ', $place ), '' === $code ? '' : Countries::name( $code, $lang ) ), 'strlen' )
		);
	}
}
