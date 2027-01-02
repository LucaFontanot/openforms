<?php
/**
 * Conditions. The script in the browser follows the same rules: tests/vectors/logic.json
 * holds them to it.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Logic.
 */
class Logic {

	const OPERATORS = array( 'is', 'not', 'contains', 'not_contains', 'starts', 'ends', 'gt', 'gte', 'lt', 'lte', 'empty', 'filled', 'in', 'not_in' );

	const ROUNDS = 10;

	const DECIMAL = '/^-?[0-9]+(\.[0-9]+)?$/D';

	/** Types whose stored answer is a plain number, padded to the decimals of the field: "1000.00" is 1000. */
	const NUMERIC = array( 'number', 'currency', 'slider', 'rating', 'scale', 'quantity', 'product', 'calculation' );

	/** Types that hold no answer. The script has the same list. */
	const NO_ANSWER = array( 'page', 'section', 'html', 'heading', 'paragraph', 'alert', 'image', 'video', 'map', 'divider', 'spacer', 'button' );

	/**
	 * What every field is like with these answers.
	 *
	 * A field is visible when its page and section are, all its "show" conditions are true and
	 * no "hide" condition is. A hidden field has the value "" and is neither required nor
	 * disabled by inheritance only. A disabled field keeps its value and is not required.
	 * In the rules of a field, that field has the value that was sent: otherwise a "set" that
	 * tests it would undo itself at every round.
	 *
	 * @param array $doc    Document.
	 * @param array $values Key => canonical value.
	 * @return array Key => visible, required, disabled, value, options, reasons.
	 */
	public static function state( array $doc, array $values ): array {
		$fields  = isset( $doc['fields'] ) ? array_values( (array) $doc['fields'] ) : array();
		$numeric = self::numeric( $fields );
		$state   = self::settle( $fields, self::parents( $fields ), $values, array(), array(), $numeric );
		foreach ( $fields as $field ) {
			$rows = Repeater\Rows::fields( $field );
			if ( $rows ) {
				$state[ $field['key'] ]['rows'] = self::rows( $rows, $state, $field['key'], $values, $numeric );
			}
		}
		return $state;
	}

	/**
	 * The fields in each row of a group. Their rules see the answers of the form and those of their
	 * own row; the form sees the number of rows, never what is in one.
	 *
	 * @param array  $fields  Fields of the group.
	 * @param array  $state   State of the form.
	 * @param string $key     Key of the group.
	 * @param array  $values  Answers as given.
	 * @param array  $numeric Keys compared as numbers.
	 * @return array[] For each row, key => state.
	 */
	private static function rows( array $fields, array $state, $key, array $values, array $numeric ) {
		$out  = array();
		$seen = array();
		foreach ( $state as $name => $one ) {
			$seen[ $name ] = $one['value'];
		}
		// A row is as visible as its group.
		$above   = array( '_group' => $state[ $key ] );
		$parents = array_fill( 0, count( $fields ), array( '_group' ) );
		$numeric = self::numeric( $fields ) + $numeric;
		foreach ( isset( $values[ $key ] ) && is_array( $values[ $key ] ) ? $values[ $key ] : array() as $n => $row ) {
			$out[ $n ] = array_diff_key( self::settle( $fields, $parents, (array) $row, $seen, $above, $numeric ), $above );
		}
		return $out;
	}

