<?php
/**
 * Telephone number, stored in E.164.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * Country and number; a whole number starting with + works too.
 */
class Phone extends Input {

	use Affixed;
	use Composed;
	use Phone_Numbers;

	/** The country meant when several share a calling code and none was chosen. */
	const MAIN = array( 'US', 'RU', 'IT', 'GB', 'NO', 'AU', 'MA', 'RE', 'SH', 'FI', 'GP', 'CW', 'NF' );

	/**
	 * For countries whose calling code can also start a national number: what a usual number looks
	 * like there, without the trunk prefix. Calling code => pattern.
	 */
	const USUAL = array(
		'27'  => '[1-8]\d{8}',
		'31'  => '[1-57]\d{8}|6\d{8}',
		'32'  => '[1-9]\d{7,8}',
		'33'  => '[1-79]\d{8}',
		'34'  => '[6-9]\d{8}',
		'36'  => '[1-9]\d{7,8}',
		'39'  => '0\d{5,10}|3\d{8,9}',
		'41'  => '[2-9]\d{8}',
		'43'  => '6[4-9]\d{8,9}|1\d{7}',
		'44'  => '[1-3]\d{8,9}|[78]\d{9}',
		'45'  => '[2-9]\d{7}',
		'46'  => '7\d{8}|8\d{6,8}',
		'47'  => '[2-9]\d{7}',
		'48'  => '[1-9]\d{8}',
		// Germany has numbers of every length: only the large cities and mobiles are certain.
		'49'  => '1[5-7]\d{8,9}|(?:30|40|69|89)\d{5,9}|(?:211|221|341|351|511|711|911)\d{4,8}',
		'52'  => '[2-9]\d{9}',
		'55'  => '[1-9]{2}(?:9\d{8}|[2-5]\d{7})',
		'65'  => '[3689]\d{7}',
		'7'   => '[3-9]\d{9}',
		'81'  => '[789]0\d{8}|[36]\d{8}',
		'91'  => '[6-9]\d{9}',
	);

	/** Type key. */
	public function type(): string {
		return 'phone';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Telephone', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'phone';
	}

	/** Country and number are two controls. */
	public function is_group(): bool {
		return true;
	}

	/** The two boxes can be renamed. The value is one text. */
	public function boxes(): array {
		return array(
			'country' => __( 'Country', 'liberonda-forms' ),
			'number'  => __( 'Number', 'liberonda-forms' ),
		);
	}

	/** Extra settings. */
	public function settings(): array {
		$names            = $this->box_settings( false )[0];
		$names['show_if'] = array( 'phone_look' => 'separate' );

		return array(
			array( 'key' => 'country', 'type' => 'select', 'label' => __( 'Country selected at first', 'liberonda-forms' ), 'choices' => array( '' => __( 'None', 'liberonda-forms' ) ) + Countries::all( get_locale() ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'detect_country', 'type' => 'toggle', 'label' => __( 'Guess the country from the language of the browser', 'liberonda-forms' ), 'help' => __( 'Only when no country is selected at first. Nothing is asked to other services.', 'liberonda-forms' ), 'default' => true, 'group' => 'content' ),
			array( 'key' => 'countries', 'type' => 'countries', 'label' => __( 'Allowed countries', 'liberonda-forms' ), 'help' => __( 'Leave empty to allow all.', 'liberonda-forms' ), 'default' => array(), 'group' => 'limits' ),
			self::unique_setting(),
			array(
				'key'     => 'phone_look',
				'type'    => 'select',
				'label'   => __( 'How to ask for the number', 'liberonda-forms' ),
				'choices' => array(
					'combined' => __( 'One box, with the flag of the country', 'liberonda-forms' ),
					'separate' => __( 'Country and number apart', 'liberonda-forms' ),
					'number'   => __( 'Only the number', 'liberonda-forms' ),
				),
				'default' => 'combined',
				'group'   => 'look',
			),
			$names,
		);
	}

	/**
	 * Forms of the first version keep their two boxes.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return $old ? array(
			'phone_look'     => 'separate',
			'detect_country' => false,
		) : array();
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + self::unique_error();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field              = parent::sanitize_config( $field );
		$field['countries'] = self::codes( $field['countries'] );

		return $field;
	}

	/**
	 * E.164, or what was typed when it cannot be read.
	 *
	 * @param mixed $raw   String, or array( country, number ).
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$country = '';
		if ( is_array( $raw ) ) {
			$country = isset( $raw['country'] ) ? self::clean( $raw['country'] ) : '';
			$raw     = isset( $raw['number'] ) ? $raw['number'] : '';
		}
		$typed = substr( self::clean( $raw ), 0, 40 );

		if ( ! Countries::exists( $country ) ) {
			$country = self::home( $field, self::codes( isset( $field['countries'] ) ? $field['countries'] : array() ) );
		}

		return self::e164( $typed, $country );
	}

	/**
	 * A number of an allowed country with a possible length.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( preg_match( '/(\b(ext|int|interno|extension)\b\.?|[x#])\s*\d{1,8}\s*$/iu', $value ) ) {
			return array( 'extension' => $this->error( $field, 'extension', __( 'Write the number without the extension.', 'liberonda-forms' ) ) );
		}

		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );

		if ( preg_match( '/^\+[0-9]{5,15}$/', $value ) && self::countries_of( $value, $allowed ) ) {
			return array();
		}

		if ( preg_match( '~^\s*\(?\s*011[\s).\-]*\d~', $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( '011 does not call abroad from this country. Write + and the country code instead, for example +39.', 'liberonda-forms' ) ) );
		}

		$country = 1 === count( $allowed ) ? $allowed[0] : ( ! empty( $field['country'] ) ? $field['country'] : '' );
		$rules   = Countries::get( $country );
		$digits  = preg_replace( '/\D/', '', $value );
		if ( '+' !== substr( $value, 0, 1 ) && $rules && 0 === strpos( $digits, (string) $rules['phone'] ) ) {
			/* translators: %s: calling code with its plus, such as +39. */
			$message = sprintf( __( 'It is not clear whether this number starts with the country code. Write it in full, beginning with %s.', 'liberonda-forms' ), '+' . $rules['phone'] );

			return array( 'invalid' => $this->error( $field, 'invalid', $message ) );
		}

