<?php
/**
 * Reads the formulas of calculations.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * From text to a tree of nested lists. Nothing here runs code: a formula is data. The script in
 * assets/public/calc.js reads the same grammar, and tests/vectors/calc.json holds them together.
 *
 *     or:      and ( "or" and )*
 *     and:     not ( "and" not )*
 *     not:     "not" not | compare
 *     compare: add ( ( = | == | != | <> | < | <= | > | >= ) add )*
 *     add:     mul ( ( + | - ) mul )*
 *     mul:     unary ( ( * | / | % ) unary )*
 *     unary:   ( - | + ) unary | power
 *     power:   value ( ^ unary )?
 *     value:   number | "text" | {field} | {field.part} | name( or, or, … ) | ( or )
 */
class Formula_Parser {

	/** Longest formula, in bytes, and deepest nesting. */
	const LONGEST = 4000;
	const DEEPEST = 40;

	/** Function => fewest and most arguments. */
	const FUNCTIONS = array(
		'if'           => array( 2, 3 ),
		'min'          => array( 1, 50 ),
		'max'          => array( 1, 50 ),
		'sum'          => array( 1, 50 ),
		'avg'          => array( 1, 50 ),
		'count'        => array( 1, 50 ),
		'round'        => array( 1, 2 ),
		'floor'        => array( 1, 1 ),
		'ceil'         => array( 1, 1 ),
		'abs'          => array( 1, 1 ),
		'len'          => array( 1, 1 ),
		'days_between' => array( 2, 2 ),
		'age'          => array( 1, 2 ),
		'today'        => array( 0, 0 ),
		'year'         => array( 1, 1 ),
		'month'        => array( 1, 1 ),
		'day'          => array( 1, 1 ),
		'weekday'      => array( 1, 1 ),
	);

	/** Tokens: kind, value, place. */
	private $tokens = array();
	private $at     = 0;
	private $depth  = 0;
	private $refs   = array();

	/**
	 * Reads a formula.
	 *
	 * @param string $text Formula.
	 * @return array { tree: list or null, refs: "key" or "key.part" as keys, error: null or { code, at, what } }.
	 */
	public static function read( $text ) {
		static $known = array();
		$text = (string) $text;
		if ( ! isset( $known[ $text ] ) ) {
			$known = array_slice( $known, -50, null, true );
			$self  = new self();
			try {
				$known[ $text ] = array(
					'tree'  => $self->all( $text ),
					'refs'  => array_keys( $self->refs ),
					'error' => null,
				);
			} catch ( Formula_Error $e ) {
				$known[ $text ] = array(
					'tree'  => null,
					'refs'  => array_keys( $self->refs ),
					'error' => $e->details,
				);
			}
		}
		return $known[ $text ];
	}

	private function fail( $code, $at, $what = '' ) {
		$error          = new Formula_Error( $code );
		$error->details = compact( 'code', 'at', 'what' );
		throw $error;
	}

	private function all( $text ) {
		if ( strlen( $text ) > self::LONGEST ) {
			$this->fail( 'long', 0 );
		}
		$this->split( $text );
		if ( 'end' === $this->tokens[0][0] ) {
			$this->fail( 'empty', 0 );
		}
		$tree = $this->either();
		if ( 'end' !== $this->now() ) {
			$this->unexpected();
		}
		return $tree;
	}

