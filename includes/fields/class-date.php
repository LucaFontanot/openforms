<?php
/**
 * A calendar date.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as Y-m-d, with limits that may be relative to today.
 */
class Date extends Input {

	/** The last day a date input takes when there is no other limit. As in calendar.js. */
	const LAST = '9999-12-31';

	/** Type key. */
	public function type(): string {
		return 'date';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Date', 'liberonda-forms' );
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
		$timed = array( 'with_time' => true );

		return array_merge(
			array(
				array( 'key' => 'with_time', 'type' => 'toggle', 'label' => __( 'Ask for the time too', 'liberonda-forms' ), 'default' => false, 'group' => 'content' ),
				array( 'key' => 'time_min', 'type' => 'text', 'label' => __( 'First time offered', 'liberonda-forms' ), 'help' => '09:00', 'default' => '09:00', 'group' => 'content', 'show_if' => $timed ),
				array( 'key' => 'time_max', 'type' => 'text', 'label' => __( 'Last time offered', 'liberonda-forms' ), 'help' => '18:00', 'default' => '18:00', 'group' => 'content', 'show_if' => $timed ),
				array( 'key' => 'time_step', 'type' => 'number', 'label' => __( 'Minutes between two times', 'liberonda-forms' ), 'default' => 30, 'group' => 'content', 'show_if' => $timed ),
			),
			$this->day_settings()
		);
	}

	/** Which days can be chosen, and how they are shown. */
	protected function day_settings(): array {
		global $wp_locale;
		$help = __( 'A date (2027-01-31), today, or a distance from today such as +30 days or -18 years.', 'liberonda-forms' );
		$days = array();
		for ( $n = 0; $n < 7; $n++ ) {
			$day                = ( $n + (int) get_option( 'start_of_week', 1 ) ) % 7;
			$days[ 'd' . $day ] = $wp_locale->get_weekday( $day );
		}

		return array(
			array( 'key' => 'min', 'type' => 'text', 'label' => __( 'Earliest date', 'liberonda-forms' ), 'help' => $help, 'default' => '', 'group' => 'limits' ),
			array( 'key' => 'max', 'type' => 'text', 'label' => __( 'Latest date', 'liberonda-forms' ), 'help' => $help, 'default' => '', 'group' => 'limits' ),
			array( 'key' => 'blocked_days', 'type' => 'checks', 'label' => __( 'Days of the week that cannot be chosen', 'liberonda-forms' ), 'choices' => $days, 'default' => array(), 'group' => 'limits' ),
			array( 'key' => 'blocked_dates', 'type' => 'textarea', 'label' => __( 'Dates that cannot be chosen', 'liberonda-forms' ), 'help' => __( 'One in each line: 2027-08-15, a period such as 2027-08-01 to 2027-08-20, or 12-25 for every year.', 'liberonda-forms' ), 'default' => '', 'group' => 'limits' ),
			array(
				'key'     => 'date_look',
				'type'    => 'select',
				'label'   => __( 'Calendar', 'liberonda-forms' ),
				'choices' => array(
					'popup'  => __( 'Opens from the box', 'liberonda-forms' ),
					'inline' => __( 'Always open', 'liberonda-forms' ),
					'native' => __( 'The one of the browser', 'liberonda-forms' ),
				),
				'default' => 'popup',
				'group'   => 'look',
			),
		);
	}