		$country = 1 === count( $allowed ) ? $allowed[0] : ( ! empty( $field['country'] ) ? $field['country'] : ( $allowed ? $allowed[0] : 'GB' ) );
		$rules   = Countries::get( $country );
		$example = '+' . $rules['phone'] . ' ' . $rules['phone_example'];
		/* translators: %s: example of a telephone number. */
		$message = sprintf( __( 'Check the number. Choose the country, or write it in full, for example %s.', 'liberonda-forms' ), $example );

		return array( 'invalid' => $this->error( $field, 'invalid', $message ) );
	}

	/**
	 * Country select and number input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value   = is_string( $value ) ? $value : '';
		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );
		$names   = Countries::all( $ctx['lang'] );
		if ( $allowed ) {
			$names = array_intersect_key( $names, array_flip( $allowed ) );
		}

		$selected = isset( $field['country'] ) ? (string) $field['country'] : '';
		if ( '+' === substr( $value, 0, 1 ) ) {
			$of = self::countries_of( $value, $allowed );
			if ( $of && ! in_array( $selected, $of, true ) ) {
				$selected = $of[0];
			}
		}

		$look = isset( $field['phone_look'] ) ? $field['phone_look'] : 'separate';
		if ( 'separate' !== $look ) {
			// One control to the eye: its label is the one of the field.
			$field['sub_labels'] = 'hidden';
		}
		$boxes = $this->boxes();
		$html  = '<span class="' . self::boxes_class( $field, 'lbf-phone' . ( 'combined' === $look && 1 !== count( $names ) ? ' lbf-box lbf-phone-one' : '' ) ) . '">';
		$index = Countries::index();

		if ( 1 !== count( $names ) && 'number' !== $look ) {
			$own             = $ctx;
			$own['required'] = false;
			$select          = '<select '
				. trim( $this->attrs( array_merge( $field, array( 'part_placeholders' => array() ) ), $own, array( 'class' => 'lbf-input', 'autocomplete' => 'tel-country-code' ), 'country' ) )
				. ' data-lbf-phone-country' . ( empty( $field['detect_country'] ) || '' !== $selected ? '' : ' data-lbf-detect' )
				. '><option value="">' . esc_html( 'placeholder' === ( isset( $field['sub_labels'] ) ? $field['sub_labels'] : '' ) ? self::box_hint( $field, 'country', $boxes['country'] ) : __( 'Choose…', 'liberonda-forms' ) ) . '</option>';
			foreach ( $names as $code => $name ) {
				$select .= '<option value="' . esc_attr( $code ) . '" data-code="' . esc_attr( $index[ $code ][0] ) . '"'
					. ( in_array( $code, self::MAIN, true ) ? ' data-main' : '' )
					. selected( $selected, $code, false ) . '>' . esc_html( $name . ' +' . $index[ $code ][0] ) . '</option>';
			}
			$html .= self::box( $field, array_merge( $own, array( 'part_marks' => false ) ), 'country', $boxes['country'], $select . '</select>' );
		}
		$hint = self::box_hint( $field, 'number', $boxes['number'] );
		if ( '' === $hint && ! empty( $field['placeholder'] ) ) {
			$hint = $field['placeholder'];
		}
		$input = $this->input(
			'tel',
			array_merge( $field, array( 'part_placeholders' => array( 'number' => $hint ) ) ),
			$value,
			$ctx,
			array( 'autocomplete' => 'tel', 'inputmode' => 'tel', 'maxlength' => 40 ),
			'number'
		);

		return $html . self::box( $field, $ctx, 'number', $boxes['number'], $input ) . '</span>';
	}

	/**
	 * The country of a number without prefix when none is chosen, and the words of the list.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );
		$data    = array( 'data' => array( 'home' => self::home( $field, $allowed ) ) );

		return isset( $field['phone_look'] ) && 'combined' === $field['phone_look'] ? $data + array(
			'words' => array(
				'comboFind'   => __( 'Search', 'liberonda-forms' ),
				'comboNone'   => __( 'Nothing found', 'liberonda-forms' ),
				/* translators: %d: number of choices. */
				'comboCount'  => __( '%d results', 'liberonda-forms' ),
				/* translators: %s: name and calling code of a country. */
				'telCountry'  => __( 'Country: %s', 'liberonda-forms' ),
				'telNone'     => __( 'Choose the country', 'liberonda-forms' ),
			),
		) : $data;
	}

	/** The only country allowed, or the one selected at first. */
	private static function home( array $field, array $allowed ): string {
		return 1 === count( $allowed ) ? $allowed[0] : ( isset( $field['country'] ) ? (string) $field['country'] : '' );
	}

	/** Script. */
	public function scripts( array $field ): array {
		return isset( $field['phone_look'] ) && 'combined' === $field['phone_look'] ? array( 'combobox', 'phone' ) : array( 'phone' );
	}

	/**
	 * Known country codes of a list.
	 *
	 * @param mixed $list List.
	 */
	private static function codes( $list ): array {
		return array_values( array_filter( (array) $list, array( Countries::class, 'exists' ) ) );
	}
}
