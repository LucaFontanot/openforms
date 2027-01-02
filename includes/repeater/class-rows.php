<?php
/**
 * The rows of a repeating group: its fields, what was posted, which rows count.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Repeater;

use Liberonda\Forms\Answers;
use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * The answer of a group is a list of rows, each of them key => answer. While a message is being
 * checked a row may carry BLANK: it is there only so that its empty fields can be pointed at, and
 * nothing counts it.
 *
 * @internal
 */
class Rows {

	/** Marks a row that nobody filled in. No key of a field starts with "_". */
	const BLANK = '_blank';

	/** Posted with each row, so that a row of empty ticks is seen too: "1", or "0" for a spare row. */
	const SENT = '_';

	/** Most rows, whatever the owner writes, and most bytes of all of them together. */
	const MOST  = 100;
	const BYTES = 400000;

	/** Most fields in one group. */
	const FIELDS = 30;

	/** Types that have no place in a row. */
	const OUTSIDE = array( 'file', 'signature', 'password', 'serial', 'repeater', 'page', 'section', 'payment' );

	/**
	 * Whether a field of a type may stand in a group. An unknown type may: its add-on is switched off.
	 *
	 * @param string $type Type.
	 */
	public static function allows( $type ): bool {
		return ! in_array( $type, self::OUTSIDE, true );
	}

	/**
	 * The fields of a group; none for any other field.
	 *
	 * @param array $field Field.
	 * @return array[]
	 */
	public static function fields( array $field ): array {
		return isset( $field['type'], $field['fields'] ) && 'repeater' === $field['type'] && is_array( $field['fields'] ) ? $field['fields'] : array();
	}