	private function split( $text ) {
		$at     = 0;
		$length = strlen( $text );
		$shapes = array(
			'space'  => '/\G(?:\s|\x{A0})+/u',
			'number' => '/\G(?:\d{1,15}(?:\.\d{1,10})?|\.\d{1,10})(?![\d.])/',
			'ref'    => '/\G\{\s*([a-z][a-z0-9_]{0,39}(?:\.[a-z0-9_]{1,40})?)\s*\}/',
			'text'   => '/\G(?:"([^"]*)"|\'([^\']*)\')/',
			'name'   => '/\G[a-z_][a-z0-9_]*/i',
			'sign'   => '/\G(?:<=|>=|<>|!=|==|[-+*\/%^()<>=,;])/',
		);
		while ( $at < $length ) {
			foreach ( $shapes as $kind => $shape ) {
				if ( ! preg_match( $shape, $text, $found, 0, $at ) ) {
					continue;
				}
				$value = $found[0];
				if ( 'ref' === $kind ) {
					$value                = $found[1];
					$this->refs[ $value ] = true;
				} elseif ( 'text' === $kind ) {
					$value = substr( $value, 1, -1 );
				} elseif ( 'name' === $kind ) {
					$value = strtolower( $value );
				}
				if ( 'space' !== $kind ) {
					$this->tokens[] = array( $kind, $value, $at );
				}
				$at += strlen( $found[0] );
				continue 2;
			}
			$char = preg_match( '/\G./us', $text, $found, 0, $at ) ? $found[0] : '?';
			$this->fail( '{' === $char ? 'brace' : ( '"' === $char || "'" === $char ? 'quote' : 'char' ), $at, $char );
		}
		$this->tokens[] = array( 'end', '', $length );
	}

	private function now() {
		return $this->tokens[ $this->at ][0];
	}

	/** Takes the present token when it is this sign or word. */
	private function takes( ...$values ) {
		list( $kind, $value ) = $this->tokens[ $this->at ];
		if ( ( 'sign' !== $kind && 'name' !== $kind ) || ! in_array( $value, $values, true ) ) {
			return null;
		}
		++$this->at;
		return $value;
	}

	private function unexpected() {
		list( $kind, $value, $at ) = $this->tokens[ $this->at ];
		$this->fail( 'end' === $kind ? 'end' : ( ',' === $value || ';' === $value ? 'comma' : 'unexpected' ), $at, 'ref' === $kind ? '{' . $value . '}' : $value );
	}

	private function deeper() {
		if ( ++$this->depth > self::DEEPEST ) {
			$this->fail( 'deep', $this->tokens[ $this->at ][2] );
		}
	}

	private function either() {
		$this->deeper();
		$left = $this->both();
		while ( $this->takes( 'or' ) ) {
			$left = array( 'or', $left, $this->both() );
		}
		--$this->depth;
		return $left;
	}

	private function both() {
		$left = $this->negated();
		while ( $this->takes( 'and' ) ) {
			$left = array( 'and', $left, $this->negated() );
		}
		return $left;
	}

	private function negated() {
		if ( ! $this->takes( 'not' ) ) {
			return $this->compared();
		}
		$this->deeper();
		$tree = array( 'not', $this->negated() );
		--$this->depth;
		return $tree;
	}

	private function compared() {
		$same = array(
			'==' => '=',
			'<>' => '!=',
		);
		$left = $this->added();
		for ( $sign = $this->takes( '=', '==', '!=', '<>', '<', '<=', '>', '>=' ); $sign; $sign = $this->takes( '=', '==', '!=', '<>', '<', '<=', '>', '>=' ) ) {
			$left = array( isset( $same[ $sign ] ) ? $same[ $sign ] : $sign, $left, $this->added() );
		}
		return $left;
	}

	private function added() {
		$left = $this->multiplied();
		for ( $sign = $this->takes( '+', '-' ); $sign; $sign = $this->takes( '+', '-' ) ) {
			$left = array( $sign, $left, $this->multiplied() );
		}
		return $left;
	}

	private function multiplied() {
		$left = $this->signed();
		for ( $sign = $this->takes( '*', '/', '%' ); $sign; $sign = $this->takes( '*', '/', '%' ) ) {
			$left = array( $sign, $left, $this->signed() );
		}
		return $left;
	}

