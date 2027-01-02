<?php
/**
 * A time of day.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as H:i.
 */
class Time extends Input {

	/** Type key. */
	public function type(): string {
		return 'time';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Time', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'date';
	}

	/** Icon name. */
	public function icon(): string {
		return 'time';
	}

	/** Errors whose text the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + array( 'step' => __( 'Message when the time is between two steps', 'liberonda-forms' ) );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'min', 'type' => 'text', 'label' => __( 'Earliest time', 'liberonda-forms' ), 'help' => '09:00', 'default' => '', 'group' => 'limits' ),
			array( 'key' => 'max', 'type' => 'text', 'label' => __( 'Latest time', 'liberonda-forms' ), 'help' => '18:00', 'default' => '', 'group' => 'limits' ),
			array( 'key' => 'step', 'type' => 'number', 'label' => __( 'Steps of minutes', 'liberonda-forms' ), 'default' => 0, 'group' => 'limits' ),
			array(
				'key'     => 'time_look',
				'type'    => 'select',
				'label'   => __( 'How the time is chosen', 'liberonda-forms' ),
				'help'    => __( 'A menu and buttons offer a time every 30 minutes unless you write other steps.', 'liberonda-forms' ),
				'choices' => array(
					'box'     => __( 'Written in a box', 'liberonda-forms' ),
					'menu'    => __( 'From a menu', 'liberonda-forms' ),
					'buttons' => __( 'With buttons', 'liberonda-forms' ),
				),
				'default' => 'box',
				'group'   => 'look',
			),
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
			$field[ $limit ] = self::is_time( $field[ $limit ] ) ? $field[ $limit ] : '';
		}
		if ( is_int( $field['step'] ) ) {
			$field['step'] = min( 720, $field['step'] );
		}

		return $field;
	}

	/**
	 * A day that ends before it starts.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out = parent::problems( $field );
		if ( '' !== $field['min'] && '' !== $field['max'] && $field['min'] > $field['max'] ) {
			$out['max'] = $this->crossed( $field, 'min', 'max' );
		}

		return $out;
	}

	/**
	 * Times from one to another.
	 *
	 * @param string $from H:i, or empty for midnight.
	 * @param string $to   H:i, or empty for the end of the day.
	 * @param int    $step Minutes, at least five.
	 * @return string[] H:i.
	 */
	public static function slots( $from, $to, $step ): array {
		$step = max( 5, (int) $step );
		$last = self::minutes( self::is_time( $to ) ? $to : '23:59' );
		$out  = array();
		for ( $at = self::minutes( self::is_time( $from ) ? $from : '00:00' ); $at <= $last; $at += $step ) {
			$out[] = sprintf( '%02d:%02d', intdiv( $at, 60 ), $at % 60 );
		}

		return $out;
	}

	/**
	 * A time as the site writes times.
	 *
	 * @param string $time H:i.
	 */
	public static function show( $time ): string {
		return self::is_time( $time ) ? (string) wp_date( (string) get_option( 'time_format', 'H:i' ), 60 * self::minutes( $time ), new \DateTimeZone( 'UTC' ) ) : (string) $time;
	}

	/**
	 * The step in minutes: a list needs one.
	 *
	 * @param array $field Field.
	 */
	private function step( array $field ): int {
		$step = (int) $this->number_setting( $field, 'step', 0 );

		return $this->listed( $field ) ? ( $step ? max( 5, $step ) : 30 ) : $step;
	}

	/** Whether the times are offered, not written. */
	private function listed( array $field ): bool {
		return isset( $field['time_look'] ) && 'box' !== $field['time_look'];
	}

	/**
	 * Whether a text is a time written H:i.
	 *
	 * @param mixed $time Text.
	 */
	public static function is_time( $time ): bool {
		return is_string( $time ) && 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/D', $time );
	}

