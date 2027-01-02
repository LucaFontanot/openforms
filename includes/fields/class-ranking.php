<?php
/**
 * Things in order of preference.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * The options in the order the visitor gives them. Without a script each has a list of places.
 */
class Ranking extends Input {

	use Probes;

	/** Type key. */
	public function type(): string {
		return 'ranking';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Order of preference', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'choice';
	}

	/** Options are edited in the panel. */
	public function has_options(): bool {
		return true;
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** An order cannot come from one parameter. */
	public function prefillable(): bool {
		return false;
	}

	/** Value => label. */
	private static function options( array $field ): array {
		return array_column( $field['options'], 'label', 'value' );
	}

	/**
	 * The options, the first choice first.
	 *
	 * @param mixed $raw   A list, or places: { pos: option number => place }.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		if ( isset( $raw['pos'] ) && is_array( $raw['pos'] ) ) {
			$places = array();
			foreach ( array_keys( self::options( $field ) ) as $i => $option ) {
				$place = isset( $raw['pos'][ $i ] ) ? (int) self::figures( $raw['pos'][ $i ] ) : 0;
				if ( $place > 0 ) {
					$places[ (string) $option ] = $place;
				}
			}
			// Two in the same place are left as they are: check() then asks again.
			if ( count( array_unique( $places ) ) < count( $places ) ) {
				return array( '!twice' );
			}
			asort( $places );
			return array_map( 'strval', array_keys( $places ) );
		}

		return array_values( array_filter( array_map( array( self::class, 'clean' ), array_slice( array_values( $raw ), 0, 500 ) ), 'strlen' ) );
	}

	/**
	 * Every offered option once.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$offered = array_map( 'strval', array_keys( self::options( $field ) ) );
		if ( isset( $ctx['options'] ) && is_array( $ctx['options'] ) ) {
			$offered = array_values( array_intersect( $offered, array_map( 'strval', $ctx['options'] ) ) );
		}
		$given = array_map( 'strval', (array) $value );
		if ( count( $given ) !== count( $offered ) || array_diff( $offered, $given ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', __( 'Give every item a place of its own.', 'liberonda-forms' ) ) );
		}

		return array();
	}

	/** What to say when nothing was ordered. */
	protected function missing(): string {
		return __( 'Put the items in order.', 'liberonda-forms' );
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'invalid' ) );
	}

	/**
	 * Words for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return array(
			'messages' => $this->said( $field, $lang, array( array( '!x' ) ) ),
			'words'    => array(
				/* translators: %s: name of an item. */
				'rankUp'   => __( 'Move up: %s', 'liberonda-forms' ),
				/* translators: %s: name of an item. */
				'rankDown' => __( 'Move down: %s', 'liberonda-forms' ),
				/* translators: 1: name of an item, 2: its place, 3: number of items. */
				'rankAt'   => __( '%1$s, place %2$s of %3$s', 'liberonda-forms' ),
				'rankHow'  => __( 'Drag the items, or use the arrows, to put them in order.', 'liberonda-forms' ),
				'rankKeep' => __( 'The order is right as it is', 'liberonda-forms' ),
			),
		);
	}

	/**
	 * A list of the items with their places; the script makes it one to drag.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$options = self::options( $field );
		$given   = array_values( array_filter( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), 'strlen' ) );
		$given   = array_values( array_intersect( $given, array_map( 'strval', array_keys( $options ) ) ) );
		$numbers = array_flip( array_map( 'strval', array_keys( $options ) ) );
		$order   = array_merge( $given, array_diff( array_map( 'strval', array_keys( $options ) ), $given ) );
		$html    = '';
		foreach ( $order as $at => $option ) {
			$i           = $numbers[ $option ];
			$own         = $ctx;
			$own['id']   = $at ? $ctx['id'] . '-' . $i : $ctx['id'];
			$own['name'] = $ctx['name'] . '[pos][' . $i . ']';
			$html       .= '<li class="lbf-rank lbf-box" data-lbf-value="' . self::val( $option ) . '"><label class="lbf-rank-label" for="' . esc_attr( $own['id'] ) . '">' . esc_html( $options[ $option ] ) . '</label>'
				. '<select ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'class' => 'lbf-input lbf-rank-place' ) ) ) . '><option value=""></option>';
			for ( $n = 1; $n <= count( $options ); $n++ ) {
				$html .= '<option value="' . $n . '"' . ( $given && $n === $at + 1 && in_array( $option, $given, true ) ? ' selected' : '' ) . '>' . $n . '</option>';
			}
			$html .= '</select></li>';
		}

		return '<ol class="lbf-ranks" data-lbf-ranks="' . esc_attr( $ctx['name'] ) . '"' . ( $given ? ' data-lbf-ordered' : '' ) . '>' . $html . '</ol>';
	}

	/**
	 * Numbered, one on each line.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$options = self::options( $field );
		$lines   = array();
		foreach ( array_values( (array) $value ) as $i => $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$lines[] = ( $i + 1 ) . '. ' . ( isset( $options[ (string) $item ] ) ? $options[ (string) $item ] : $item );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'ranking' );
	}
}
