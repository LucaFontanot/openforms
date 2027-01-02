<?php
/**
 * From one number to another.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Two handles on one line, for a budget or an age.
 */
class Range extends Slider {

	/** Type key. */
	public function type(): string {
		return 'range';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Range slider', 'liberonda-forms' );
	}

	/** Two handles. */
	public function is_group(): bool {
		return true;
	}

	/** The two ends. */
	public function parts(): array {
		return array(
			'from' => __( 'From', 'liberonda-forms' ),
			'to'   => __( 'To', 'liberonda-forms' ),
		);
	}

	/** Two answers cannot come from one parameter. */
	public function prefillable(): bool {
		return false;
	}

	/**
	 * Both ends, the smaller first.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = array();
		foreach ( array( 'from', 'to' ) as $part ) {
			$value[ $part ] = $this->plain( self::figures( is_array( $raw ) && isset( $raw[ $part ] ) ? $raw[ $part ] : '' ), $field );
		}
		if ( is_numeric( $value['from'] ) && is_numeric( $value['to'] ) && (float) $value['from'] > (float) $value['to'] ) {
			return array(
				'from' => $value['to'],
				'to'   => $value['from'],
			);
		}

		return $value;
	}

	/**
	 * Both ends on the line.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! is_array( $value ) ) {
			return parent::check( $value, $field, $ctx );
		}
		foreach ( array( 'from', 'to' ) as $part ) {
			$found = parent::check( isset( $value[ $part ] ) ? $value[ $part ] : '', $field, $ctx );
			if ( $found ) {
				return $found;
			}
		}

		return array();
	}

	/**
	 * Handles nobody moved say nothing.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 */
	public function answered( $value, array $field ): bool {
		return array(
			'from' => $this->start( $field, 'from' ),
			'to'   => $this->start( $field, 'to' ),
		) !== $value;
	}

	/**
	 * The control.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$values = array();
		$html   = '';
		foreach ( array( 'from', 'to' ) as $part ) {
			$one             = is_array( $value ) && isset( $value[ $part ] ) ? (string) $value[ $part ] : '';
			$values[ $part ] = preg_match( \Liberonda\Forms\Logic::DECIMAL, $one ) ? $one : $this->start( $field, $part );
			$html           .= $this->handle( $field, $values[ $part ], $ctx, $part );
		}

		return $this->line( $field, $ctx, $html, $values );
	}

	/**
	 * Both ends in words.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		if ( ! is_array( $value ) || $this->is_empty( $value ) ) {
			return '';
		}

		$ends = array();
		foreach ( array( 'from', 'to' ) as $part ) {
			$ends[] = isset( $value[ $part ] ) && is_scalar( $value[ $part ] ) ? parent::format( (string) $value[ $part ], $field, $lang ) : '';
		}

		return implode( " \u{2013} ", array_filter( $ends, 'strlen' ) );
	}
}
