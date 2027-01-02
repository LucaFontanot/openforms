<?php
/**
 * Numbers, typed the way the language writes them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * A decimal number, stored with a point.
 *
 * Unreadable input is kept behind a "!" so that it never passes for a number:
 * "1.5" typed in Italian is not one and a half.
 */
class Number extends Input {

	use Affixed;

	/** Type key. */
	public function type(): string {
		return 'number';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Number', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'number';
	}

	/** Icon name. */
	public function icon(): string {
		return 'number';
	}

	/** Extra settings. */
	public function settings(): array {
		return array_merge(
			array(
				array( 'key' => 'min', 'type' => 'text', 'label' => __( 'Smallest number', 'liberonda-forms' ), 'default' => '', 'group' => 'limits' ),
				array( 'key' => 'max', 'type' => 'text', 'label' => __( 'Largest number', 'liberonda-forms' ), 'default' => '', 'group' => 'limits' ),
				array( 'key' => 'decimals', 'type' => 'number', 'label' => __( 'Decimal places', 'liberonda-forms' ), 'default' => 0, 'group' => 'format' ),
				array( 'key' => 'thousands', 'type' => 'toggle', 'label' => __( 'Separate the thousands', 'liberonda-forms' ), 'default' => false, 'group' => 'format' ),
				self::unique_setting(),
				array( 'key' => 'stepper', 'type' => 'toggle', 'label' => __( 'Buttons for less and more', 'liberonda-forms' ), 'default' => false, 'group' => 'look' ),
				array( 'key' => 'step_by', 'type' => 'text', 'label' => __( 'How much each press adds', 'liberonda-forms' ), 'default' => '1', 'group' => 'look', 'show_if' => array( 'stepper' => true ) ),
			),
			self::affix_settings()
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array(
			'min'      => 'decimal',
			'max'      => 'decimal',
			'decimals' => 'whole',
			'default'  => 'decimal',
			'step_by'  => 'decimal',
		);
	}

	/** Decimal places of a field that sets none. A type that counts pieces has no such setting. */
	private function places(): int {
		$defaults = $this->defaults();

		return isset( $defaults['decimals'] ) ? (int) $defaults['decimals'] : 0;
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		foreach ( array( 'min', 'max' ) as $limit ) {
			$field[ $limit ] = $this->keep_number( $field, $limit, '' );
		}
		$field['step_by'] = $this->keep_number( $field, 'step_by', '1' );
		$decimals          = $this->keep_number( $field, 'decimals', $this->places() );
		$field['decimals'] = is_int( $decimals ) ? min( 6, $decimals ) : $decimals;

		return $field;
	}

	/**
	 * Decimal and grouping signs of a language.
	 *
	 * @param string $locale Locale.
	 * @return string[] Decimal sign, grouping sign.
	 */
	public static function separators( $locale ): array {
		if ( preg_match( '/^(de|it|fr)_(CH|LI)/', $locale ) ) {
			return array( '.', "'" );
		}

		$point = preg_match( '/^(en|ja|ko|zh|th|he|hi|bn|gu|ta|te|kn|ml|mr|ne|my|km|si|ar|ary|fa|ur|ms|sw|am|tl|ga|cy)(_|$)/', $locale )
			|| preg_match( '/^es_(MX|US|GT|DO|PR|PE|HN|NI|PA|SV)/', $locale );

		return $point ? array( '.', ',' ) : array( ',', '.' );
	}

	/**
	 * The language numbers are typed in: the one of the request, switched by the caller.
	 */
	private static function locale(): string {
		return (string) determine_locale();
	}

	/**
	 * Reads a number. Returns null when the text could mean something else.
	 *
	 * @param string $text   Typed text.
	 * @param string $locale Locale.
	 */
	public static function read( $text, $locale ) {
		list( $decimal, $group ) = self::separators( $locale );

		$text = str_replace( array( "\u{066B}", "\u{066C}" ), array( $decimal, $group ), Countries::digits( (string) $text ) );
		$text = (string) preg_replace( '/[\x{200E}\x{200F}\x{061C}]/u', '', $text );
		$text = (string) preg_replace( '/[\x{00A0}\x{202F}\x{2009}]/u', ' ', (string) $text );
		$text = str_replace( array( '−', '’', '．', '，' ), array( '-', "'", '.', ',' ), trim( $text ) );

		$d      = preg_quote( $decimal, '/' );
		$groups = '(?:' . preg_quote( $group, '/' ) . "| |')";
		$whole  = '\d+|\d{1,3}(?<g>' . $groups . ')\d{3}(?:\k<g>\d{3})*';
		if ( preg_match( '/_IN$/', $locale ) ) {
			$whole .= '|\d{1,2}(?:,\d{2})*,\d{3}';
		}

		if ( ! preg_match( '/^([+-]?)(' . $whole . ')(?:' . $d . '(?<f>\d+))?$/D', $text, $match ) ) {
			return null;
		}

		$integer  = ltrim( (string) preg_replace( '/\D/', '', $match[2] ), '0' );
		$fraction = isset( $match['f'] ) ? $match['f'] : '';

		if ( strlen( $integer ) > 15 || strlen( $fraction ) > 10 ) {
			return null;
		}

		$number = ( '' === $integer ? '0' : $integer ) . ( '' === $fraction ? '' : '.' . $fraction );

		return '-' === $match[1] && preg_match( '/[1-9]/', $number ) ? '-' . $number : $number;
	}

	/**
	 * A decimal with a point, or "!" and the text.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = substr( self::clean( $raw ), 0, 50 );
		if ( '' === $text ) {
			return '';
		}

		$number = self::read( $text, ! empty( $field['lang'] ) ? $field['lang'] : self::locale() );
		if ( null === $number ) {
			return '!' . $text;
		}

		$decimals = $this->number_setting( $field, 'decimals', $this->places() );
		$parts    = explode( '.', $number );
		$fraction = isset( $parts[1] ) ? rtrim( $parts[1], '0' ) : '';

		if ( strlen( $fraction ) > $decimals ) {
			return $parts[0] . '.' . $fraction;
		}

		return $decimals ? $parts[0] . '.' . str_pad( $fraction, $decimals, '0' ) : $parts[0];
	}

	/**
	 * Readable, within limits, not too precise.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$lang     = ! empty( $ctx['lang'] ) ? $ctx['lang'] : self::locale();
		$decimals = $this->number_setting( $field, 'decimals', $this->places() );

		if ( ! is_string( $value ) || ! preg_match( '/^-?\d+(\.\d+)?$/D', $value ) ) {
			/* translators: %s: example of a number. */
			$message = sprintf( __( 'Write a number, for example %s.', 'liberonda-forms' ), self::show( $decimals ? '1234.5' : '1234', $lang ) );

			// "1.5" where the comma is the decimal sign: say how this language writes it.
			$other = is_string( $value ) ? self::read( ltrim( $value, '!' ), '.' === self::separators( $lang )[0] ? 'it_IT' : 'en_US' ) : null;
			if ( null !== $other ) {
				/* translators: %s: the number the person probably meant. */
				$message = sprintf( __( 'Write it as %s.', 'liberonda-forms' ), self::show( $other, $lang ) );
			}

			return array( 'invalid' => $this->error( $field, 'invalid', $message ) );
		}