	private function signed() {
		$sign = $this->takes( '-', '+' );
		if ( ! $sign ) {
			$base = $this->value();
			return $this->takes( '^' ) ? array( '^', $base, $this->signed_once() ) : $base;
		}
		$this->deeper();
		$tree = $this->signed();
		--$this->depth;
		return '-' === $sign ? array( 'neg', $tree ) : $tree;
	}

	private function signed_once() {
		$this->deeper();
		$tree = $this->signed();
		--$this->depth;
		return $tree;
	}

	private function value() {
		list( $kind, $value, $at ) = $this->tokens[ $this->at ];
		if ( 'number' === $kind ) {
			++$this->at;
			return array( 'num', (float) $value );
		}
		if ( 'text' === $kind ) {
			++$this->at;
			return array( 'text', $value );
		}
		if ( 'ref' === $kind ) {
			++$this->at;
			$parts = explode( '.', $value, 2 );
			return array( 'ref', $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
		}
		if ( $this->takes( '(' ) ) {
			$tree = $this->either();
			$this->close( $at );
			return $tree;
		}
		if ( 'name' === $kind && ! in_array( $value, array( 'and', 'or', 'not' ), true ) ) {
			return $this->call( $value, $at );
		}
		$this->unexpected();
	}

	private function close( $opened ) {
		if ( ! $this->takes( ')' ) ) {
			if ( 'end' === $this->now() ) {
				$this->fail( 'close', $opened );
			}
			$this->unexpected();
		}
	}

	private function call( $name, $at ) {
		if ( ! isset( self::FUNCTIONS[ $name ] ) ) {
			$this->fail( 'function', $at, $name );
		}
		++$this->at;
		$opened = $this->tokens[ $this->at ][2];
		if ( ! $this->takes( '(' ) ) {
			$this->fail( 'open', $at, $name );
		}
		$args = array();
		if ( ! $this->takes( ')' ) ) {
			do {
				$args[] = $this->either();
			} while ( $this->takes( ',', ';' ) );
			$this->close( $opened );
		}
		list( $least, $most ) = self::FUNCTIONS[ $name ];
		if ( count( $args ) < $least || count( $args ) > $most ) {
			$this->fail( 'arguments', $at, $name );
		}
		return array( 'call', $name, $args );
	}

	/**
	 * An error in words.
	 *
	 * @param array $error As read() gives it.
	 * @return string
	 */
	public static function message( array $error ) {
		$what = $error['what'];
		switch ( $error['code'] ) {
			case 'empty':
				return __( 'Write a formula.', 'liberonda-forms' );
			case 'long':
				return __( 'The formula is too long. Split it over two calculations.', 'liberonda-forms' );
			case 'deep':
				return __( 'There are too many brackets inside each other. Split the formula over two calculations.', 'liberonda-forms' );
			case 'brace':
				return __( 'A field is not written well. Pick it from the list, so it reads like {price}.', 'liberonda-forms' );
			case 'quote':
				return __( 'A text is opened with a quotation mark that is never closed.', 'liberonda-forms' );
			case 'comma':
				return __( 'There is a comma where none belongs. Write decimals with a point, like 1.5.', 'liberonda-forms' );
			case 'end':
				return __( 'The formula stops too early: something is missing at the end.', 'liberonda-forms' );
			case 'close':
				return __( 'A bracket is opened and never closed.', 'liberonda-forms' );
			case 'open':
				/* translators: %s: name of a function. */
				return sprintf( __( 'Write brackets after "%s".', 'liberonda-forms' ), $what );
			case 'function':
				/* translators: %s: a word. */
				return sprintf( __( 'There is no function "%s". Texts go between quotation marks, fields between { and }.', 'liberonda-forms' ), $what );
			case 'arguments':
				/* translators: %s: name of a function. */
				return sprintf( __( '"%s" has too few or too many values between its brackets.', 'liberonda-forms' ), $what );
		}
		/* translators: %s: a character or word. */
		return sprintf( __( '"%s" cannot stand where it is.', 'liberonda-forms' ), $what );
	}
}
