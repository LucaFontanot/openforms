<?php
/**
 * Calculations of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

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
		$fields = array_column( Repeater\Rows::flat( $doc['fields'] ), null, 'key' );
		$owners = Repeater\Rows::owners( $doc['fields'] );
		$shapes = array_map( array( self::class, 'shape' ), $fields );
		$today  = self::today();
		for ( $round = 0; $round < self::ROUNDS; $round++ ) {
			$seen = array();
			foreach ( $states as $key => $state ) {
				$seen[ $key ] = $state['visible'] && ! $state['disabled'] ? $state['value'] : '';
				// Of a row only what shows counts, and a row nobody filled in counts nothing.
				foreach ( is_array( $seen[ $key ] ) && isset( $state['rows'] ) ? $state['rows'] : array() as $n => $row ) {
					foreach ( $row as $name => $one ) {
						$seen[ $key ][ $n ][ $name ] = $one['visible'] && ! $one['disabled'] ? $one['value'] : '';
					}
				}
			}
			$before = $values;
			$values = self::work_out( $order, $fields, $owners, $shapes, $seen, $values, $today );
			if ( $before === $values ) {
				break;
			}
			$states = Logic::state( $doc, $values );
		}
		return array( $values, $states );
	}

	/** Every calculation once, each seeing those before it. Gives the answers back with the results in them. */
	private static function work_out( array $order, array $fields, array $owners, array $shapes, array $seen, array $values, $today ) {
		foreach ( $order as $key ) {
			$tree = Formula_Parser::read( $fields[ $key ]['formula'] )['tree'];
			$work = static function ( array $row ) use ( $tree, $shapes, &$seen, $today, $fields, $key ) {
				return ! $tree ? '' : Formula::result(
					$tree,
					static function ( $name, $part ) use ( $shapes, &$seen, $row ) {
						$value = isset( $row[ $name ] ) ? $row[ $name ] : ( isset( $seen[ $name ] ) ? $seen[ $name ] : '' );
						return isset( $shapes[ $name ] ) ? self::operand( $shapes[ $name ], $value, $part ) : Formula::NOTHING;
					},
					$today,
					self::decimals( $fields[ $key ] )
				);
			};
			if ( ! isset( $owners[ $key ] ) ) {
				$seen[ $key ]   = $work( array() );
				$values[ $key ] = $seen[ $key ];
				continue;
			}
			$group = $owners[ $key ];
			foreach ( isset( $values[ $group ] ) && is_array( $values[ $group ] ) ? array_keys( $values[ $group ] ) : array() as $n ) {
				$text = $work( isset( $seen[ $group ][ $n ] ) && is_array( $seen[ $group ] ) ? $seen[ $group ][ $n ] : array() );

				$values[ $group ][ $n ][ $key ] = $text;
				if ( is_array( $seen[ $group ] ) ) {
					$seen[ $group ][ $n ][ $key ] = $text;
				}
			}
		}
		return $values;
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
	 * The calculation fields so that each comes after those it uses, those in the rows of a group
	 * included.
	 *
	 * @param array $doc Document.
	 * @return array { order: keys, circular: keys that use each other }.
	 */
	public static function order( array $doc ) {
		$uses   = array();
		$fields = isset( $doc['fields'] ) ? $doc['fields'] : array();
		$owners = Repeater\Rows::owners( $fields );
		foreach ( Repeater\Rows::flat( $fields ) as $field ) {
			if ( 'calculation' === $field['type'] ) {
				$uses[ $field['key'] ] = self::uses( $field, $owners );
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
	 * What a calculation has to wait for: the fields it reads, and those it reads in the rows of a group.
	 *
	 * @internal
	 */
	public static function uses( array $field, array $owners ) {
		$names = self::reads( $field );
		foreach ( $names ? Formula_Parser::read( $field['formula'] )['refs'] : array() as $ref ) {
			$parts = explode( '.', $ref, 2 );
			if ( isset( $parts[1], $owners[ $parts[1] ] ) && $owners[ $parts[1] ] === $parts[0] ) {
				$names[] = $parts[1];
			}
		}
		return $names;
	}

	/**
	 * What a field brings into a formula: { type, amounts: answer => number, price, fields: key => shape of a group }.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public static function shape( array $field ) {
		$shape = array( 'type' => $field['type'] );
		if ( 'repeater' === $field['type'] ) {
			$shape['fields'] = array();
			foreach ( Repeater\Rows::fields( $field ) as $inner ) {
				$shape['fields'][ $inner['key'] ] = self::shape( $inner );
			}
			return $shape;
		}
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
	 * @param string $part  Part of a composed value, "quantity" or "price" of a product, a field of a group.
	 * @return array
	 */
	public static function operand( array $shape, $value, $part ) {
		if ( 'repeater' === $shape['type'] ) {
			$rows = Repeater\Rows::filled( $value );
			if ( '' === $part ) {
				$count = count( $rows );
				// As a number it is how many rows there are; count() says the same.
				return ( $count ? Formula::answer( array( (string) $count ), array( (float) $count ) ) : Formula::NOTHING ) + array( 'c' => $count );
			}
			$texts   = array();
			$numbers = array();
			foreach ( isset( $shape['fields'][ $part ] ) ? $rows : array() as $row ) {
				$one     = self::operand( (array) $shape['fields'][ $part ], isset( $row[ $part ] ) ? $row[ $part ] : '', '' );
				$texts   = array_merge( $texts, $one['s'] );
				$numbers = array_merge( $numbers, $one['v'] );
			}
			return Formula::answer( $texts, $numbers );
		}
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
		$fields = array_column( Repeater\Rows::flat( $doc['fields'] ), null, 'key' );
		$owners = Repeater\Rows::owners( $doc['fields'] );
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
			) + ( isset( $owners[ $key ] ) ? array( 'row' => $owners[ $key ] ) : array() );
			foreach ( array_intersect( self::reads( $field ), array_keys( $fields ) ) as $name ) {
				$used[ $name ] = self::as_maps( self::shape( $fields[ $name ] ) );
			}
		}
		return array(
			'list'   => $list,
			'fields' => (object) $used,
		);
	}

	/** A shape whose lists by key stay so in JSON, also when they are empty or the keys are numbers. */
	private static function as_maps( array $shape ) {
		if ( isset( $shape['amounts'] ) ) {
			$shape['amounts'] = (object) $shape['amounts'];
		}
		if ( isset( $shape['fields'] ) ) {
			$shape['fields'] = (object) array_map( array( self::class, 'as_maps' ), $shape['fields'] );
		}
		return $shape;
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
		$fields = array_column( Repeater\Rows::flat( $doc['fields'] ), null, 'key' );
		$owners = Repeater\Rows::owners( $doc['fields'] );
		$now    = array_merge( $data, $changed );

		list( $found, $states ) = self::resolve( $doc, Entries::values( $doc, $now ) );
		foreach ( self::order( $doc )['order'] as $key ) {
			if ( isset( $owners[ $key ] ) ) {
				$group = $owners[ $key ];
				if ( isset( $now[ $group ], $found[ $group ] ) && is_array( $now[ $group ] ) && is_array( $found[ $group ] ) ) {
					$moving = (bool) array_intersect( array_diff( self::uses( $fields[ $key ], $owners ), array_keys( $owners, $group, true ) ), array_keys( $moved ) );
					$old    = isset( $data[ $group ] ) && is_array( $data[ $group ] ) ? $data[ $group ] : array();
					$rows   = self::row_results( $key, $now[ $group ], $old, $found[ $group ], $states[ $group ]['rows'], $fields, $moving );
					if ( $rows !== $now[ $group ] ) {
						$now[ $group ] = $rows;
						$out[ $group ] = $rows;
						$moved[ $key ] = true;
					}
					if ( $rows !== $old ) {
						$moved[ $group ] = $rows;
					}
				}
				continue;
			}
			if ( isset( $data[ $key ], $found[ $key ] ) && array_intersect( self::uses( $fields[ $key ], $owners ), array_keys( $moved ) ) && $found[ $key ] !== $data[ $key ] ) {
				$out[ $key ]   = $found[ $key ];
				$moved[ $key ] = $found[ $key ];
			}
		}
		return $out;
	}

	/**
	 * One calculation in the rows of a changed entry. In a row whose answers stayed the same the
	 * result stays too, unless something else it reads has changed.
	 */
	private static function row_results( $key, array $rows, array $old, array $found, array $states, array $fields, $moving ) {
		$answers = static function ( array $row ) use ( $fields ) {
			return array_filter(
				$row,
				static function ( $name ) use ( $fields ) {
					return ! isset( $fields[ $name ] ) || 'calculation' !== $fields[ $name ]['type'];
				},
				ARRAY_FILTER_USE_KEY
			);
		};
		foreach ( $rows as $n => $row ) {
			$had  = isset( $old[ $n ] ) && is_array( $old[ $n ] ) ? $old[ $n ] : array();
			$same = ! $moving && $had && array_key_exists( $key, $had ) && $answers( $had ) === $answers( $row );
			if ( $same ) {
				$rows[ $n ][ $key ] = $had[ $key ];
			} elseif ( isset( $states[ $n ][ $key ], $found[ $n ][ $key ] ) && $states[ $n ][ $key ]['visible'] ) {
				$rows[ $n ][ $key ] = $found[ $n ][ $key ];
			} else {
				unset( $rows[ $n ][ $key ] );
			}
		}
		return $rows;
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
			if ( in_array( $field['type'], array( 'serial', 'calculation', 'payment' ), true ) ) {
				unset( $values[ $field['key'] ] );
			}
		}
		// The rows of a group come back with their results.
		return self::again( $doc, $data, $values ) + $values;
	}

	/** Add hooks. */
	public static function init() {
		add_action( 'liberonda_forms_form_deleted', array( self::class, 'forget_form' ) );
		Rest_Calculations::init();
	}

	/** The counts of a form go with it. */
	public static function forget_form( $form_id ) {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'liberonda_forms_serial_' . (int) $form_id . '_' ) . '%' ) ); // phpcs:ignore WordPress.DB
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
		$total    = null;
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
			if ( 'calculation' === $field['type'] && ! empty( $field['total'] ) && isset( $values[ $field['key'] ] ) && is_scalar( $values[ $field['key'] ] ) && preg_match( Logic::DECIMAL, (string) $values[ $field['key'] ] ) ) {
				$total = (float) $values[ $field['key'] ];
			}
		}
		self::price( $doc['fields'], $values, $add );
		if ( null === $total ) {
			$total = array_sum( array_map( 'floatval', array_column( $items, 'amount' ) ) );
		}
		return array(
			'items'    => $items,
			'total'    => Formula::decimal( $total, $places ),
			'currency' => $currency,
		);
	}

	/** Names every priced answer, in the rows of a group too: "people.2.menu" is that of the second row. */
	private static function price( array $fields, array $values, callable $add, $start = '', $before = '' ) {
		$times = array();
		foreach ( $fields as $field ) {
			if ( 'quantity' === $field['type'] && ! empty( $field['product_field'] ) && isset( $values[ $field['key'] ] ) ) {
				$times[ $field['product_field'] ] = (float) $values[ $field['key'] ];
			}
		}
		foreach ( $fields as $field ) {
			$key   = $field['key'];
			$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
			if ( '' === $value || array() === $value ) {
				continue;
			}
			if ( 'repeater' === $field['type'] ) {
				foreach ( Repeater\Rows::filled( $value ) as $n => $row ) {
					self::price( Repeater\Rows::fields( $field ), $row, $add, $key . '.' . ( $n + 1 ) . '.', Repeater\View::title( $field, $n + 1 ) . ', ' );
				}
				continue;
			}
			$label = $before . Merge_Tags::label( '' !== $field['label'] ? $field['label'] : $key );
			$shape = self::shape( $field );
			if ( 'product' === $field['type'] ) {
				$add( $start . $key, $label, (float) $value, (float) $shape['price'] );
			} elseif ( isset( $shape['amounts'] ) && 'matrix' !== $field['type'] && 'ranking' !== $field['type'] ) {
				$names = array_column( $field['options'], 'label', 'value' );
				foreach ( (array) $value as $item ) {
					if ( is_scalar( $item ) && isset( $shape['amounts'][ (string) $item ] ) ) {
						$add( $start . $key, isset( $names[ $item ] ) ? $label . ': ' . $names[ $item ] : $label, isset( $times[ $key ] ) ? $times[ $key ] : 1.0, $shape['amounts'][ (string) $item ] );
					}
				}
			}
		}
	}

	/** The one currency of a form: that of the total, of its first product, or of its first amount. */
	public static function currency( array $doc ) {
		$found = array();
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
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
		return Calculation_Check::issues( $doc );
	}
}