	/**
	 * The fields of a form with those of each group after the group.
	 *
	 * @param array[] $fields Fields.
	 * @return array[]
	 */
	public static function flat( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			$out[] = $field;
			foreach ( is_array( $field ) ? self::fields( $field ) : array() as $inner ) {
				$out[] = $inner;
			}
		}
		return $out;
	}

	/**
	 * Which group each inner field is in.
	 *
	 * @param array[] $fields Fields of a form.
	 * @return string[] Key of the field => key of its group.
	 */
	public static function owners( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			foreach ( self::fields( $field ) as $inner ) {
				$out[ $inner['key'] ] = $field['key'];
			}
		}
		return $out;
	}

	/**
	 * A document with the fields of its groups beside the others, their texts under the paths they
	 * would have there. A group only names those in it, in one text. For judging, never for saving.
	 *
	 * @param array $doc Document.
	 */
	public static function level( array $doc ): array {
		$groups = array();
		$fields = array();
		foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
			$inside = array_filter( self::fields( $field ), 'is_array' );
			if ( 'repeater' === $field['type'] && ( ! isset( $field['fields'] ) || is_array( $field['fields'] ) ) ) {
				$field['fields'] = implode( ' ', array_column( $inside, 'key' ) );
				$groups[]        = $field['key'];
			}
			$fields[] = $field;
			$fields   = array_merge( $fields, array_values( $inside ) );
		}
		if ( ! $groups ) {
			return $doc;
		}
		$doc['fields'] = $fields;
		$pattern       = '/^field\.(?:' . implode( '|', $groups ) . ')\.fields\.(.+)$/Ds';
		foreach ( isset( $doc['translations'] ) ? (array) $doc['translations'] : array() as $locale => $texts ) {
			$moved = array();
			foreach ( (array) $texts as $path => $text ) {
				$moved[ (string) preg_replace( $pattern, 'field.$1', (string) $path ) ] = $text;
			}
			$doc['translations'][ $locale ] = $moved;
		}
		return $doc;
	}

	/**
	 * The answers of a message with those of the rows among them.
	 *
	 * @param array $doc  Document.
	 * @param array $data Answers.
	 * @return array[] { field, value }.
	 */
	public static function answers( array $doc, array $data ): array {
		$out = array();
		foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
			$value = isset( $data[ $field['key'] ] ) ? $data[ $field['key'] ] : '';
			if ( 'repeater' !== $field['type'] ) {
				$out[] = array( $field, $value );
				continue;
			}
			foreach ( self::filled( $value ) as $row ) {
				foreach ( self::fields( $field ) as $inner ) {
					// What is sensitive about the group is sensitive about all in it.
					$inner['sensitive'] = ! empty( $inner['sensitive'] ) || ! empty( $field['sensitive'] );
					$out[]              = array( $inner, isset( $row[ $inner['key'] ] ) ? $row[ $inner['key'] ] : '' );
				}
			}
		}
		return $out;
	}

	/**
	 * Every field by the start of the paths of its texts.
	 *
	 * @param array[] $fields Fields of a form.
	 * @return array[] "field.people." or "field.people.fields.name." => field.
	 */
	public static function placed( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			$prefix         = 'field.' . $field['key'] . '.';
			$out[ $prefix ] = $field;
			foreach ( self::fields( $field ) as $inner ) {
				$out[ $prefix . 'fields.' . $inner['key'] . '.' ] = $inner;
			}
		}
		return $out;
	}

	/**
	 * Puts the fields of a document, not clean yet, where they may be: what has no place in a row
	 * comes after the group instead of being lost.
	 *
	 * @param array[] $fields Fields.
	 * @return array[]
	 */
	public static function lift( array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			if ( 'repeater' !== Cleaner::at( $field, 'type' ) ) {
				$out[] = $field;
				continue;
			}
			$inside = array();
			$after  = array();
			foreach ( array_filter( (array) Cleaner::at( $field, 'fields', array() ), 'is_array' ) as $inner ) {
				if ( self::allows( Cleaner::at( $inner, 'type' ) ) && count( $inside ) < self::FIELDS ) {
					$inside[] = $inner;
				} else {
					$after[] = $inner;
				}
			}
			$field['fields'] = $inside;
			$out[]           = $field;
			$out             = array_merge( $out, self::lift( $after ) );
		}
		return $out;
	}

	/**
	 * Takes from an inner field the settings that only make sense once in a form.
	 *
	 * @param array $field Clean field.
	 */
	public static function inner( array $field ): array {
		$field['prefill'] = '';
		foreach ( array( 'total', 'one_of', 'from_user' ) as $setting ) {
			if ( isset( $field[ $setting ] ) ) {
				$field[ $setting ] = false;
			}
		}
		return $field;
	}

	/**
	 * Reads what was posted. Every row is there, the empty ones marked.
	 *
	 * @param mixed  $raw     Posted value, not clean.
	 * @param array  $field   Group, in the language of the visitor.
	 * @param string $lang    Locale.
	 * @param bool   $trusted Whether code sent it.
	 * @return array { rows, ids: the name each row was posted with, confirm and broken: row => key => value, over: too many or too large }.
	 */
	public static function read( $raw, array $field, $lang, $trusted = false ): array {
		$out = array(
			'rows'    => array(),
			'ids'     => array(),
			'confirm' => array(),
			'broken'  => array(),
			'over'    => false,
		);
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		$size = 0;
		foreach ( $raw as $id => $given ) {
			if ( ! is_array( $given ) ) {
				continue;
			}
			$n = count( $out['rows'] );
			if ( $n >= self::MOST + 1 || $size > self::BYTES ) {
				$out['over'] = true;
				break;
			}
			$row = array();
			foreach ( self::fields( $field ) as $inner ) {
				$type = Fields::get( $inner['type'] );
				if ( ! $type || ! $type->is_input() || ! self::allows( $inner['type'] ) ) {
					continue;
				}
				$key = $inner['key'];
				$got = Answers::take( isset( $given[ $key ] ) ? $given[ $key ] : null, $inner, $type, $lang, $trusted );

				$row[ $key ] = $got['value'];
				if ( array_key_exists( 'confirm', $got ) ) {
					$out['confirm'][ $n ][ $key ] = $got['confirm'];
				}
				if ( isset( $got['broken'] ) ) {
					$out['broken'][ $n ][ $key ] = $got['broken'];
				}
			}
			$spare = isset( $given[ self::SENT ] ) && '0' === $given[ self::SENT ];
			if ( empty( $out['broken'][ $n ] ) && self::is_blank( $row, $field, $spare ) ) {
				$row[ self::BLANK ] = true;
			}
			$out['rows'][] = $row;
			// A name that is not a plain number comes from no page of ours.
			$out['ids'][]  = preg_match( '/^\d{1,6}$/D', (string) $id ) ? (int) $id : $n;
			$size         += strlen( (string) wp_json_encode( $row ) );
		}
		$out['over'] = $out['over'] || $size > self::BYTES;
		return $out;
	}

	/**
	 * Whether nobody filled in a row: every answer is empty, or is what the field starts with while
	 * one that is required is missing. In a spare row what the fields start with says nothing.
	 *
	 * @param array $row   Key => canonical value.
	 * @param array $field Group.
	 * @param bool  $spare Whether the page printed it only in case it is needed.
	 */
	public static function is_blank( array $row, array $field, $spare = false ): bool {
		$empty   = true;
		$missing = false;
		foreach ( self::fields( $field ) as $inner ) {
			$type = Fields::get( $inner['type'] );
			$key  = $inner['key'];
			if ( ! $type || ! array_key_exists( $key, $row ) || $type->silent( $inner ) ) {
				continue;
			}
			if ( $type->is_empty( $row[ $key ] ) ) {
				$missing = $missing || ! empty( $inner['required'] );
				continue;
			}
			if ( ! $type->answered( $row[ $key ], $inner ) ) {
				continue;
			}
			$default = isset( $inner['default'] ) ? $inner['default'] : '';
			// A control such as a slider always sends where it stands.
			$start = '' === $default || array() === $default ? $type->parse( null, $inner ) : $type->parse( $default, $inner );
			if ( $start !== $row[ $key ] ) {
				return false;
			}
			$empty = false;
		}
		return $empty || $missing || $spare;
	}

	/**
	 * The rows that somebody filled in.
	 *
	 * @param mixed $rows Value of a group.
	 * @return array[] In order.
	 */
	public static function filled( $rows ): array {
		return array_values(
			array_filter(
				is_array( $rows ) ? $rows : array(),
				static function ( $row ) {
					return is_array( $row ) && empty( $row[ self::BLANK ] );
				}
			)
		);
	}

	/**
	 * Rows to try a rule or a formula with, when only their number is known.
	 *
	 * @param mixed $count How many.
	 * @return array[]
	 */
	public static function sample( $count ): array {
		$count = is_numeric( $count ) ? (int) min( self::MOST, max( 0, (float) $count ) ) : 0;
		return $count ? array_fill( 0, $count, array() ) : array();
	}

	/**
	 * How many rows count.
	 *
	 * @param mixed $rows Value of a group.
	 */
	public static function count( $rows ): int {
		return count( self::filled( $rows ) );
	}

	/**
	 * Fewest and most rows.
	 *
	 * @param array $field    Group.
	 * @param mixed $asked    Answer of the field that gives the number, when one does.
	 * @param bool  $required Whether at least one is needed.
	 * @return int[] { fewest, most }.
	 */
	public static function bounds( array $field, $asked = null, $required = false ): array {
		$type  = Fields::get( 'repeater' );
		$most  = (int) $type->number_setting( $field, 'max_rows', 0 );
		$most  = $most > 0 ? min( self::MOST, $most ) : self::MOST;
		$least = $required ? 1 : 0;
		if ( ! empty( $field['rows_from'] ) ) {
			$wanted = is_scalar( $asked ) && is_numeric( $asked ) ? (int) min( $most, max( 0, floor( (float) $asked ) ) ) : 0;
			return array( max( $least, $wanted ), max( $least, $wanted ) );
		}
		return array( min( $most, max( $least, (int) $type->number_setting( $field, 'min_rows', 0 ) ) ), $most );
	}

	/**
	 * Rows printed when the page opens.
	 *
	 * @param array $field Group.
	 */
	public static function start( array $field ): int {
		if ( ! empty( $field['rows_from'] ) ) {
			return 0;
		}
		list( $least, $most ) = self::bounds( $field );
		return min( $most, max( $least, (int) Fields::get( 'repeater' )->number_setting( $field, 'start_rows', 1 ) ) );
	}

	/**
	 * Drops the empty rows that are not needed. Those that stay show what is missing.
	 *
	 * @param array $read  As read() gives it.
	 * @param int   $least Fewest rows.
	 * @return array The same, shorter.
	 */
	public static function settle( array $read, $least ): array {
		$spare = max( 0, $least - self::count( $read['rows'] ) );
		$keep  = array();
		foreach ( $read['rows'] as $n => $row ) {
			if ( empty( $row[ self::BLANK ] ) || $spare-- > 0 ) {
				$keep[] = $n;
			}
		}
		$out = $read;
		foreach ( array( 'rows', 'ids', 'confirm', 'broken' ) as $part ) {
			$out[ $part ] = array();
			foreach ( $keep as $place => $n ) {
				if ( isset( $read[ $part ][ $n ] ) ) {
					$out[ $part ][ $place ] = $read[ $part ][ $n ];
				}
			}
		}
		return $out;
	}
}