		$dot = strpos( $value, '.' );
		if ( false !== $dot && strlen( $value ) - $dot - 1 > $decimals ) {
			/* translators: %d: number of decimal places. */
			$message = $decimals ? sprintf( __( 'Use at most %d decimal places.', 'liberonda-forms' ), $decimals ) : __( 'Write a whole number, without decimals.', 'liberonda-forms' );

			return array( 'decimals' => $this->error( $field, 'decimals', $message ) );
		}

		$min = $this->number_setting( $field, 'min' );
		if ( null !== $min && (float) $value < $min ) {
			/* translators: %s: number. */
			return array( 'min' => $this->error( $field, 'min', sprintf( __( 'Write %s or more.', 'liberonda-forms' ), self::show( $field['min'], $lang ) ) ) );
		}
		$max = $this->number_setting( $field, 'max' );
		if ( null !== $max && (float) $value > $max ) {
			/* translators: %s: number. */
			return array( 'max' => $this->error( $field, 'max', sprintf( __( 'Write %s or less.', 'liberonda-forms' ), self::show( $field['max'], $lang ) ) ) );
		}

		return array();
	}

	/**
	 * A stored number with the signs of a language.
	 *
	 * @param string $value    Decimal with a point.
	 * @param string $lang     Locale.
	 * @param bool   $grouping Whether thousands are separated.
	 */
	public static function show( $value, $lang, $grouping = false ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( ! preg_match( '/^(-?)(\d+)(?:\.(\d+))?$/', $value, $match ) ) {
			return ltrim( $value, '!' );
		}

		list( $decimal, $group ) = self::separators( $lang );
		$integer                 = $grouping ? (string) preg_replace( '/\B(?=(\d{3})+$)/', $group, $match[2] ) : $match[2];

		return $match[1] . $integer . ( isset( $match[3] ) ? $decimal . $match[3] : '' );
	}

	/**
	 * A text input with a number keypad: type="number" loses commas and reacts to the wheel.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$negative = $this->number_setting( $field, 'min', -1 ) < 0;
		// A default that cannot be read is not shown: the visitor would send it back.
		if ( isset( $field['default'] ) && $value === $field['default'] && null === $this->number_setting( $field, 'default' ) ) {
			$value = '';
		}

		$extra = array(
			// Phone keypads have no minus sign.
			'inputmode' => $negative ? 'text' : ( $this->number_setting( $field, 'decimals', $this->places() ) ? 'decimal' : 'numeric' ),
			'maxlength' => 30,
		);
		$text  = self::show( $value, $ctx['lang'], ! empty( $field['thousands'] ) );

		return self::between(
			$this->side( $field, 'before' ),
			$this->side( $field, 'after' ),
			$ctx,
			function ( array $ctx ) use ( $field, $text, $extra ) {
				return $this->input( 'text', $field, $text, $ctx, $extra );
			}
		);
	}

	/**
	 * The text on one side of the box.
	 *
	 * @param array  $field Field.
	 * @param string $side  before or after.
	 */
	protected function side( array $field, $side ): string {
		return isset( $field[ $side . '_text' ] ) ? (string) $field[ $side . '_text' ] : '';
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + self::unique_error();
	}

	/**
	 * What the buttons and the separators need.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$out = array( 'data' => array_filter( array( 'thousands' => ! empty( $field['thousands'] ) ) ) );
		if ( ! empty( $field['stepper'] ) ) {
			$step                   = $this->number_setting( $field, 'step_by', 1 );
			$out['data']['stepper'] = $step > 0 ? $step : 1;
			$out['words']           = array(
				'less' => __( 'Less', 'liberonda-forms' ),
				'more' => __( 'More', 'liberonda-forms' ),
			);
		}

		return $out;
	}

	/** Script. */
	public function scripts( array $field ): array {
		return empty( $field['stepper'] ) && empty( $field['thousands'] ) ? array() : array( 'typing' );
	}

	/**
	 * With thousands separated.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return self::show( $value, $lang, true );
	}
}