	/**
	 * Settles fields against each other.
	 *
	 * @param array $fields  Fields.
	 * @param array $parents For each, the keys above it.
	 * @param array $values  Their values.
	 * @param array $current Other values that rules see.
	 * @param array $state   States of what is above them and is settled already.
	 * @param array $numeric Keys compared as numbers.
	 * @return array Key => state.
	 */
	private static function settle( array $fields, array $parents, array $values, array $current, array $state, array $numeric ) {
		foreach ( $fields as $field ) {
			$key             = $field['key'];
			$current[ $key ] = isset( $values[ $key ] ) ? $values[ $key ] : '';
			$state[ $key ]   = array(
				'visible'  => true,
				'required' => false,
				'disabled' => false,
				'value'    => $current[ $key ],
				'options'  => null,
				'reasons'  => array(),
			);
		}

		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$changed = false;
			foreach ( $fields as $i => $field ) {
				$key  = $field['key'];
				$next = self::field( $field, $parents[ $i ], $state, $current, isset( $values[ $key ] ) ? $values[ $key ] : '', $numeric );
				foreach ( array( 'visible', 'required', 'disabled', 'value', 'options' ) as $name ) {
					$changed = $changed || $next[ $name ] !== $state[ $key ][ $name ];
				}
				$state[ $key ]   = $next;
				$current[ $key ] = $next['value'];
			}
			if ( ! $changed ) {
				break;
			}
		}
		return $state;
	}

	/**
	 * Whether a group of conditions is true. No group and an empty group are true.
	 *
	 * @param array|null $group  Group.
	 * @param array      $values Key => value. A key that is missing makes its rules false.
	 * @param array      $fields Fields of the form: without them every answer is compared as text.
	 * @return bool
	 */
	public static function test( $group, array $values, array $fields = array() ): bool {
		$trace = array();
		return self::evaluate( $group, $values, $trace, self::numeric( $fields ) );
	}

	/**
	 * The keys whose answers rules compare as numbers.
	 *
	 * @param array $fields Fields.
	 * @return array Key => true, or "rows" for a group, which is compared by the number of its rows.
	 */
	public static function numeric( array $fields ) {
		$numeric = array();
		foreach ( $fields as $field ) {
			if ( isset( $field['key'], $field['type'] ) && in_array( $field['type'], self::NUMERIC, true ) ) {
				$numeric[ $field['key'] ] = true;
			} elseif ( isset( $field['key'], $field['type'] ) && 'repeater' === $field['type'] ) {
				$numeric[ $field['key'] ] = 'rows';
			}
		}
		return $numeric;
	}

	/**
	 * The page and section that hold each field.
	 *
	 * @param array $fields Fields.
	 * @return array[] For each position, the keys above it.
	 */
	public static function parents( array $fields ) {
		$page    = null;
		$section = null;
		$parents = array();
		foreach ( array_values( $fields ) as $i => $field ) {
			$type = isset( $field['type'] ) ? $field['type'] : '';
			if ( 'page' === $type ) {
				$page          = $field['key'];
				$section       = null;
				$parents[ $i ] = array();
				continue;
			}
			if ( 'section' === $type ) {
				$section = null;
			}
			$parents[ $i ] = array_values( array_filter( array( $page, $section ), 'is_string' ) );
			if ( 'section' === $type ) {
				$section = $field['key'];
			}
		}
		return $parents;
	}

	/**
	 * One field, one round.
	 *
	 * @param array $field   Field.
	 * @param array $parents Keys of its page and section.
	 * @param array $state   State so far.
	 * @param array $current Values as rules see them.
	 * @param mixed $sent    Value that was given.
	 * @param array $numeric Keys compared as numbers.
	 * @return array
	 */
	private static function field( array $field, array $parents, array $state, array $current, $sent, array $numeric ) {
		$type     = isset( $field['type'] ) ? $field['type'] : '';
		$input    = ! in_array( $type, self::NO_ANSWER, true );
		$visible  = true;
		$disabled = false;
		$required = ! empty( $field['required'] );
		$value    = $sent;
		$reasons  = array();

		$current[ $field['key'] ] = $sent;
		foreach ( $parents as $parent ) {
			$visible  = $visible && $state[ $parent ]['visible'];
			$disabled = $disabled || $state[ $parent ]['disabled'];
		}
		foreach ( isset( $field['logic'] ) ? (array) $field['logic'] : array() as $item ) {
			$trace     = array();
			$result    = self::evaluate( isset( $item['when'] ) ? $item['when'] : null, $current, $trace, $numeric );
			$reasons[] = array(
				'action' => $item['action'],
				'result' => $result,
				'rules'  => $trace,
			);
			if ( 'show' === $item['action'] ) {
				$visible = $visible && $result;
			} elseif ( 'hide' === $item['action'] ) {
				$visible = $visible && ! $result;
			} elseif ( 'require' === $item['action'] ) {
				$required = $required || $result;
			} elseif ( 'disable' === $item['action'] ) {
				$disabled = $disabled || $result;
			} elseif ( 'set' === $item['action'] && $result ) {
				$value = isset( $item['value'] ) ? $item['value'] : '';
			}
		}

		$options = null;
		$list    = isset( $field['options'] ) ? (array) $field['options'] : array();
		if ( array_filter( array_column( $list, 'when' ) ) ) {
			$options = array();
			// Why an option is offered is not told: the tester shows the rules of the field.
			$ignored = array();
			foreach ( $list as $option ) {
				if ( self::evaluate( isset( $option['when'] ) ? $option['when'] : null, $current, $ignored, $numeric ) ) {
					$options[] = (string) $option['value'];
				}
			}
		}
		return array(
			'visible'  => $visible,
			'required' => $input && $visible && ! $disabled && $required,
			'disabled' => $disabled,
			'value'    => $visible && $input ? $value : '',
			'options'  => $options,
			'reasons'  => $reasons,
		);
	}

	/**
	 * Evaluates a group, noting each rule.
	 *
	 * @param mixed $group  Group.
	 * @param array $values Values.
	 * @param array $trace  Rules tested so far.
	 * @return bool
	 */
	private static function evaluate( $group, array $values, array &$trace, array $numeric ) {
		if ( empty( $group['rules'] ) ) {
			return true;
		}
		$results = array();
		// Every rule is read, so that the logic tester can show them all.
		foreach ( $group['rules'] as $rule ) {
			if ( isset( $rule['rules'] ) || isset( $rule['match'] ) ) {
				$results[] = self::evaluate( $rule, $values, $trace, $numeric );
				continue;
			}
			$key    = isset( $rule['field'] ) ? (string) $rule['field'] : '';
			$op     = isset( $rule['op'] ) ? $rule['op'] : 'is';
			$wanted = isset( $rule['value'] ) ? $rule['value'] : '';
			$exists = array_key_exists( $key, $values );
			$actual = $exists ? $values[ $key ] : '';
			$part   = isset( $rule['part'] ) ? (string) $rule['part'] : '';
			if ( '' === $part && isset( $numeric[ $key ] ) && 'rows' === $numeric[ $key ] && is_array( $actual ) ) {
				$count = Repeater\Rows::count( $actual );
				// No rows is an empty answer, and the number 0.
				$actual = 0 === $count && in_array( $op, array( 'empty', 'filled' ), true ) ? '' : (string) $count;
			}
			if ( '' !== $part ) {
				$actual = is_array( $actual ) && isset( $actual[ $part ] ) ? $actual[ $part ] : '';
			}
			$result    = $exists && self::compare( $op, $actual, $wanted, '' === $part && isset( $numeric[ $key ] ) );
			$results[] = $result;
			$trace[]   = array(
				'field'  => $key,
				'op'     => $op,
				'value'  => $wanted,
				'actual' => $actual,
				'result' => $result,
			);
		}
		$any = isset( $group['match'] ) && 'any' === $group['match'];
		return $any ? in_array( true, $results, true ) : ! in_array( false, $results, true );
	}

	/**
	 * Applies an operator.
	 *
	 * @param string $op     Operator.
	 * @param mixed  $actual Value of the field: text, list or parts.
	 * @param mixed  $wanted Value of the rule.
	 * @param bool   $numeric Whether the answer is a plain number: equality and order are by value.
	 * @return bool
	 */
	private static function compare( $op, $actual, $wanted, $numeric ) {
		$list  = is_array( $actual );
		$items = array();
		foreach ( $list ? $actual : array( $actual ) as $item ) {
			// A row of a table may hold several answers.
			$items = array_merge( $items, is_array( $item ) ? array_values( $item ) : array( $item ) );
		}
		$items = array_map( array( __CLASS__, 'text' ), $items );
		if ( $numeric ) {
			// Parts of the text are looked for in "1000", not in "1000.00": the script has no padding.
			$items = array_map( array( __CLASS__, 'plain' ), $items );
		}
		if ( 'empty' === $op || 'filled' === $op ) {
			return ( 'empty' === $op ) === ( array() === array_filter( $items, 'strlen' ) );
		}
		if ( 'in' === $op || 'not_in' === $op ) {
			$all   = array_map( array( __CLASS__, 'text' ), (array) $wanted );
			$found = $numeric
				? array() !== array_intersect( array_map( array( __CLASS__, 'key' ), $items ), array_map( array( __CLASS__, 'key' ), $all ) )
				: array() !== array_intersect( $items, $all );
			return ( 'in' === $op ) === $found;
		}
		$wanted = self::text( is_array( $wanted ) ? reset( $wanted ) : $wanted );
		if ( 'is' === $op || 'not' === $op ) {
			$found = $numeric
				? in_array( self::key( $wanted ), array_map( array( __CLASS__, 'key' ), $items ), true )
				: in_array( $wanted, $items, true );
			return ( 'is' === $op ) === $found;
		}
		if ( 'contains' === $op || 'not_contains' === $op ) {
			$found = $list ? in_array( $wanted, $items, true ) : ( '' === $wanted || false !== strpos( $items[0], $wanted ) );
			return ( 'contains' === $op ) === $found;
		}
		if ( 'starts' === $op || 'ends' === $op ) {
			foreach ( $items as $item ) {
				$piece = 'starts' === $op ? substr( $item, 0, strlen( $wanted ) ) : substr( $item, max( 0, strlen( $item ) - strlen( $wanted ) ) );
				if ( '' === $wanted || $piece === $wanted ) {
					return true;
				}
			}
			return false;
		}
		$order = $list ? null : self::order( $items[0], $wanted, $numeric );
		if ( null === $order ) {
			return false;
		}
		if ( 'gt' === $op ) {
			return $order > 0;
		}
		if ( 'gte' === $op ) {
			return $order >= 0;
		}
		if ( 'lt' === $op ) {
			return $order < 0;
		}
		return 'lte' === $op && $order <= 0;
	}

	/**
	 * A decimal read digit by digit: floats lose 9007199254740993 and may round 0.1.
	 *
	 * @param string $text Text, lower case; "1e3" is a number too.
	 * @return array|null Sign, power of ten of the first digit, significant digits.
	 */
	private static function number( $text ) {
		if ( ! preg_match( '/^([+-]?)([0-9]+)(?:\.([0-9]+))?(?:e([+-]?[0-9]{1,4}))?$/D', $text, $match ) ) {
			return null;
		}
		$fraction = isset( $match[3] ) ? $match[3] : '';
		$digits   = ltrim( $match[2] . $fraction, '0' );
		if ( '' === $digits ) {
			return array( 0, 0, '' );
		}
		$top = strlen( $digits ) - strlen( $fraction ) + ( isset( $match[4] ) ? (int) $match[4] : 0 );
		return array( '-' === $match[1] ? -1 : 1, $top, rtrim( $digits, '0' ) );
	}

	/**
	 * The same for every writing of a number; other text stays as it is.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function key( $text ) {
		$number = self::number( $text );
		return null === $number ? $text : implode( ':', $number );
	}

	/**
	 * A decimal without the zeros that change nothing, as the script has it before padding.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		if ( ! preg_match( self::DECIMAL, $text ) ) {
			return $text;
		}
		if ( false !== strpos( $text, '.' ) ) {
			$text = rtrim( rtrim( $text, '0' ), '.' );
		}
		$text = (string) preg_replace( '/^(-?)0+(?=[0-9])/', '$1', $text );
		return '-0' === $text ? '0' : $text;
	}

	/**
	 * Which of two values comes first, when both are numbers, dates or times.
	 *
	 * @param string $a       First, lower case.
	 * @param string $b       Second, lower case.
	 * @param bool   $numeric Whether the first is the answer of a number field.
	 * @return int|null Null when they cannot be compared.
	 */
	private static function order( $a, $b, $numeric ) {
		if ( $numeric || ( preg_match( self::DECIMAL, $a ) && preg_match( self::DECIMAL, $b ) ) ) {
			$x = self::number( $a );
			$y = self::number( $b );
			if ( null === $x || null === $y ) {
				return null;
			}
			if ( $x[0] !== $y[0] || 0 === $x[0] ) {
				return $x[0] <=> $y[0];
			}
			$size = $x[1] <=> $y[1];
			return $x[0] * ( 0 !== $size ? $size : strcmp( $x[2], $y[2] ) <=> 0 );
		}
		$shapes = array(
			'/^\d{4}-\d{2}-\d{2}$/D',
			'/^\d{2}:\d{2}(:\d{2})?$/D',
			'/^\d{4}-\d{2}-\d{2}[t ]\d{2}:\d{2}(:\d{2})?$/D',
		);
		foreach ( $shapes as $shape ) {
			if ( preg_match( $shape, $a ) && preg_match( $shape, $b ) ) {
				return strcmp( str_replace( ' ', 't', $a ), str_replace( ' ', 't', $b ) ) <=> 0;
			}
		}
		return null;
	}

	/**
	 * A value as compared: text without outer spaces, in lower case.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		// The same characters that String.trim() removes in the browser.
		$value = (string) preg_replace( '/^[\s\x{FEFF}\x{A0}]+|[\s\x{FEFF}\x{A0}]+$/u', '', $value );
		return Letters::lower( $value );
	}
}
