<?php
/**
 * A time of day.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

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
		return __( 'Time', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'date';
	}

	/** Icon name. */
	public function icon(): string {
		return 'time';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'min', 'type' => 'text', 'label' => __( 'Earliest time', 'openforms' ), 'help' => '09:00', 'default' => '' ),
			array( 'key' => 'max', 'type' => 'text', 'label' => __( 'Latest time', 'openforms' ), 'help' => '18:00', 'default' => '' ),
			array( 'key' => 'step', 'type' => 'number', 'label' => __( 'Steps of minutes', 'openforms' ), 'default' => 0 ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'min'  => '',
			'max'  => '',
			'step' => 0,
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array( 'step' => 'whole' );
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		foreach ( array( 'min', 'max' ) as $limit ) {
			$text            = self::clean( isset( $field[ $limit ] ) ? $field[ $limit ] : '' );
			$field[ $limit ] = self::is_time( $text ) ? $text : '';
		}
		$step          = $this->keep_number( $field, 'step', 0 );
		$field['step'] = is_int( $step ) ? min( 720, $step ) : $step;

		return $field;
	}

	/**
	 * Whether a text is a time written H:i.
	 *
	 * @param mixed $time Text.
	 */
	private static function is_time( $time ): bool {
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
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write a time, for example 14:30.', 'openforms' ) ) );
		}
		if ( ! empty( $field['min'] ) && $value < $field['min'] ) {
			/* translators: %s: time. */
			return array( 'min' => $this->error( $field, 'min', sprintf( __( 'Choose %s or later.', 'openforms' ), $field['min'] ) ) );
		}
		if ( ! empty( $field['max'] ) && $value > $field['max'] ) {
			/* translators: %s: time. */
			return array( 'max' => $this->error( $field, 'max', sprintf( __( 'Choose %s or earlier.', 'openforms' ), $field['max'] ) ) );
		}

		$step = $this->number_setting( $field, 'step', 0 );
		// Steps count from the earliest time, as browsers do.
		$from = ! empty( $field['min'] ) ? $field['min'] : '00:00';
		if ( $step > 0 && 0 !== ( self::minutes( $value ) - self::minutes( $from ) ) % $step ) {
			/* translators: 1: number of minutes, 2: time. */
			return array( 'step' => $this->error( $field, 'step', sprintf( __( 'Choose a time every %1$d minutes, starting at %2$s.', 'openforms' ), $step, $from ) ) );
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
	 * A time input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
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
}
