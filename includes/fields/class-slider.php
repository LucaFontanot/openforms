<?php
/**
 * A number chosen by dragging.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Logic;

defined( 'ABSPATH' ) || exit;

/**
 * One handle on a line. It always has an answer: where it starts, or where it was left.
 */
class Slider extends Input {

	use Probes;

	/** Most stops of a line. */
	const STOPS = 100000;

	/** Type key. */
	public function type(): string {
		return 'slider';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Slider', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'number';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'min', 'type' => 'text', 'label' => __( 'From', 'liberonda-forms' ), 'default' => '0', 'group' => 'limits' ),
			array( 'key' => 'max', 'type' => 'text', 'label' => __( 'To', 'liberonda-forms' ), 'default' => '100', 'group' => 'limits' ),
			array( 'key' => 'step', 'type' => 'text', 'label' => __( 'Step', 'liberonda-forms' ), 'default' => '1', 'group' => 'limits' ),
			array( 'key' => 'prefix', 'type' => 'text', 'label' => __( 'Before the number', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'format' ),
			array( 'key' => 'suffix', 'type' => 'text', 'label' => __( 'After the number', 'liberonda-forms' ), 'help' => __( 'For example km or %.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'format' ),
			array(
				'key'     => 'bubble',
				'type'    => 'select',
				'label'   => __( 'Show the number', 'liberonda-forms' ),
				'choices' => array(
					'bubble' => __( 'Above the handle', 'liberonda-forms' ),
					'side'   => __( 'Beside the line', 'liberonda-forms' ),
				),
				'default' => 'bubble',
				'group'   => 'look',
			),
			array( 'key' => 'show_ends', 'type' => 'toggle', 'label' => __( 'Show the smallest and the largest number', 'liberonda-forms' ), 'default' => true, 'group' => 'look' ),
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return array(
			'min'  => 'decimal',
			'max'  => 'decimal',
			'step' => 'decimal',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		foreach ( array( 'min' => '0', 'max' => '100', 'step' => '1' ) as $key => $default ) {
			$field[ $key ] = $this->keep_number( $field, $key, $default );
		}

		return $field;
	}

	/**
	 * Settings that make no line.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out  = parent::problems( $field );
		$min  = $this->number_setting( $field, 'min' );
		$max  = $this->number_setting( $field, 'max' );
		$step = $this->number_setting( $field, 'step' );
		if ( ! $out && $max <= $min ) {
			/* translators: %s: field label. */
			$out['max'] = sprintf( __( 'The slider "%s" must end at a larger number than it starts.', 'liberonda-forms' ), Fields::called( $field ) );
		} elseif ( ! $out && ( $step <= 0 || ( $max - $min ) / $step > self::STOPS ) ) {
			/* translators: %s: field label. */
			$out['step'] = sprintf( __( 'The step of the slider "%s" must be larger than zero, and not so small that nobody could choose.', 'liberonda-forms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/** Smallest, largest, step and decimal places, always usable. */
	protected function bounds( array $field ): array {
		$min    = (float) $this->number_setting( $field, 'min', 0 );
		$max    = (float) $this->number_setting( $field, 'max', $min + 100 );
		$max    = $max > $min ? $max : $min + 1;
		$step   = (float) $this->number_setting( $field, 'step', 1 );
		$step   = $step > 0 && ( $max - $min ) / $step <= self::STOPS ? $step : ( $max - $min ) / 100;
		$places = 0;
		foreach ( array( 'min', 'step' ) as $key ) {
			$dot    = strpos( (string) $field[ $key ], '.' );
			$places = false === $dot ? $places : max( $places, strlen( rtrim( (string) $field[ $key ], '0' ) ) - $dot - 1 );
		}

		return array( $min, $max, $step, min( 6, $places ) );
	}

	/**
	 * A plain number with the decimals of the step. The browser sends a point in every language.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return $this->plain( self::figures( $raw ), $field );
	}

	/** One stop of the line, written in one way. */
	protected function plain( $text, array $field ): string {
		if ( ! preg_match( Logic::DECIMAL, $text ) || strlen( $text ) > 25 ) {
			return '' === $text ? '' : '!' . substr( $text, 0, 50 );
		}

		return \Liberonda\Forms\Formula::decimal( (float) $text, $this->bounds( $field )[3] );
	}

	/**
	 * On the line and on a stop.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		list( $min, $max, $step ) = $this->bounds( $field );
		$steps                    = is_string( $value ) && preg_match( Logic::DECIMAL, $value ) ? ( (float) $value - $min ) / $step : -1;
		if ( $steps < -1e-6 || (float) $value > $max + $step * 1e-6 || abs( $steps - round( $steps ) ) > 1e-4 ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Choose a number on the line.', 'liberonda-forms' ) ) );
		}

		return array();
	}

	/** Where the handle starts: the default, or the beginning of the line. */
	protected function start( array $field, $part = '' ): string {
		$default = '' === $part ? $field['default'] : ( is_array( $field['default'] ) && isset( $field['default'][ $part ] ) ? $field['default'][ $part ] : '' );
		$value   = is_scalar( $default ) ? $this->plain( (string) $default, $field ) : '';
		if ( '' !== $value && ! $this->check( $value, array( 'errors' => array() ) + $field, array() ) ) {
			return $value;
		}
		list( $min, $max, $step, $places ) = $this->bounds( $field );

		return \Liberonda\Forms\Formula::decimal( 'to' === $part ? $min + floor( ( $max - $min ) / $step + 1e-9 ) * $step : $min, $places );
	}

	/**
	 * A handle nobody moved says nothing.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 */
	public function answered( $value, array $field ): bool {
		return $value !== $this->start( $field );
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'invalid' ) );
	}

	/** Around the number: "%s km". */
	public static function pattern( array $field ): string {
		return $field['prefix'] . '%s' . ( '' === $field['suffix'] || preg_match( '/^[%°\s]/u', $field['suffix'] ) ? '' : "\u{00A0}" ) . $field['suffix'];
	}

	/**
	 * What the script writes above the handle.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		list( , , , $places ) = $this->bounds( $field );

		return array(
			'data' => array(
				'decimals' => $places,
				'pattern'  => self::pattern( $field ),
			),
		);
	}

	/** One handle. */
	protected function handle( array $field, $value, array $ctx, $part = '' ): string {
		list( $min, $max, $step ) = $this->bounds( $field );
		$ctx['required']          = false;
		$text                     = str_replace( '%s', Number::show( $value, $ctx['lang'], true ), self::pattern( $field ) );
		$own                      = array_merge( $field, array( 'placeholder' => '' ) );

		return $this->input(
			'range',
			$own,
			$value,
			$ctx,
			array(
				'class'          => 'lbf-range',
				'min'            => \Liberonda\Forms\Formula::decimal( $min, 6, true ),
				'max'            => \Liberonda\Forms\Formula::decimal( $max, 6, true ),
				'step'           => \Liberonda\Forms\Formula::decimal( $step, 6, true ),
				'aria-valuetext' => $text,
				'aria-label'     => '' === $part ? '' : $this->parts()[ $part ],
			),
			$part
		);
	}

	/** The line around its handles. */
	protected function line( array $field, array $ctx, $handles, array $values ): string {
		list( $min, $max, , $places ) = $this->bounds( $field );
		$say                          = static function ( $number ) use ( $field, $ctx ) {
			return esc_html( str_replace( '%s', Number::show( $number, $ctx['lang'], true ), self::pattern( $field ) ) );
		};
		$bubbles                      = '';
		foreach ( $values as $value ) {
			$bubbles .= '<output class="lbf-bubble" aria-hidden="true" hidden>' . $say( $value ) . '</output>';
		}
		$html = '<span class="lbf-slide lbf-slide-' . esc_attr( $field['bubble'] ) . ( count( $values ) > 1 ? ' lbf-slide-two' : '' ) . '" data-lbf-slide><span class="lbf-slide-line">' . $handles . $bubbles . '</span>';
		if ( $field['show_ends'] ) {
			$html .= '<span class="lbf-slide-ends" aria-hidden="true"><span>' . $say( \Liberonda\Forms\Formula::decimal( $min, $places ) ) . '</span><span>' . $say( \Liberonda\Forms\Formula::decimal( $max, $places ) ) . '</span></span>';
		}

		return $html . '</span>';
	}

	/**
	 * The control.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value = is_scalar( $value ) && preg_match( Logic::DECIMAL, (string) $value ) ? (string) $value : $this->start( $field );

		return $this->line( $field, $ctx, $this->handle( $field, $value, $ctx ), array( $value ) );
	}

	/**
	 * With what stands before and after the number.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return '' === $value ? '' : str_replace( '%s', Number::show( $value, $lang, true ), self::pattern( $field ) );
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'slider' );
	}
}
