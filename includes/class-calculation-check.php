<?php
/**
 * What is wrong with the calculations of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Mistakes in formulas, fields they cannot read, circles, currencies that do not go together.
 *
 * @internal Called through Calculations::issues().
 */
class Calculation_Check {

	/**
	 * What is wrong with the calculations of a form.
	 *
	 * @param array $doc Clean document.
	 * @return array[] As Form_Check::issues().
	 */
	public static function issues( array $doc ) {
		$fields = array_column( Repeater\Rows::flat( $doc['fields'] ), null, 'key' );
		$owners = Repeater\Rows::owners( $doc['fields'] );
		$named  = array_map( array( Fields::class, 'called' ), $fields );
		$out    = array();
		$add    = static function ( $level, $code, $message, $key ) use ( &$out ) {
			$out[] = array(
				'level'   => $level,
				'code'    => $code,
				'message' => $message,
				'field'   => $key,
				'setting' => 'formula',
			);
		};
		foreach ( $fields as $key => $field ) {
			if ( 'calculation' !== $field['type'] ) {
				continue;
			}
			$read = Formula_Parser::read( $field['formula'] );
			if ( $read['error'] ) {
				/* translators: 1: field label, 2: what is wrong. */
				$add( 'error', 'bad_formula', sprintf( __( 'The calculation "%1$s": %2$s', 'liberonda-forms' ), $named[ $key ], Formula_Parser::message( $read['error'] ) ), $key );
			}
			foreach ( Calculations::reads( $field ) as $name ) {
				$type = isset( $fields[ $name ] ) ? Fields::get( $fields[ $name ]['type'] ) : null;
				if ( ! isset( $fields[ $name ] ) ) {
					/* translators: 1: field label, 2: field label. */
					$add( 'error', 'missing_field', sprintf( __( 'The calculation "%1$s" uses the field "%2$s", which does not exist.', 'liberonda-forms' ), $named[ $key ], isset( $named[ $name ] ) ? $named[ $name ] : $name ), $key );
				} elseif ( isset( $owners[ $name ] ) && ( ! isset( $owners[ $key ] ) || $owners[ $key ] !== $owners[ $name ] ) ) {
					/* translators: 1: field label, 2: field label, 3: an example of a formula. */
					$add( 'error', 'bad_formula', sprintf( __( 'The calculation "%1$s" uses "%2$s", which is in the rows of a group. Say what to do with all of them, for example %3$s.', 'liberonda-forms' ), $named[ $key ], $named[ $name ], 'sum({' . $owners[ $name ] . '.' . $name . '})' ), $key );
				} elseif ( $type && ( ! $type->is_input() || 'password' === $type->type() ) ) {
					/* translators: 1: field label, 2: field label. */
					$add( 'error', 'bad_formula', sprintf( __( 'The calculation "%1$s" uses "%2$s", which has no answer to calculate with.', 'liberonda-forms' ), $named[ $key ], isset( $named[ $name ] ) ? $named[ $name ] : $name ), $key );
				}
				if ( isset( $fields[ $name ] ) && Repeater\View::is_sensitive( $fields[ $name ] ) && empty( $field['sensitive'] ) ) {
					/* translators: 1: field label, 2: field label. */
					$add( 'warning', 'reads_sensitive', sprintf( __( 'The calculation "%1$s" uses "%2$s", which is sensitive: its result tells something about the answer. Mark it as sensitive too.', 'liberonda-forms' ), $named[ $key ], isset( $named[ $name ] ) ? $named[ $name ] : $name ), $key );
				}
			}
			foreach ( $read['refs'] as $ref ) {
				$parts = explode( '.', $ref, 2 );
				if ( isset( $parts[1], $fields[ $parts[0] ] ) && 'repeater' === $fields[ $parts[0] ]['type'] && ( ! isset( $owners[ $parts[1] ] ) || $owners[ $parts[1] ] !== $parts[0] ) ) {
					/* translators: 1: field label, 2: field key. */
					$add( 'error', 'missing_field', sprintf( __( 'The calculation "%1$s" uses the field "%2$s", which does not exist.', 'liberonda-forms' ), $named[ $key ], $ref ), $key );
				}
			}
		}
		foreach ( Calculations::order( $doc )['circular'] as $key ) {
			// Others only wait for one that goes round in circles.
			$reached = array();
			$next    = Calculations::uses( $fields[ $key ], $owners );
			while ( $next ) {
				$reached = array_merge( $reached, $next );
				$next    = array_diff( array_merge( array(), ...array_map( static function ( $name ) use ( $fields, $owners ) {
					return isset( $fields[ $name ] ) ? Calculations::uses( $fields[ $name ], $owners ) : array();
				}, array_values( $next ) ) ), $reached );
			}
			if ( ! in_array( (string) $key, $reached, true ) ) {
				continue;
			}
			/* translators: %s: field label. */
			$add( 'error', 'circular_formula', sprintf( __( 'The calculation "%s" depends on its own result.', 'liberonda-forms' ), $named[ $key ] ), $key );
		}
		foreach ( $fields as $key => $field ) {
			if ( 'product' === $field['type'] && $field['currency'] !== Calculations::currency( $doc ) ) {
				/* translators: 1: field label, 2: currency code, 3: currency code. */
				$add( 'error', 'mixed_currencies', sprintf( __( 'The product "%1$s" is in %2$s, but the form counts in %3$s. Use one currency.', 'liberonda-forms' ), $named[ $key ], $field['currency'], Calculations::currency( $doc ) ), $key );
			}
		}
		$marked = array_filter(
			$fields,
			static function ( $field ) {
				return 'calculation' === $field['type'] && ! empty( $field['total'] );
			}
		);
		if ( count( $marked ) > 1 ) {
			$add( 'error', 'two_totals', __( 'Only one calculation can be the total to pay.', 'liberonda-forms' ), (string) array_keys( $marked )[1] );
		}
		return $out;
	}
}
