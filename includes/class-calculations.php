<?php
/**
 * Calculations of a form.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Works out the calculation fields, together with the conditions that use them. What a browser
 * sends for them is never read.
 */
class Calculations {

	/** How often results and conditions are settled against each other. As in the script. */
	const ROUNDS = 10;

	/** Types that count as yes or no, with a price of their own when the owner gives one. */
	const SWITCHES = array( 'toggle' );

	/**
	 * The answers with the calculations in them, and the state of every field.
	 *
	 * @param array $doc    Document.
	 * @param array $values Key => canonical value.
	 * @return array { values, states as Logic::state() gives them }.
	 */
	public static function resolve( array $doc, array $values ) {
		$states = Logic::state( $doc, $values );
		$order  = self::order( $doc )['order'];
		if ( ! $order ) {
			return array( $values, $states );
		}
		$fields = array_column( $doc['fields'], null, 'key' );
		$shapes = array_map( array( self::class, 'shape' ), $fields );
		$today  = self::today();
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$seen = array();
			foreach ( $states as $key => $state ) {
				$seen[ $key ] = $state['visible'] && ! $state['disabled'] ? $state['value'] : '';
			}
			$found = self::work_out( $order, $fields, $shapes, $seen, $today );
			$before = $values;
			$values = array_merge( $values, $found );
			if ( $before === $values ) {
				break;
			}
			$states = Logic::state( $doc, $values );
		}
		return array( $values, $states );
	}

	/** Every calculation once, each seeing those before it. */
	private static function work_out( array $order, array $fields, array $shapes, array $seen, $today ) {
		$out = array();
		foreach ( $order as $key ) {
			$read = Formula_Parser::read( $fields[ $key ]['formula'] );
			$text = '';
			if ( $read['tree'] ) {
				$text = Formula::result(
					$read['tree'],
					static function ( $name, $part ) use ( $shapes, &$seen ) {
						return isset( $shapes[ $name ] ) ? self::operand( $shapes[ $name ], isset( $seen[ $name ] ) ? $seen[ $name ] : '', $part ) : Formula::NOTHING;
					},
					$today,
					self::decimals( $fields[ $key ] )
				);
			}
			$out[ $key ]  = $text;
			$seen[ $key ] = $text;
		}
		return $out;
	}

	/** The day of the site, which decides what "today" is. */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/** Decimal places of a calculation. */
	public static function decimals( array $field ) {
		$decimals = isset( $field['decimals'] ) ? Cleaner::whole( $field['decimals'] ) : 2;
		return null === $decimals ? 2 : min( 6, $decimals );
	}

	/**
	 * The calculation fields so that each comes after those it uses.
	 *
	 * @param array $doc Document.
	 * @return array { order: keys, circular: keys that use each other }.
	 */
	public static function order( array $doc ) {
		$uses = array();
		foreach ( isset( $doc['fields'] ) ? $doc['fields'] : array() as $field ) {
			if ( 'calculation' === $field['type'] ) {
				$uses[ $field['key'] ] = self::reads( $field );
			}
		}
		$order = array();
		do {
			$before = count( $order );
			foreach ( $uses as $key => $names ) {
				if ( ! array_intersect( $names, array_keys( $uses ) ) ) {
					$order[] = (string) $key;
					unset( $uses[ $key ] );
				}
			}
		} while ( $uses && count( $order ) > $before );
		$circular = array_map( 'strval', array_keys( $uses ) );
		return array(
			// Those that go round in circles have no result.
			'order'    => $order,
			'circular' => $circular,
		);
	}

	/**
	 * The fields a calculation reads.
	 *
	 * @param array $field Field.
	 * @return string[] Keys.
	 */
	public static function reads( array $field ) {
		if ( 'calculation' !== $field['type'] || empty( $field['formula'] ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'strval', preg_replace( '/\..*$/', '', Formula_Parser::read( $field['formula'] )['refs'] ) ) ) );
	}

	/**
	 * What a field brings into a formula: { type, amounts: answer => number, price }.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public static function shape( array $field ) {
		$shape   = array( 'type' => $field['type'] );
		$options = isset( $field['options'] ) ? $field['options'] : array();
		if ( 'product' === $field['type'] ) {
			$shape['price'] = isset( $field['price'] ) && preg_match( Logic::DECIMAL, (string) $field['price'] ) ? (string) $field['price'] : '0';
		} elseif ( in_array( $field['type'], self::SWITCHES, true ) ) {
			if ( isset( $field['amount'] ) && preg_match( Logic::DECIMAL, (string) $field['amount'] ) ) {
				$shape['amounts'] = array( '1' => (float) $field['amount'] );
			}
		} elseif ( array_filter( array_column( $options, 'amount' ), 'strlen' ) ) {
			// Once one choice has a number, those without one count nothing.
			foreach ( $options as $option ) {
				$shape['amounts'][ (string) $option['value'] ] = isset( $option['amount'] ) ? (float) $option['amount'] : 0.0;
			}
		}
		return $shape;
	}

	/**
	 * An answer as a value of a formula.
	 *
	 * @param array  $shape See shape().
	 * @param mixed  $value Canonical value.
	 * @param string $part  Part of a composed value, "quantity" or "price" of a product.
	 * @return array
	 */
	public static function operand( array $shape, $value, $part ) {
		if ( 'product' === $shape['type'] ) {
			$count = is_scalar( $value ) && preg_match( Logic::DECIMAL, (string) $value ) ? (float) $value : 0.0;
			$price = (float) $shape['price'];
			$n     = 'price' === $part ? $price : ( 'quantity' === $part ? $count : $count * $price );
			return 0.0 !== $count || 'price' === $part ? Formula::answer( array( (string) ( 'price' === $part ? $shape['price'] : $value ) ), array( $n ) ) : Formula::NOTHING;
		}
		if ( '' !== $part ) {
			$value = is_array( $value ) && isset( $value[ $part ] ) ? $value[ $part ] : '';
		}
		$texts   = array();
		$numbers = array();
		$given   = (array) $value;
		array_walk_recursive(
			$given,
			static function ( $item ) use ( $shape, &$texts, &$numbers ) {
				if ( is_bool( $item ) || ! is_scalar( $item ) || '' === (string) $item ) {
					return;
				}
				$item      = (string) $item;
				$texts[]   = $item;
				$numbers[] = isset( $shape['amounts'][ $item ] ) ? (float) $shape['amounts'][ $item ] : ( preg_match( Logic::DECIMAL, $item ) ? (float) $item : 0.0 );
			}
		);
		return Formula::answer( $texts, $numbers );
	}

	/**
	 * What the script needs to show the results as they change; null without calculations.
	 *
	 * @param array  $doc  Document in the language of the page.
	 * @param string $lang Locale.
	 * @return array|null
	 */
	public static function page_data( array $doc, $lang ) {
		$found = self::order( $doc );
		$keys  = array_merge( $found['order'], $found['circular'] );
		if ( ! $keys ) {
			return null;
		}
		$fields = array_column( $doc['fields'], null, 'key' );
		$list   = array();
		$used   = array();
		foreach ( $keys as $key ) {
			$field  = $fields[ $key ];
			$list[] = array(
				'key'      => $key,
				'tree'     => in_array( $key, $found['circular'], true ) ? null : Formula_Parser::read( $field['formula'] )['tree'],
				'decimals' => self::decimals( $field ),
				'pattern'  => Fields\Calculation::pattern( $field, $lang ),
				'silent'   => ! empty( $field['hide'] ),
			);
			foreach ( array_intersect( self::reads( $field ), array_keys( $fields ) ) as $name ) {
				$used[ $name ] = self::shape( $fields[ $name ] );
				if ( isset( $used[ $name ]['amounts'] ) ) {
					$used[ $name ]['amounts'] = (object) $used[ $name ]['amounts'];
				}
			}
		}
		return array(
			'list'   => $list,
			'fields' => (object) $used,
		);
	}

	/**
	 * New results after somebody changed answers of a stored entry. Only calculations that use a
	 * changed answer move: an age stays what it was on the day the form was sent.
	 *
	 * @param array $doc     Document.
	 * @param array $data    Stored answers.
	 * @param array $changed Key => new value.
	 * @return array Key => result.
	 */
	public static function again( array $doc, array $data, array $changed ) {
		$moved = array_filter(
			$changed,
			static function ( $value, $key ) use ( $data ) {
				return ! array_key_exists( $key, $data ) || $data[ $key ] !== $value;
			},
			ARRAY_FILTER_USE_BOTH
		);
		$out   = array();
		if ( ! $moved ) {
			return $out;
		}
		$fields = array_column( $doc['fields'], null, 'key' );
		$found  = self::resolve( $doc, Entries::values( $doc, array_merge( $data, $changed ) ) )[0];
		foreach ( self::order( $doc )['order'] as $key ) {
			if ( isset( $data[ $key ], $found[ $key ] ) && array_intersect( self::reads( $fields[ $key ] ), array_keys( $moved ) ) && $found[ $key ] !== $data[ $key ] ) {
				$out[ $key ]   = $found[ $key ];
				$moved[ $key ] = $found[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Corrections of a stored message, without the numbers that only the site gives: a progressive
	 * number stays as it is for ever, and what was calculated is calculated again.
	 *
	 * @param array $doc    Document of the message.
	 * @param array $data   Its answers.
	 * @param array $values New answers by key.
	 * @return array Those to write.
	 */
	public static function kept( array $doc, array $data, array $values ): array {
		foreach ( $doc['fields'] as $field ) {
			if ( 'serial' === $field['type'] || 'calculation' === $field['type'] ) {
				unset( $values[ $field['key'] ] );
			}
		}
		return $values + self::again( $doc, $data, $values );
	}

	/** Add hooks. */
	public static function init() {
		add_action( 'openforms_form_deleted', array( self::class, 'forget_form' ) );
		Rest_Calculations::init();
	}

	/** The counts of a form go with it. */
	public static function forget_form( $form_id ) {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'opf_serial_' . (int) $form_id . '_' ) . '%' ) ); // phpcs:ignore WordPress.DB
		array_map( 'delete_option', $names );
	}

	/**
	 * The progressive numbers of a message that is about to be saved.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Document.
	 * @param array $data    Answers: a field that is not in them was not shown and takes no number.
	 * @return array Key => number.
	 */
	public static function numbers( $form_id, array $doc, array $data ): array {
		$out = array();
		foreach ( $doc['fields'] as $field ) {
			if ( 'serial' === $field['type'] && array_key_exists( $field['key'], $data ) ) {
				try {
					$out[ $field['key'] ] = Fields::get( 'serial' )->next( $form_id, $field );
				} catch ( \Throwable $e ) {
					// A message without its number is worth more than none.
					Submission::log( $e );
				}
			}
		}
		return $out;
	}

	/**
	 * What is to be paid: every product, every chosen option or switch with a price.
	 *
	 * @param array $doc    Document, in the language the labels are wanted in.
	 * @param array $values Answers as stored: only fields that were shown.
	 * @return array { items: { key, label, quantity, price, amount }[], total, currency }, numbers as decimals.
	 */
	public static function totals( array $doc, array $values ) {
		$items    = array();
		$currency = '';
		$total    = null;
		$times    = array();
		foreach ( $doc['fields'] as $field ) {
			if ( 'quantity' === $field['type'] && ! empty( $field['product_field'] ) && isset( $values[ $field['key'] ] ) ) {
				$times[ $field['product_field'] ] = (float) $values[ $field['key'] ];
			}
		}
		$currency = self::currency( $doc );
		$places   = Money::decimals( $currency );
		$add      = static function ( $key, $label, $quantity, $price ) use ( &$items, $places ) {
			if ( $quantity > 0 && 0.0 !== (float) $price ) {
				$items[] = array(
					'key'      => $key,
					'label'    => $label,
					'quantity' => Formula::decimal( $quantity, 6, true ),
					'price'    => Formula::decimal( $price, $places ),
					'amount'   => Formula::decimal( $quantity * $price, $places ),
				);
			}
		};
		foreach ( $doc['fields'] as $field ) {
			$key   = $field['key'];
			$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
			if ( '' === $value || array() === $value ) {
				continue;
			}
			$label = Merge_Tags::label( '' !== $field['label'] ? $field['label'] : $key );
			$shape = self::shape( $field );
			if ( 'product' === $field['type'] ) {
				$add( $key, $label, (float) $value, (float) $shape['price'] );
			} elseif ( 'calculation' === $field['type'] ) {
				if ( ! empty( $field['total'] ) && preg_match( Logic::DECIMAL, (string) $value ) ) {
					$total = (float) $value;
				}
			} elseif ( isset( $shape['amounts'] ) && 'matrix' !== $field['type'] && 'ranking' !== $field['type'] ) {
				$names = array_column( $field['options'], 'label', 'value' );
				foreach ( (array) $value as $item ) {
					if ( is_scalar( $item ) && isset( $shape['amounts'][ (string) $item ] ) ) {
						$add( $key, isset( $names[ $item ] ) ? $label . ': ' . $names[ $item ] : $label, isset( $times[ $key ] ) ? $times[ $key ] : 1.0, $shape['amounts'][ (string) $item ] );
					}
				}
			}
		}
		if ( null === $total ) {
			$total = array_sum( array_map( 'floatval', array_column( $items, 'amount' ) ) );
		}
		return array(
			'items'    => $items,
			'total'    => Formula::decimal( $total, $places ),
			'currency' => $currency,
		);
	}

	/** The one currency of a form: that of the total, of its first product, or of its first amount. */
	public static function currency( array $doc ) {
		$found = array();
		foreach ( $doc['fields'] as $field ) {
			if ( empty( $field['currency'] ) ) {
				continue;
			}
			if ( 'calculation' === $field['type'] && 'currency' === $field['format'] ) {
				$found[ empty( $field['total'] ) ? 2 : 0 ][] = $field['currency'];
			} elseif ( 'product' === $field['type'] ) {
				$found[1][] = $field['currency'];
			} elseif ( 'currency' === $field['type'] ) {
				$found[3][] = $field['currency'];
			}
		}
		ksort( $found );
		return $found ? Money::code( reset( $found )[0] ) : 'EUR';
	}

	/**
	 * What is wrong with the calculations of a form.
	 *
	 * @param array $doc Clean document.
	 * @return array[] As Form_Check::issues().
	 */
	public static function issues( array $doc ) {
		$fields = array_column( $doc['fields'], null, 'key' );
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
				$add( 'error', 'bad_formula', sprintf( __( 'The calculation "%1$s": %2$s', 'openforms' ), $named[ $key ], Formula_Parser::message( $read['error'] ) ), $key );
			}
			foreach ( self::reads( $field ) as $name ) {
				$type = isset( $fields[ $name ] ) ? Fields::get( $fields[ $name ]['type'] ) : null;
				if ( ! isset( $fields[ $name ] ) ) {
					/* translators: 1: field label, 2: field label. */
					$add( 'error', 'missing_field', sprintf( __( 'The calculation "%1$s" uses the field "%2$s", which does not exist.', 'openforms' ), $named[ $key ], isset( $named[ $name ] ) ? $named[ $name ] : $name ), $key );
				} elseif ( $type && ( ! $type->is_input() || 'password' === $type->type() ) ) {
					/* translators: 1: field label, 2: field label. */
					$add( 'error', 'bad_formula', sprintf( __( 'The calculation "%1$s" uses "%2$s", which has no answer to calculate with.', 'openforms' ), $named[ $key ], isset( $named[ $name ] ) ? $named[ $name ] : $name ), $key );
				}
				if ( isset( $fields[ $name ] ) && ! empty( $fields[ $name ]['sensitive'] ) && empty( $field['sensitive'] ) ) {
					/* translators: 1: field label, 2: field label. */
					$add( 'warning', 'reads_sensitive', sprintf( __( 'The calculation "%1$s" uses "%2$s", which is sensitive: its result tells something about the answer. Mark it as sensitive too.', 'openforms' ), $named[ $key ], isset( $named[ $name ] ) ? $named[ $name ] : $name ), $key );
				}
			}
		}
		foreach ( self::order( $doc )['circular'] as $key ) {
			// Others only wait for one that goes round in circles.
			$reached = array();
			$next    = self::reads( $fields[ $key ] );
			while ( $next ) {
				$reached = array_merge( $reached, $next );
				$next    = array_diff( array_merge( array(), ...array_map( static function ( $name ) use ( $fields ) {
					return isset( $fields[ $name ] ) ? self::reads( $fields[ $name ] ) : array();
				}, array_values( $next ) ) ), $reached );
			}
			if ( ! in_array( (string) $key, $reached, true ) ) {
				continue;
			}
			/* translators: %s: field label. */
			$add( 'error', 'circular_formula', sprintf( __( 'The calculation "%s" depends on its own result.', 'openforms' ), $named[ $key ] ), $key );
		}
		foreach ( $fields as $key => $field ) {
			if ( 'product' === $field['type'] && $field['currency'] !== self::currency( $doc ) ) {
				/* translators: 1: field label, 2: currency code, 3: currency code. */
				$add( 'error', 'mixed_currencies', sprintf( __( 'The product "%1$s" is in %2$s, but the form counts in %3$s. Use one currency.', 'openforms' ), $named[ $key ], $field['currency'], self::currency( $doc ) ), $key );
			}
		}
		$marked = array_filter(
			$fields,
			static function ( $field ) {
				return 'calculation' === $field['type'] && ! empty( $field['total'] );
			}
		);
		if ( count( $marked ) > 1 ) {
			$add( 'error', 'two_totals', __( 'Only one calculation can be the total to pay.', 'openforms' ), (string) array_keys( $marked )[1] );
		}
		return $out;
	}
}