	/**
	 * Forms saved by the first version keep the calendar of the browser.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return $old ? array( 'date_look' => 'native' ) : array();
	}

	/** Errors whose text the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + array(
			'blocked' => __( 'Message for a day that cannot be chosen', 'liberonda-forms' ),
			'time'    => __( 'Message when the time is missing or not offered', 'liberonda-forms' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		foreach ( array( 'min', 'max' ) as $limit ) {
			$text            = strtolower( $field[ $limit ] );
			$field[ $limit ] = '' === self::resolve( $text ) ? '' : $text;
		}
		foreach ( array(
			'time_min' => '09:00',
			'time_max' => '18:00',
		) as $limit => $default ) {
			if ( isset( $field[ $limit ] ) && ! Time::is_time( $field[ $limit ] ) ) {
				$field[ $limit ] = $default;
			}
		}
		if ( isset( $field['time_step'] ) && is_int( $field['time_step'] ) ) {
			$field['time_step'] = min( 720, max( 5, $field['time_step'] ) );
		}

		return $field;
	}

	/**
	 * Lines of the blocked dates that cannot be read, and limits no day or time can meet.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		$bad = self::blocked( $field )[1];
		if ( $bad ) {
			/* translators: 1: field label, 2: what cannot be read. */
			$out['blocked_dates'] = sprintf( __( 'The field "%1$s": "%2$s" is not a date that can be blocked. Write it like 2027-08-15, 2027-08-01 to 2027-08-20, or 12-25.', 'liberonda-forms' ), Fields::called( $field ), $bad[0] );
		}
		if ( self::after( $field['min'], $field['max'] ) ) {
			$out['max'] = $this->crossed( $field, 'min', 'max' );
		}
		if ( ! empty( $field['with_time'] ) && $field['time_min'] > $field['time_max'] ) {
			$out['time_max'] = $this->crossed( $field, 'time_min', 'time_max' );
		}

		return $out;
	}

	/**
	 * Whether a limit is after another on every day of the calendar. A date and a distance from
	 * today are not compared: what is wrong now may be right later. Nor are days and months, unless
	 * the shortest months say so too.
	 *
	 * @param string $min First day.
	 * @param string $max Last day.
	 */
	private static function after( $min, $max ): bool {
		if ( self::is_date( $min ) || self::is_date( $max ) ) {
			return self::is_date( $min ) && self::is_date( $max ) && $min > $max;
		}
		if ( '' === $min || '' === $max ) {
			return false;
		}
		$far = array();
		foreach ( array( $min, $max ) as $limit ) {
			list( $count, $unit ) = 'today' === $limit ? array( 0, '' ) : sscanf( $limit, '%d %[a-z]' );
			$unit                 = rtrim( $unit, 's' );
			$far[]                = array( $count * ( 'year' === $unit ? 12 : ( 'week' === $unit ? 7 : 1 ) ), $count ? in_array( $unit, array( 'month', 'year' ), true ) : null );
		}
		list( list( $low, $months ), list( $high, $other ) ) = $far;
		if ( null === $months || null === $other || $months === $other ) {
			return $low > $high;
		}

		return ( $months ? $low * ( $low > 0 ? 28 : 31 ) : $low ) > ( $other ? $high * ( $high > 0 ? 31 : 28 ) : $high );
	}

	/**
	 * Periods that cannot be chosen, and the lines that could not be read.
	 *
	 * @param array $field Field.
	 * @return array[] First the periods: array( from, to ), each Y-m-d, or m-d for every year.
	 */
	public static function blocked( array $field ): array {
		$periods = array();
		$bad     = array();
		foreach ( preg_split( '/[\n,;]+/', isset( $field['blocked_dates'] ) ? (string) $field['blocked_dates'] : '' ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^((?:\d{4}-)?\d\d-\d\d)(?:\s*(?:to|\.\.|–|-|\/)\s*((?:\d{4}-)?\d\d-\d\d))?$/u', $line, $m ) ) {
				$bad[] = $line;
				continue;
			}
			$from = $m[1];
			$to   = isset( $m[2] ) ? $m[2] : $from;
			// A year with a 29 February checks the days that come back each year.
			$real = strlen( $from ) === strlen( $to ) && self::is_date( 5 === strlen( $from ) ? '2028-' . $from : $from ) && self::is_date( 5 === strlen( $to ) ? '2028-' . $to : $to );
			if ( ! $real || ( 10 === strlen( $from ) && $from > $to ) ) {
				$bad[] = $line;
				continue;
			}
			$periods[] = array( $from, $to );
		}

		return array( array_slice( $periods, 0, 500 ), $bad );
	}

	/**
	 * Whether a day falls in one of the blocked periods. The script has the same rule.
	 *
	 * @param string  $date    Y-m-d.
	 * @param array[] $periods See blocked().
	 */
	protected static function is_blocked( $date, array $periods ): bool {
		foreach ( $periods as $period ) {
			$day = 5 === strlen( $period[0] ) ? substr( $date, 5 ) : $date;
			// 12-24 to 01-06 goes over the end of the year.
			if ( $period[0] <= $period[1] ? $day >= $period[0] && $day <= $period[1] : $day >= $period[0] || $day <= $period[1] ) {
				return true;
			}
		}

		return false;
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
	 * Digits of any script. With a time, "2027-01-31 14:30".
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		if ( empty( $field['with_time'] ) ) {
			return self::figures( is_array( $raw ) && isset( $raw['date'] ) ? $raw['date'] : $raw );
		}
		if ( is_array( $raw ) ) {
			$raw = trim( self::figures( isset( $raw['date'] ) ? $raw['date'] : '' ) . ' ' . self::figures( isset( $raw['time'] ) ? $raw['time'] : '' ) );
		}

		return substr( (string) preg_replace( '/^(\S+)T(?=\d)/', '$1 ', self::figures( $raw ) ), 0, 30 );
	}

	/**
	 * The times offered with a date.
	 *
	 * @param array $field Field.
	 * @return string[] H:i.
	 */
	public function times( array $field ): array {
		return Time::slots( $field['time_min'], $field['time_max'], $this->number_setting( $field, 'time_step', 30 ) );
	}

	/**
	 * Real dates within the limits.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! empty( $field['with_time'] ) ) {
			$split = explode( ' ', (string) $value, 2 );
			$own   = array( 'with_time' => false ) + $field;
			$found = Time::is_time( $split[0] ) ? array() : $this->check( $split[0], $own, $ctx );
			if ( $found ) {
				return $found;
			}
			if ( ! isset( $split[1] ) ) {
				return array( 'time' => $this->error( $field, 'time', __( 'Choose both the date and the time.', 'liberonda-forms' ) ) );
			}
			return in_array( $split[1], $this->times( $field ), true ) ? array() : array( 'time' => $this->error( $field, 'time', __( 'Choose one of the times in the list.', 'liberonda-forms' ) ) );
		}
		if ( ! self::is_date( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write a date that exists, for example 2027-01-31.', 'liberonda-forms' ) ) );
		}

		$min = self::resolve( isset( $field['min'] ) ? $field['min'] : '' );
		$max = self::resolve( isset( $field['max'] ) ? $field['max'] : '' );

		if ( '' !== $min && $value < $min ) {
			/* translators: %s: date. */
			return array( 'min' => $this->error( $field, 'min', sprintf( __( 'Choose %s or a later date.', 'liberonda-forms' ), self::show( $min ) ) ) );
		}
		if ( '' !== $max && $value > $max ) {
			/* translators: %s: date. */
			return array( 'max' => $this->error( $field, 'max', sprintf( __( 'Choose %s or an earlier date.', 'liberonda-forms' ), self::show( $max ) ) ) );
		}

		return $this->check_day( $value, $field );
	}

	/**
	 * Days that cannot be chosen.
	 *
	 * @param string $date  Y-m-d.
	 * @param array  $field Field.
	 */
	protected function check_day( $date, array $field ): array {
		$days = isset( $field['blocked_days'] ) ? (array) $field['blocked_days'] : array();
		if ( in_array( 'd' . gmdate( 'w', (int) strtotime( $date . ' UTC' ) ), $days, true ) || self::is_blocked( $date, self::blocked( $field )[0] ) ) {
			return array( 'blocked' => $this->error( $field, 'blocked', __( 'This day is not available. Choose another one.', 'liberonda-forms' ) ) );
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
	 * Limits as attributes. Relative ones are left to the server, pages are cached. The last day
	 * of the four digit years keeps browsers from taking a year of six.
	 *
	 * @param array $field Field.
	 */
	protected static function limits( array $field ): array {
		$limits = array( 'max' => self::LAST );
		foreach ( array( 'min', 'max' ) as $limit ) {
			if ( isset( $field[ $limit ] ) && self::is_date( $field[ $limit ] ) ) {
				$limits[ $limit ] = $field[ $limit ];
			}
		}

		return $limits;
	}

	/**
	 * What the calendar and the checks of the script need.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$days    = isset( $field['blocked_days'] ) ? (array) $field['blocked_days'] : array();
		$periods = self::blocked( $field )[0];
		$data    = array_filter(
			array(
				'offDays'  => array_map(
					static function ( $day ) {
						return (int) substr( $day, 1 );
					},
					$days
				),
				'offDates' => $periods,
				'timed'    => ! empty( $field['with_time'] ),
			)
		);
		$out     = array(
			'data'     => $data,
			'messages' => array(
				'blocked' => $this->error( $field, 'blocked', __( 'This day is not available. Choose another one.', 'liberonda-forms' ) ),
				'time'    => $this->error( $field, 'time', __( 'Choose both the date and the time.', 'liberonda-forms' ) ),
			),
		);
		if ( ! $days && ! $periods ) {
			unset( $out['messages']['blocked'] );
		}
		if ( empty( $data['timed'] ) ) {
			unset( $out['messages']['time'] );
		}
		if ( $this->calendar( $field ) ) {
			$out['data']['calendar'] = 'inline' === $field['date_look'] ? 'inline' : 'popup';
			$out['words']            = array(
				'weekStart' => (int) get_option( 'start_of_week', 1 ),
				'calOpen'   => __( 'Open the calendar', 'liberonda-forms' ),
				'calTitle'  => __( 'Choose a date', 'liberonda-forms' ),
				'calPrev'   => __( 'Previous month', 'liberonda-forms' ),
				'calNext'   => __( 'Next month', 'liberonda-forms' ),
				'calYear'   => __( 'Year', 'liberonda-forms' ),
				'calMonth'  => __( 'Month', 'liberonda-forms' ),
				'calToday'  => __( 'Today', 'liberonda-forms' ),
				'calClear'  => __( 'Clear', 'liberonda-forms' ),
				'calOff'    => __( 'not available', 'liberonda-forms' ),
				'calEnd'    => __( 'Now choose the last day.', 'liberonda-forms' ),
			);
		}

		return $out;
	}

	/** Whether our calendar takes the place of the one of the browser. */
	private function calendar( array $field ): bool {
		return isset( $field['date_look'] ) && 'native' !== $field['date_look'];
	}

	/** Script. */
	public function scripts( array $field ): array {
		return $this->calendar( $field ) ? array( 'calendar' ) : array();
	}

	/**
	 * A date input, with a list of times when they are asked.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		if ( empty( $field['with_time'] ) ) {
			return $this->input( 'date', $field, $value, $ctx, self::limits( $field ) );
		}
		$split        = explode( ' ', is_string( $value ) ? $value : '', 2 );
		$date         = $ctx;
		$time         = $ctx;
		$date['name'] = $ctx['name'] . '[date]';
		$time['name'] = $ctx['name'] . '[time]';
		$time['id']   = $ctx['id'] . '-time';
		$html         = '<span class="lbf-datetime">' . $this->input( 'date', $field, $split[0], $date, self::limits( $field ) )
			. '<select ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $time, array( 'class' => 'lbf-input lbf-time-list', 'aria-label' => __( 'Time', 'liberonda-forms' ) ) ) )
			. '><option value="">' . esc_html__( 'Time', 'liberonda-forms' ) . '</option>';
		foreach ( $this->times( $field ) as $slot ) {
			$html .= '<option value="' . $slot . '"' . ( isset( $split[1] ) && $slot === $split[1] ? ' selected' : '' ) . '>' . esc_html( Time::show( $slot ) ) . '</option>';
		}

		return $html . '</select></span>';
	}

	/**
	 * In the format of the site.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$split = explode( ' ', is_string( $value ) ? $value : '', 2 );

		return isset( $split[1] ) && Time::is_time( $split[1] ) ? self::show( $split[0] ) . ' ' . Time::show( $split[1] ) : self::show( $value );
	}
}