	/**
	 * Pads the hour and drops seconds.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = substr( str_replace( '：', ':', self::figures( $raw ) ), 0, 20 );

		if ( preg_match( '/^(\d{1,2}):(\d\d)(:00(\.0+)?)?$/D', $text, $m ) ) {
			return str_pad( $m[1], 2, '0', STR_PAD_LEFT ) . ':' . $m[2];
		}

		return $text;
	}

	/**
	 * Real time, within limits, on a step.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! self::is_time( $value ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write a time, for example 14:30.', 'liberonda-forms' ) ) );
		}
		if ( ! empty( $field['min'] ) && $value < $field['min'] ) {
			/* translators: %s: time. */
			return array( 'min' => $this->error( $field, 'min', sprintf( __( 'Choose %s or later.', 'liberonda-forms' ), $field['min'] ) ) );
		}
		if ( ! empty( $field['max'] ) && $value > $field['max'] ) {
			/* translators: %s: time. */
			return array( 'max' => $this->error( $field, 'max', sprintf( __( 'Choose %s or earlier.', 'liberonda-forms' ), $field['max'] ) ) );
		}

		$step = $this->step( $field );
		// Steps count from the earliest time, as browsers do.
		$from = ! empty( $field['min'] ) ? $field['min'] : '00:00';
		if ( $step > 0 && 0 !== ( self::minutes( $value ) - self::minutes( $from ) ) % $step ) {
			/* translators: 1: number of minutes, 2: time. */
			return array( 'step' => $this->error( $field, 'step', sprintf( __( 'Choose a time every %1$d minutes, starting at %2$s.', 'liberonda-forms' ), $step, $from ) ) );
		}

		return array();
	}

	/**
	 * Minutes since midnight.
	 *
	 * @param string $time H:i.
	 */
	private static function minutes( $time ): int {
		return 60 * (int) substr( $time, 0, 2 ) + (int) substr( $time, 3, 2 );
	}

	/**
	 * A time input, a menu or buttons.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		if ( $this->listed( $field ) ) {
			return $this->slot_list( $field, is_string( $value ) ? $value : '', $ctx );
		}

		return $this->input(
			'time',
			$field,
			$value,
			$ctx,
			array(
				'min'  => isset( $field['min'] ) ? $field['min'] : '',
				'max'  => isset( $field['max'] ) ? $field['max'] : '',
				'step' => $this->number_setting( $field, 'step', 0 ) ? 60 * $this->number_setting( $field, 'step' ) : '',
			)
		);
	}

	/**
	 * The times as a menu or as buttons.
	 *
	 * @param array  $field Field.
	 * @param string $value Value.
	 * @param array  $ctx   Context.
	 */
	private function slot_list( array $field, $value, array $ctx ): string {
		$slots = self::slots( $field['min'], $field['max'], $this->step( $field ) );
		$bare  = array_merge( $field, array( 'placeholder' => '' ) );
		if ( 'menu' === $field['time_look'] ) {
			$html = '<select ' . trim( $this->attrs( $bare, $ctx, array( 'class' => 'lbf-input' ) ) ) . '><option value="">' . esc_html( ! empty( $field['placeholder'] ) ? $field['placeholder'] : __( 'Choose…', 'liberonda-forms' ) ) . '</option>';
			foreach ( $slots as $slot ) {
				$html .= '<option value="' . $slot . '"' . ( $slot === $value ? ' selected' : '' ) . '>' . esc_html( self::show( $slot ) ) . '</option>';
			}
			return $html . '</select>';
		}
		$html = '<span class="lbf-choices lbf-as-pills lbf-slots" role="radiogroup" aria-label="' . esc_attr( ! empty( $ctx['label'] ) ? $ctx['label'] : $this->name() ) . '">';
		foreach ( $slots as $i => $slot ) {
			$own       = $ctx;
			$own['id'] = $i ? $ctx['id'] . '-' . $i : $ctx['id'];
			$html     .= '<label class="lbf-choice"><input type="radio" ' . trim( $this->attrs( $bare, $own ) ) . ' value="' . $slot . '"' . ( $slot === $value ? ' checked' : '' ) . '> <span>' . esc_html( self::show( $slot ) ) . '</span></label>';
		}

		return $html . '</span>';
	}
}
