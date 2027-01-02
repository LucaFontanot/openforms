<?php
/**
 * A postal address.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * Parts, order and checks follow the country.
 *
 * Without JavaScript every part is shown with neutral words (the country's own
 * when the country is fixed) and the server applies the rules.
 */
class Address extends Place {

	use Composed;

	const PARTS = array( 'country', 'line1', 'line2', 'city', 'state', 'postcode' );

	/** Type key. */
	public function type(): string {
		return 'address';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Address', 'liberonda-forms' );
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
			'country'  => __( 'Country', 'liberonda-forms' ),
			'line1'    => __( 'Address', 'liberonda-forms' ),
			'line2'    => __( 'Address, second line', 'liberonda-forms' ),
			'city'     => __( 'City', 'liberonda-forms' ),
			'state'    => __( 'State, province or region', 'liberonda-forms' ),
			'postcode' => __( 'Postal code', 'liberonda-forms' ),
		);
	}

	/** Extra settings. */
	public function settings(): array {
		$ask  = array(
			'auto'     => __( 'As the country requires', 'liberonda-forms' ),
			'required' => __( 'Always required', 'liberonda-forms' ),
			'optional' => __( 'Optional', 'liberonda-forms' ),
			'off'      => __( 'Do not ask', 'liberonda-forms' ),
		);
		$two  = array_diff_key( $ask, array( 'auto' => 1 ) );
		$rows = array(
			array(
				'key'     => 'country_mode',
				'type'    => 'select',
				'label'   => __( 'Country', 'liberonda-forms' ),
				'choices' => array(
					'choose' => __( 'Chosen by the person', 'liberonda-forms' ),
					'fixed'  => __( 'Always the same', 'liberonda-forms' ),
					'field'  => __( 'Taken from another field', 'liberonda-forms' ),
					'none'   => __( 'Do not ask', 'liberonda-forms' ),
				),
				'default' => 'choose',
				'group'   => 'content',
			),
			array( 'key' => 'country', 'type' => 'select', 'label' => __( 'Fixed or first selected country', 'liberonda-forms' ), 'choices' => array( '' => __( 'None', 'liberonda-forms' ) ) + Countries::all( get_locale() ), 'default' => '', 'group' => 'content', 'show_if' => array( 'country_mode' => array( 'choose', 'fixed' ) ) ),
			array( 'key' => 'country_field', 'type' => 'text', 'label' => __( 'Key of the field with the country', 'liberonda-forms' ), 'default' => '', 'group' => 'content', 'show_if' => array( 'country_mode' => 'field' ) ),
			array( 'key' => 'countries', 'type' => 'countries', 'label' => __( 'Allowed countries', 'liberonda-forms' ), 'help' => __( 'Leave empty to allow all.', 'liberonda-forms' ), 'default' => array(), 'group' => 'limits', 'show_if' => array( 'country_mode' => 'choose' ) ),
		);
		foreach ( array_diff_key( $this->parts(), array( 'country' => 1 ) ) as $part => $name ) {
			$rows[] = array(
				'key'     => 'ask_' . $part,
				'type'    => 'select',
				'label'   => $name,
				'choices' => 'line2' === $part ? $two : $ask,
				'default' => 'line2' === $part ? 'optional' : 'auto',
				'group'   => 'content',
			);
		}

		return array_merge( $rows, $this->box_settings() );
	}

	/**
	 * The setting of the second line under its first name.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return isset( $field['show_line2'] ) && ! rest_sanitize_boolean( $field['show_line2'] ) ? array( 'ask_line2' => 'off' ) : array();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field              = parent::sanitize_config( $field );
		$field['countries'] = self::codes( $field['countries'] );
		if ( ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $field['country_field'] ) ) {
			$field['country_field'] = '';
		}
		// A mode without what it needs would leave the address without a country.
		if ( ( 'fixed' === $field['country_mode'] && '' === $field['country'] ) || ( 'field' === $field['country_mode'] && '' === $field['country_field'] ) ) {
			$field['country_mode'] = 'choose';
		}

		return $field;
	}

	/**
	 * How a part is asked.
	 *
	 * @param array  $field Field.
	 * @param string $part  Part.
	 * @return string auto, required, optional or off.
	 */
	private static function ask( array $field, $part ): string {
		return isset( $field[ 'ask_' . $part ] ) ? (string) $field[ 'ask_' . $part ] : ( 'line2' === $part ? 'optional' : 'auto' );
	}

	/**
	 * The parts that must be written, those the country requires as the owner changed them.
	 *
	 * @param array $field    Field.
	 * @param array $required Parts the country requires.
	 * @param array $used     Parts the country has.
	 * @return string[]
	 */
	private static function needed( array $field, array $required, array $used ): array {
		return array_values(
			array_filter(
				$used,
				static function ( $part ) use ( $field, $required ) {
					$ask = self::ask( $field, $part );
					return 'country' !== $part && ( 'required' === $ask || ( 'auto' === $ask && in_array( $part, $required, true ) ) );
				}
			)
		);
	}

	/** Whether nobody is asked for a country, so that none can be missing. */
	private static function no_country( array $field ): bool {
		return isset( $field['country_mode'] ) && 'none' === $field['country_mode'];
	}

	/**
	 * What the script checks.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$fixed = self::fixed( $field );
		if ( '' !== $fixed ) {
			$data = Countries::get( $fixed );
			return array( 'data' => array( 'needs' => self::needed( $field, $data['required'], $data['format'] ) ) );
		}

		return array( 'data' => array( 'needs' => self::needed( $field, array( 'line1' ), self::PARTS ) ) );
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
		if ( self::no_country( $field ) ) {
			return '';
		}
		$allowed = self::listed( $field );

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
		} elseif ( self::no_country( $field ) ) {
			$value['country'] = '';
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
				$errors[ $part . ':maxlength' ] = $this->error( $field, 'maxlength', __( 'Write at most 200 characters.', 'liberonda-forms' ) );
			}
		}

		if ( self::no_country( $field ) ) {
			return $errors + ( empty( $ctx['required'] ) && $this->is_empty( $value ) ? array() : $this->unwritten( $value, $field, self::needed( $field, array( 'line1' ), self::PARTS ) ) );
		}
		if ( '' === $code ) {
			$errors['country:required'] = $this->error( $field, 'required', __( 'Choose a country from the list.', 'liberonda-forms' ) );

			return $errors;
		}

		$allowed = self::listed( $field );
		if ( ! Countries::exists( $code ) || ( $allowed && '' === self::fixed( $field ) && ! in_array( $code, $allowed, true ) ) ) {
			$errors['country:invalid'] = $this->error( $field, 'invalid', __( 'Choose a country from the list.', 'liberonda-forms' ) );

			return $errors;
		}
		if ( '' !== $source && $source !== $code ) {
			/* translators: %s: country name. */
			$errors['country:invalid'] = $this->error( $field, 'invalid', sprintf( __( 'Choose %s, as you did above.', 'liberonda-forms' ), Countries::name( $source, $ctx['lang'] ) ) );

			return $errors;
		}

		$data    = Countries::get( $code );
		$errors += $this->unwritten( $value, $field, self::needed( $field, $data['required'], $data['format'] ) );

		if ( '' !== $value['state'] && ! empty( $data['states'] ) && in_array( $code, Countries::STRICT, true ) && '' === Countries::find_state( $code, $value['state'] ) ) {
			$errors['state:invalid'] = $this->error( $field, 'invalid', __( 'Choose one from the list, or write its full name.', 'liberonda-forms' ) );
		}
		if ( '' !== $value['postcode'] && '' === Countries::postcode( $code, $value['postcode'] ) ) {
			/* translators: %s: example of a postal code. */
			$errors['postcode:invalid'] = $this->error( $field, 'invalid', sprintf( __( 'Check the postal code. Example: %s.', 'liberonda-forms' ), $data['postcode']['example'] ) );
		}

		return $errors;
	}

	/**
	 * What to say of the parts that are missing.
	 *
	 * @param array    $value  Value.
	 * @param array    $field  Field.
	 * @param string[] $needed Parts that must be written.
	 */
	private function unwritten( array $value, array $field, array $needed ): array {
		$errors  = array();
		$missing = array(
			'line1'    => __( 'Write the street and number.', 'liberonda-forms' ),
			'line2'    => __( 'Fill in the second line.', 'liberonda-forms' ),
			'city'     => __( 'Write the city.', 'liberonda-forms' ),
			'state'    => __( 'Fill in the state, province or region.', 'liberonda-forms' ),
			'postcode' => __( 'Write the postal code.', 'liberonda-forms' ),
		);
		foreach ( $needed as $part ) {
			if ( '' === $value[ $part ] ) {
				$errors[ $part . ':required' ] = $this->error( $field, 'required', $missing[ $part ] );
			}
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
		$required = self::needed( $field, array( 'line1' ), self::PARTS );
		$states   = array();

		if ( '' !== $fixed ) {
			$data               = Countries::get( $fixed );
			$order              = $data['format'];
			$required           = self::needed( $field, $data['required'], $data['format'] );
			$states             = Countries::states( $fixed, $ctx['lang'] );
			$labels['state']    = Countries::label( $data['labels']['state'] );
			$labels['city']     = Countries::label( $data['labels']['city'] );
			$labels['postcode'] = Countries::label( $data['labels']['postcode'] );
		} elseif ( '' === $value['country'] && ! empty( $field['country'] ) ) {
			$value['country'] = $field['country'];
		}

		$auto  = array(
			'line1'    => 'address-line1',
			'line2'    => 'address-line2',
			'city'     => 'address-level2',
			'state'    => 'address-level1',
			'postcode' => 'postal-code',
		);
		$asked = array();
		foreach ( array_diff( self::PARTS, array( 'country' ) ) as $part ) {
			$asked[ $part ] = self::ask( $field, $part );
		}
		$config = array(
			'mode'  => '' !== $fixed ? 'fixed' : $mode,
			'from'  => 'field' === $mode ? $field['country_field'] : '',
			'lang'  => $ctx['lang'],
			'ctx'   => ! empty( $ctx['required'] ),
			'ask'   => array_diff( $asked, array( 'auto' ) ),
			// Boxes the owner named keep their name when the country changes.
			'named' => array_keys( isset( $field['part_labels'] ) ? $field['part_labels'] : array() ),
			'hints' => array_keys( isset( $field['part_placeholders'] ) ? $field['part_placeholders'] : array() ),
		);
		$html   = '<span class="' . self::boxes_class( $field, 'lbf-address' ) . '" data-lbf-address="' . esc_attr( wp_json_encode( $config ) ) . '">';

		if ( '' !== $fixed ) {
			$html .= '<input type="hidden" name="' . esc_attr( $ctx['name'] . '[country]' ) . '" form="' . esc_attr( $ctx['form'] )
				. '" value="' . esc_attr( $fixed ) . '" data-lbf-country>';
		}

		foreach ( $order as $part ) {
			if ( 'country' === $part ? '' !== $fixed || self::no_country( $field ) : 'off' === $asked[ $part ] ) {
				continue;
			}

			$own             = $ctx;
			$own['required'] = ! empty( $ctx['required'] ) && ( 'country' === $part || in_array( $part, $required, true ) );
			$hint            = self::box_hint( $field, $part, $labels[ $part ] );
			$bare            = array_merge( $field, array( 'placeholder' => '', 'part_placeholders' => array( $part => $hint ) ) );

			if ( 'country' === $part ) {
				$control = $this->select_country( array_merge( $field, array( 'part_placeholders' => array() ) ), $value['country'], $own, $part, $hint );
			} elseif ( 'state' === $part && $states ) {
				$control = $this->select_state(
					trim( $this->attrs( array_merge( $bare, array( 'part_placeholders' => array() ) ), $own, array( 'class' => 'lbf-input', 'autocomplete' => $auto[ $part ] ), $part ) ),
					$fixed,
					$states,
					$value['state'],
					$hint
				);
			} else {
				$control = $this->input( 'text', $bare, $value[ $part ], $own, array( 'autocomplete' => $auto[ $part ], 'maxlength' => 'postcode' === $part ? 20 : 200 ), $part );
			}

			$html .= self::box( $field, $own, $part, $labels[ $part ], $control );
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

		if ( self::no_country( $field ) ) {
			return array();
		}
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
