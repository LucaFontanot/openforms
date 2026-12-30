<?php
/**
 * A calendar date.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as Y-m-d, with limits that may be relative to today.
 */
class Date extends Input {

	/** Type key. */
	public function type(): string {
		return 'date';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Date', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'date';
	}

	/** Icon name. */
	public function icon(): string {
		return 'date';
	}

	/** Extra settings. */
	public function settings(): array {
		$help = __( 'A date (2027-01-31), today, or a distance from today such as +30 days or -18 years.', 'openforms' );

		return array(
			array( 'key' => 'min', 'type' => 'text', 'label' => __( 'Earliest date', 'openforms' ), 'help' => $help, 'default' => '' ),
			array( 'key' => 'max', 'type' => 'text', 'label' => __( 'Latest date', 'openforms' ), 'help' => $help, 'default' => '' ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'min' => '',
			'max' => '',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		foreach ( array( 'min', 'max' ) as $limit ) {
			$text            = strtolower( self::clean( isset( $field[ $limit ] ) ? $field[ $limit ] : '' ) );
			$field[ $limit ] = '' === self::resolve( $text ) ? '' : $text;
		}

		return $field;
	}

	/**
	 * Whether a text is a real date written Y-m-d.
	 *
	 * @param mixed $date Text.
	 */
	public static function is_date( $date ): bool {
		return is_string( $date ) && preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * A limit as a date, empty when there is none.
	 *
	 * @param mixed $limit Date, "today" or "+30 days".
	 */
	public static function resolve( $limit ): string {
		if ( self::is_date( $limit ) ) {
			return $limit;
		}
		if ( ! is_string( $limit ) || ! preg_match( '/^(today|[+-]\d{1,4} (day|week|month|year)s?)$/D', $limit ) ) {
			return '';
		}

		// Today in the time zone of the site, not of the server.
		return current_datetime()->modify( $limit )->format( 'Y-m-d' );
	}

	/**
	 * Digits of any script.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return self::figures( $raw );
	}

	/**
	 * Real dates within the limits.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! self::is_date( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write a date that exists, for example 2027-01-31.', 'openforms' ) ) );
		}

		$min = self::resolve( isset( $field['min'] ) ? $field['min'] : '' );
		$max = self::resolve( isset( $field['max'] ) ? $field['max'] : '' );

		if ( '' !== $min && $value < $min ) {
			/* translators: %s: date. */
			return array( 'min' => $this->error( $field, 'min', sprintf( __( 'Choose %s or a later date.', 'openforms' ), self::show( $min ) ) ) );
		}
		if ( '' !== $max && $value > $max ) {
			/* translators: %s: date. */
			return array( 'max' => $this->error( $field, 'max', sprintf( __( 'Choose %s or an earlier date.', 'openforms' ), self::show( $max ) ) ) );
		}

		return array();
	}

	/**
	 * A date written as the site writes dates.
	 *
	 * @param mixed $date Y-m-d.
	 */
	public static function show( $date ): string {
		if ( ! self::is_date( $date ) ) {
			return is_string( $date ) ? $date : '';
		}

		$utc = new \DateTimeZone( 'UTC' );

		return (string) wp_date( (string) get_option( 'date_format', 'Y-m-d' ), ( new \DateTimeImmutable( $date, $utc ) )->getTimestamp(), $utc );
	}

	/**
	 * Limits as attributes. Relative ones are left to the server, pages are cached.
	 *
	 * @param array $field Field.
	 */
	protected static function limits( array $field ): array {
		$limits = array();
		foreach ( array( 'min', 'max' ) as $limit ) {
			if ( isset( $field[ $limit ] ) && self::is_date( $field[ $limit ] ) ) {
				$limits[ $limit ] = $field[ $limit ];
			}
		}

		return $limits;
	}

	/**
	 * A date input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return $this->input( 'date', $field, $value, $ctx, self::limits( $field ) );
	}

	/**
	 * In the format of the site.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return self::show( $value );
	}
}
