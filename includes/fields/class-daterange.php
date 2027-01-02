<?php
/**
 * From one date to another.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Two dates, the second not before the first.
 */
class Daterange extends Date {

	use Composed;

	/** Type key. */
	public function type(): string {
		return 'daterange';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Date range', 'liberonda-forms' );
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
			'from' => __( 'From', 'liberonda-forms' ),
			'to'   => __( 'To', 'liberonda-forms' ),
		);
	}

	/** Extra settings. */
	public function settings(): array {
		return array_merge(
			array(
				array( 'key' => 'min_days', 'type' => 'number', 'label' => __( 'Fewest days', 'liberonda-forms' ), 'help' => __( 'First and last day included. 0 means no limit.', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' ),
				array( 'key' => 'max_days', 'type' => 'number', 'label' => __( 'Most days', 'liberonda-forms' ), 'help' => __( 'First and last day included. 0 means no limit.', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' ),
			),
			$this->day_settings(),
			$this->box_settings()
		);
	}

	/** Errors whose text the owner may rewrite. */
	public function error_codes(): array {
		return array_diff_key( parent::error_codes(), array( 'time' => '' ) ) + array(
			'order'    => __( 'Message when the last day comes before the first', 'liberonda-forms' ),
			'min_days' => __( 'Message when the period is too short', 'liberonda-forms' ),
			'max_days' => __( 'Message when the period is too long', 'liberonda-forms' ),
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
				$errors[ $part . ':required' ] = $this->error( $field, 'required', __( 'Choose a date.', 'liberonda-forms' ) );
				continue;
			}
			foreach ( $this->check( $date, $field, $ctx ) as $code => $message ) {
				$errors[ $part . ':' . $code ] = $message;
			}
		}

		if ( ! $errors && $value['from'] > $value['to'] ) {
			$errors['to:order'] = $this->error( $field, 'order', __( 'The end date cannot be before the start date.', 'liberonda-forms' ) );
		}

		return $errors ? $errors : $this->check_period( $value['from'], $value['to'], $field );
	}

	/**
	 * How long the period is, and what stands in it.
	 *
	 * @param string $from  First day.
	 * @param string $to    Last day.
	 * @param array  $field Field.
	 */
	private function check_period( $from, $to, array $field ): array {
		$days = 1 + (int) round( ( strtotime( $to . ' UTC' ) - strtotime( $from . ' UTC' ) ) / DAY_IN_SECONDS );
		$min  = $this->number_setting( $field, 'min_days', 0 );
		$max  = $this->number_setting( $field, 'max_days', 0 );
		if ( $min > 0 && $days < $min ) {
			return array( 'to:min_days' => $this->length_error( $field, 'min_days' ) );
		}
		if ( $max > 0 && $days > $max ) {
			return array( 'to:max_days' => $this->length_error( $field, 'max_days' ) );
		}
		// A holiday in the middle breaks a period; a day of the week does not. No longer than ten
		// years are walked through.
		$periods = self::blocked( $field )[0];
		$day     = new \DateTimeImmutable( $from, new \DateTimeZone( 'UTC' ) );
		for ( $n = 0; $periods && $n < min( $days, 3660 ); $n++ ) {
			if ( self::is_blocked( $day->format( 'Y-m-d' ), $periods ) ) {
				return array( 'to:blocked' => $this->error( $field, 'blocked', __( 'Some days of this period are not available.', 'liberonda-forms' ) ) );
			}
			$day = $day->modify( '+1 day' );
		}

		return array();
	}

	/**
	 * What to say of a period that is too short or too long.
	 *
	 * @param array  $field Field.
	 * @param string $limit min_days or max_days.
	 */
	private function length_error( array $field, $limit ): string {
		$days = $this->number_setting( $field, $limit, 0 );
		/* translators: %d: number of days. */
		$text = 'min_days' === $limit ? _n( 'Choose at least %d day.', 'Choose at least %d days.', $days, 'liberonda-forms' ) : _n( 'Choose no more than %d day.', 'Choose no more than %d days.', $days, 'liberonda-forms' );

		return $this->error( $field, $limit, sprintf( $text, $days ) );
	}

	/**
	 * What the calendar and the checks of the script need.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$out = parent::client( $field, $lang );
		foreach ( array( 'min_days', 'max_days' ) as $limit ) {
			$days = $this->number_setting( $field, $limit, 0 );
			if ( $days > 0 ) {
				$out['data'][ $limit ]     = $days;
				$out['messages'][ $limit ] = $this->length_error( $field, $limit );
			}
		}

		return $out;
	}

	/**
	 * Two date inputs.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$html = '<span class="' . self::boxes_class( $field, 'lbf-range' ) . '">';
		foreach ( $this->parts() as $part => $label ) {
			$text  = is_array( $value ) && isset( $value[ $part ] ) ? $value[ $part ] : '';
			$html .= self::box( $field, $ctx, $part, $label, $this->input( 'date', array_merge( $field, array( 'part_placeholders' => array() ) ), $text, $ctx, self::limits( $field ), $part ) );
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
