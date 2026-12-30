<?php
/**
 * Telephone number, stored in E.164.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * Country and number; a whole number starting with + works too.
 */
class Phone extends Input {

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
		return __( 'Telephone', 'openforms' );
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

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'country', 'type' => 'select', 'label' => __( 'Country selected at first', 'openforms' ), 'choices' => array( '' => __( 'None', 'openforms' ) ) + Countries::all( get_locale() ), 'default' => '' ),
			array( 'key' => 'countries', 'type' => 'countries', 'label' => __( 'Allowed countries', 'openforms' ), 'help' => __( 'Leave empty to allow all.', 'openforms' ), 'default' => array() ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'country'   => '',
			'countries' => array(),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field['countries'] = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );
		$country            = isset( $field['country'] ) ? $field['country'] : '';
		$field['country']   = Countries::exists( $country ) ? $country : '';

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
			$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );
			$country = 1 === count( $allowed ) ? $allowed[0] : ( isset( $field['country'] ) ? (string) $field['country'] : '' );
		}

		return self::e164( $typed, $country );
	}

	/**
	 * Turns a typed number into E.164. Returns the text unchanged when it cannot.
	 *
	 * @param string $typed   What was typed.
	 * @param string $country Country of a number written without prefix.
	 */
	public static function e164( $typed, $country ): string {
		$text = Countries::digits( (string) $typed );
		$text = (string) preg_replace( '/[\s\x{00A0}\x{202F}\x{200E}\x{200F}\x{061C}]+/u', '', $text );
		$text = (string) preg_replace( '/[\p{Pd}\x{2212}]/u', '-', $text );
		// "(+39) 06" is "+39 06".
		$text = (string) preg_replace( '/^\((\+|00)(\d+)\)/', '$1$2', $text );

		if ( ! preg_match( '~^\+?[0-9().\-/]+$~', $text ) ) {
			return (string) $typed;
		}

		$rules = Countries::get( $country );
		// From North America other countries are dialled with 011.
		if ( $rules && '1' === $rules['phone'] && '011' === substr( $text, 0, 3 ) ) {
			$text = '00' . substr( $text, 3 );
		}

		if ( '+' !== substr( $text, 0, 1 ) && '00' !== substr( $text, 0, 2 ) ) {
			if ( ! $rules ) {
				return (string) $typed;
			}

			return self::domestic( (string) preg_replace( '/\D/', '', $text ), $rules, (string) $typed );
		}

		$skip   = '+' === substr( $text, 0, 1 ) ? 0 : 2;
		$digits = substr( (string) preg_replace( '/\D/', '', $text ), $skip );
		$code   = self::calling_code( $digits );
		if ( '' === $code ) {
			return (string) $typed;
		}
		if ( ! $rules || $rules['phone'] !== $code ) {
			$sharing = array_keys(
				array_filter(
					Countries::index(),
					static function ( $short ) use ( $code ) {
						return $short[0] === $code;
					}
				)
			);
			$main    = array_values( array_intersect( self::MAIN, $sharing ) );
			$rules   = Countries::get( $main ? $main[0] : $sharing[0] );
		}

		$rest = substr( $digits, strlen( $code ) );
		// "+44 (0)20": the bracketed zero is dialled only inside the country.
		if ( '' !== $rules['phone_trunk'] && false !== strpos( $text, '(0)' ) ) {
			$rest = substr( (string) preg_replace( '/\D/', '', str_replace( '(0)', '', $text ) ), $skip + strlen( $code ) );
		}

		return '+' . $code . self::national( $rest, $rules, true );
	}

	/**
	 * A number typed without a plus, in a chosen country. Returns the text as typed when the
	 * result would not fit the country.
	 *
	 * @param string $digits Digits typed.
	 * @param array  $rules  Rules of the country.
	 * @param string $typed  What was typed.
	 */
	private static function domestic( $digits, array $rules, $typed ): string {
		$code  = (string) $rules['phone'];
		$usual = isset( $rules['phone_usual'] ) ? $rules['phone_usual'] : $rules['phone_max'];
		$own   = self::national( $digits, $rules, false );
		$fits  = strlen( $own ) >= $rules['phone_min'] && strlen( $own ) <= $rules['phone_max'];
		$kept  = $fits ? '+' . $code . $own : $typed;

		if ( 0 !== strpos( $digits, $code ) ) {
			// "011" reaches this point only where it is not how one calls abroad.
			return 0 === strpos( $digits, '011' ) && strlen( $own ) > $usual ? $typed : $kept;
		}

		// "39 06 ..." may be the calling code typed without its plus.
		$after  = substr( $digits, strlen( $code ) );
		$rest   = self::national( $after, $rules, true );
		$length = strlen( $rest );
		$other  = $length >= $rules['phone_min'] && $length <= $usual ? '+' . $code . $rest : '';
		if ( '' === $other ) {
			return $kept;
		}

		if ( ! isset( self::USUAL[ $code ] ) ) {
			return strlen( $own ) > $usual ? $other : $kept;
		}

		$pattern = '/^(?:' . self::USUAL[ $code ] . ')$/D';
		$as_own  = 1 === preg_match( $pattern, $own );
		$as_rest = 1 === preg_match( $pattern, $rest );
		if ( $as_own !== $as_rest ) {
			return $as_own ? $kept : $other;
		}
		if ( $as_own ) {
			// Both are usual: only a written trunk prefix tells.
			return '' !== (string) $rules['phone_trunk'] && 0 === strpos( $after, (string) $rules['phone_trunk'] ) ? $other : $typed;
		}

		// Neither is certain: a long one is the code typed twice, otherwise ask.
		return strlen( $own ) > $usual ? $other : $typed;
	}

	/**
	 * Removes what is dialled inside a country but is not part of the number.
	 *
	 * @param string $digits National digits as typed.
	 * @param array  $rules  Rules of the country.
	 * @param bool   $abroad Whether they followed a calling code.
	 */
	private static function national( $digits, array $rules, $abroad ): string {
		$trunk = (string) $rules['phone_trunk'];

		switch ( $rules['phone'] ) {
			case '52':
				// Old mobile prefixes of Mexico.
				if ( $abroad && preg_match( '/^1(\d{10})$/', $digits, $m ) ) {
					return $m[1];
				}
				if ( ! $abroad && preg_match( '/^(?:044|045|01)(\d{10})$/', $digits, $m ) ) {
					return $m[1];
				}
				return $digits;

			case '54':
				return self::argentina( $digits );

			case '375':
				// "8 0" then the area code; "800" numbers start like it.
				if ( preg_match( '/^80([1-9]\d{6,})$/', $digits, $m ) ) {
					return $m[1];
				}
				if ( '0' === substr( $digits, 0, 1 ) ) {
					return substr( $digits, 1 );
				}
				return preg_match( '/^8([1-9]\d{8,})$/', $digits, $m ) ? $m[1] : $digits;

			case '241':
				// Only the nine-digit writing has a prefix; in eight digits the zero is part of the number.
				return preg_match( '/^0\d{8}$/', $digits ) ? substr( $digits, 1 ) : $digits;

			case '250':
				// Fixed lines of Rwanda begin with 06, zero included.
				return preg_match( '/^0(?!6)/', $digits ) ? substr( $digits, 1 ) : $digits;
		}

		if ( '' === $trunk ) {
			return $digits;
		}
		if ( 0 === strpos( $digits, $trunk ) && '0' === $trunk[0] ) {
			return substr( $digits, strlen( $trunk ) );
		}
		if ( '0' === substr( $digits, 0, 1 ) ) {
			return substr( $digits, 1 );
		}
		// A prefix such as 1 or 8 only when the number is longer than usual: some start with it.
		if ( 0 === strpos( $digits, $trunk ) && strlen( $digits ) > strlen( $rules['phone_example'] ) ) {
			return substr( $digits, strlen( $trunk ) );
		}

		return $digits;
	}

	/**
	 * Argentina dials mobiles as area, 15, number; abroad it is 9, area, number.
	 *
	 * @param string $digits National digits as typed.
	 */
	private static function argentina( $digits ): string {
		$digits = ltrim( $digits, '0' );
		$nine   = 13 === strlen( $digits ) && '9' === $digits[0];
		$number = $nine ? substr( $digits, 1 ) : $digits;

		if ( 12 === strlen( $number ) ) {
			// Buenos Aires has an area code of two digits, elsewhere three or four.
			foreach ( '11' === substr( $number, 0, 2 ) ? array( 2 ) : array( 3, 4 ) as $area ) {
				if ( '15' === substr( $number, $area, 2 ) ) {
					return '9' . substr( $number, 0, $area ) . substr( $number, $area + 2 );
				}
			}
		}

		return $digits;
	}

	/**
	 * The calling code a row of digits starts with. Codes never overlap.
	 *
	 * @param string $digits Digits after the plus.
	 */
	private static function calling_code( $digits ): string {
		$codes = array_flip( array_column( Countries::index(), 0 ) );
		for ( $length = 1; $length <= 3; $length++ ) {
			$code = substr( $digits, 0, $length );
			if ( isset( $codes[ $code ] ) ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Countries among the allowed ones where the number has a right length.
	 *
	 * @param string   $number  E.164.
	 * @param string[] $allowed Allowed countries, empty for all.
	 */
	public static function countries_of( $number, array $allowed = array() ): array {
		$digits = substr( (string) $number, 1 );
		$code   = self::calling_code( $digits );
		$length = strlen( $digits ) - strlen( $code );
		$found  = array();

		if ( '' === $code || strlen( $digits ) > 15 ) {
			return $found;
		}

		foreach ( Countries::index() as $country => $rules ) {
			if ( $rules[0] !== $code || ( $allowed && ! in_array( $country, $allowed, true ) ) ) {
				continue;
			}
			// An add-on may have corrected the lengths.
			if ( has_filter( 'openforms_country' ) ) {
				$data  = Countries::get( $country );
				$rules = array( $code, $data['phone_min'], $data['phone_max'] );
			}
			if ( $length < $rules[1] || $length > $rules[2] ) {
				continue;
			}
			if ( in_array( $country, self::MAIN, true ) ) {
				array_unshift( $found, $country );
			} else {
				$found[] = $country;
			}
		}

		return $found;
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
			return array( 'extension' => $this->error( $field, 'extension', __( 'Write the number without the extension.', 'openforms' ) ) );
		}

		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );

		if ( preg_match( '/^\+[0-9]{5,15}$/', $value ) && self::countries_of( $value, $allowed ) ) {
			return array();
		}

		if ( preg_match( '~^\s*\(?\s*011[\s).\-]*\d~', $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( '011 does not call abroad from this country. Write + and the country code instead, for example +39.', 'openforms' ) ) );
		}

		$country = 1 === count( $allowed ) ? $allowed[0] : ( ! empty( $field['country'] ) ? $field['country'] : '' );
		$rules   = Countries::get( $country );
		$digits  = preg_replace( '/\D/', '', $value );
		if ( '+' !== substr( $value, 0, 1 ) && $rules && 0 === strpos( $digits, (string) $rules['phone'] ) ) {
			/* translators: %s: calling code with its plus, such as +39. */
			$message = sprintf( __( 'It is not clear whether this number starts with the country code. Write it in full, beginning with %s.', 'openforms' ), '+' . $rules['phone'] );

			return array( 'invalid' => $this->error( $field, 'invalid', $message ) );
		}

		$country = 1 === count( $allowed ) ? $allowed[0] : ( ! empty( $field['country'] ) ? $field['country'] : ( $allowed ? $allowed[0] : 'GB' ) );
		$rules   = Countries::get( $country );
		$example = '+' . $rules['phone'] . ' ' . $rules['phone_example'];
		/* translators: %s: example of a telephone number. */
		$message = sprintf( __( 'Check the number. Choose the country, or write it in full, for example %s.', 'openforms' ), $example );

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

		$html  = '<span class="opf-parts opf-phone">';
		$index = Countries::index();

		if ( 1 !== count( $names ) ) {
			$own             = $ctx;
			$own['required'] = false;
			$id              = $ctx['id'] . '-country';
			$html           .= '<span class="opf-part opf-part-country" data-opf-part="country"><label for="' . esc_attr( $id ) . '">'
				. esc_html__( 'Country', 'openforms' ) . '</label><select '
				. trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'class' => 'opf-input', 'autocomplete' => 'tel-country-code' ), 'country' ) )
				. ' data-opf-phone-country><option value="">' . esc_html__( 'Choose…', 'openforms' ) . '</option>';
			foreach ( $names as $code => $name ) {
				$html .= '<option value="' . esc_attr( $code ) . '" data-code="' . esc_attr( $index[ $code ][0] ) . '"'
					. ( in_array( $code, self::MAIN, true ) ? ' data-main' : '' )
					. selected( $selected, $code, false ) . '>' . esc_html( $name . ' +' . $index[ $code ][0] ) . '</option>';
			}
			$html .= '</select></span>';
		}

		return $html . '<span class="opf-part opf-part-number" data-opf-part="number"><label for="' . esc_attr( $ctx['id'] . '-number' ) . '">'
			. esc_html__( 'Number', 'openforms' ) . '</label>'
			. $this->input( 'tel', $field, $value, $ctx, array( 'autocomplete' => 'tel', 'inputmode' => 'tel', 'maxlength' => 40 ), 'number' )
			. '</span></span>';
	}

	/** Script. */
	public function scripts( array $field ): array {
		return array( 'phone' );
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
