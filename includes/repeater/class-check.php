<?php
/**
 * Checks the answers in the rows of a repeating group.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Repeater;

use Liberonda\Forms\Answers;
use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Every answer by its own type. An error is named "people.3.email": the group, the number the row
 * was posted with, the field.
 *
 * @internal
 */
class Check {

	/**
	 * The rows of a message that arrives.
	 *
	 * @param array $field  Group.
	 * @param array $read   As Rows::read() gives it, its rows with the calculations in them.
	 * @param array $state  State of the group, with "rows".
	 * @param array $values Answers of the form.
	 * @param array $ctx    lang, trusted, required.
	 * @return array { rows as they are kept, errors by name }.
	 */
	public static function rows( array $field, array $read, array $state, array $values, array $ctx ): array {
		$clean  = array();
		$errors = array();
		$lacks  = false;
		foreach ( $read['rows'] as $n => $row ) {
			$blank = ! empty( $row[ Rows::BLANK ] );
			$kept  = $blank ? array( Rows::BLANK => true ) : array();
			foreach ( Rows::fields( $field ) as $inner ) {
				$key  = $inner['key'];
				$type = Fields::get( $inner['type'] );
				$now  = isset( $state['rows'][ $n ][ $key ] ) ? $state['rows'][ $n ][ $key ] : array();
				if ( ! $type || ! array_key_exists( $key, $row ) || ( isset( $now['visible'] ) && ! $now['visible'] ) || ! empty( $now['disabled'] ) ) {
					continue;
				}
				$value        = array_key_exists( 'value', $now ) && null !== $now['value'] ? $now['value'] : $row[ $key ];
				$kept[ $key ] = $value;
				$found        = isset( $read['broken'][ $n ][ $key ] ) ? array( 'message' => $read['broken'][ $n ][ $key ] ) : Answers::judge(
					$value,
					$inner,
					$type,
					$now,
					array(
						'values'  => $row + $values,
						'confirm' => isset( $read['confirm'][ $n ] ) && array_key_exists( $key, $read['confirm'][ $n ] ) ? $read['confirm'][ $n ][ $key ] : null,
					) + $ctx
				);
				if ( $found ) {
					$errors[ $field['key'] . '.' . $read['ids'][ $n ] . '.' . $key ] = $found;
					$lacks = $lacks || $blank;
				}
			}
			$clean[ $n ] = $kept;
		}
		// Where the empty fields of a missing row are pointed at, "fill in at least" says it twice.
		$found = $read['over']
			? array( 'message' => __( 'There is too much text here to be sent.', 'liberonda-forms' ) )
			: Answers::judge( $clean, $field, Fields::get( 'repeater' ), $state, array( 'rows' => true, 'values' => $values, 'confirm' => null ) + $ctx ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		if ( $found && ( ! $lacks || $read['over'] ) ) {
			$errors = array( $field['key'] => $found ) + $errors;
		}
		return array( $clean, $errors );
	}

	/**
	 * The rows by the number they were posted with, for a page that shows them again.
	 *
	 * @param array $read  As Rows::read() gives it.
	 * @param array $clean Rows in the same order.
	 */
	public static function numbered( array $read, array $clean ): array {
		$out = array();
		foreach ( $clean as $n => $row ) {
			$out[ $read['ids'][ $n ] ] = $row;
		}
		return $out;
	}

	/**
	 * Numbers nobody can read are never saved, whatever a filter says of the errors.
	 *
	 * @param array $field  Group.
	 * @param array $read   As Rows::read() gives it.
	 * @param array $clean  Rows.
	 * @param array $errors Errors so far.
	 * @return array The errors to add.
	 */
	public static function unreadable( array $field, array $read, array $clean, array $errors ): array {
		$out = array();
		foreach ( $clean as $n => $row ) {
			foreach ( Rows::fields( $field ) as $inner ) {
				$value = isset( $row[ $inner['key'] ] ) ? $row[ $inner['key'] ] : '';
				$name  = $field['key'] . '.' . $read['ids'][ $n ] . '.' . $inner['key'];
				if ( is_string( $value ) && 0 === strpos( $value, '!' ) && Fields::get( $inner['type'] ) instanceof Fields\Number && ! isset( $errors[ $name ] ) ) {
					$out[ $name ] = array( 'message' => __( 'This value is not valid.', 'liberonda-forms' ) );
				}
			}
		}
		return $out;
	}

	/**
	 * What the owner should know about the groups of a form.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Level, code, message, field.
	 */
	public static function issues( array $doc, callable $add ) {
		$most = (int) ini_get( 'max_input_vars' );
		foreach ( $doc['fields'] as $field ) {
			$inputs = 0;
			foreach ( Rows::fields( $field ) as $inner ) {
				$type    = Fields::get( $inner['type'] );
				$inputs += $type && $type->is_input() ? max( 1, count( $type->parts() ) ) : 0;
			}
			$rows = 'repeater' === $field['type'] ? Rows::bounds( $field )[1] : 0;
			// Some room is left for the other fields.
			if ( $most > 0 && $rows * ( $inputs + 1 ) + 100 > $most ) {
				/* translators: 1: field label, 2: number of rows, 3: number of values. */
				$add( 'warning', 'many_rows', sprintf( __( 'The group "%1$s" can have %2$d rows, but this server reads only %3$d values of a message: the last rows could be lost. Allow fewer rows, or ask the host to raise "max_input_vars".', 'liberonda-forms' ), Fields::called( $field ), $rows, $most ), $field['key'] );
			}
		}
	}

	/**
	 * Rows that staff changed in a stored entry: the first thing that is wrong, with its place.
	 *
	 * @param array $rows  New rows.
	 * @param array $field Group; "stored" has the rows as they were.
	 * @param array $ctx   Context of validate().
	 * @return array Code => message, empty when all is well.
	 */
	public static function stored( array $rows, array $field, array $ctx ): array {
		$had = isset( $field['stored'] ) && is_array( $field['stored'] ) ? array_values( $field['stored'] ) : array();
		foreach ( Rows::filled( $rows ) as $n => $row ) {
			foreach ( Rows::fields( $field ) as $inner ) {
				$type = Fields::get( $inner['type'] );
				if ( ! $type || ! array_key_exists( $inner['key'], $row ) ) {
					continue;
				}
				// What any row held stays allowed: rows may have changed places.
				foreach ( $had as $old ) {
					if ( isset( $old[ $inner['key'] ] ) && $old[ $inner['key'] ] === $row[ $inner['key'] ] ) {
						continue 2;
					}
				}
				$inner['stored'] = isset( $had[ $n ][ $inner['key'] ] ) ? $had[ $n ][ $inner['key'] ] : '';
				$found           = $type->validate(
					$row[ $inner['key'] ],
					array( 'lang' => $ctx['lang'] ) + $inner,
					array(
						'lang'     => $ctx['lang'],
						'required' => false,
						'options'  => null,
						'values'   => $row + (array) $ctx['values'],
						'confirm'  => $row[ $inner['key'] ],
					)
				);
				if ( $found ) {
					return array( 'row' => View::title( $field, $n + 1 ) . ', ' . View::label( $inner ) . ': ' . reset( $found ) );
				}
			}
		}
		return array();
	}
}
