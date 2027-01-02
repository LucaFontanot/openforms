<?php
/**
 * The payments the owner looks for.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table, read as it is now.

/**
 * List, totals and details for the panel and for the file.
 *
 * @internal
 */
class Listing {

	/** What may be asked. */
	const ARGS = array( 'form', 'entry', 'state', 'provider', 'mode', 'kind', 'search', 'from', 'to', 'page', 'per_page' );

	/**
	 * A filter that is not understood is an error, never "everything".
	 *
	 * @return \WP_Error|null
	 */
	public static function check( array $args ) {
		foreach ( $args as $name => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$right = in_array( $name, self::ARGS, true ) && is_scalar( $value );
			if ( $right && in_array( $name, array( 'form', 'entry', 'page', 'per_page' ), true ) ) {
				$right = ctype_digit( (string) $value );
			} elseif ( $right && ( 'from' === $name || 'to' === $name ) ) {
				$right = preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/D', (string) $value, $d ) && checkdate( (int) $d[2], (int) $d[3], (int) $d[1] );
			} elseif ( $right && 'state' === $name ) {
				$right = in_array( $value, array_merge( Store::STATES, array( 'arrived', 'open' ) ), true );
			} elseif ( $right && 'mode' === $name ) {
				$right = in_array( $value, array( 'live', 'test', 'all' ), true );
			} elseif ( $right && 'kind' === $name ) {
				$right = in_array( $value, array( 'once', 'subscription', 'renewal', 'double' ), true );
			}
			if ( ! $right ) {
				/* translators: %s: name of a filter. */
				return new \WP_Error( 'liberonda_forms_bad_filter', sprintf( __( 'This filter is not understood: %s.', 'liberonda-forms' ), $name ), array( 'status' => 400 ) );
			}
		}
		return null;
	}

	/** The condition: { SQL with placeholders, values }. */
	public static function where( array $args ) {
		global $wpdb;
		if ( self::check( $args ) ) {
			return array( '1=0', array() );
		}
		$given  = static function ( $name ) use ( $args ) {
			return isset( $args[ $name ] ) && '' !== $args[ $name ] ? (string) $args[ $name ] : '';
		};
		$where  = array( '1=1' );
		$params = array();
		foreach ( array( 'form' => 'form_id = %d', 'entry' => 'entry_id = %d', 'provider' => 'provider = %s', 'kind' => 'kind = %s' ) as $name => $sql ) {
			if ( '' !== $given( $name ) ) {
				$where[]  = $sql;
				$params[] = '%d' === substr( $sql, -2 ) ? (int) $args[ $name ] : $given( $name );
			}
		}
		// Of one entry everything is shown; elsewhere tries stay out until they are asked for.
		if ( 'all' !== $given( 'mode' ) && '' === $given( 'entry' ) ) {
			$where[]  = 'mode = %s';
			$params[] = 'test' === $given( 'mode' ) ? 'test' : 'live';
		}
		if ( '' !== $given( 'state' ) ) {
			$groups  = array(
				'arrived' => Store::DONE,
				'open'    => array( 'waiting', 'failed', 'processing' ),
			);
			$states  = isset( $groups[ $args['state'] ] ) ? $groups[ $args['state'] ] : array( $args['state'] );
			$where[] = 'state IN (' . implode( ',', array_fill( 0, count( $states ), '%s' ) ) . ')';
			$params  = array_merge( $params, $states );
		}
		foreach ( array( 'from' => array( '>=', ' 00:00:00' ), 'to' => array( '<=', ' 23:59:59' ) ) as $name => $edge ) {
			if ( '' !== $given( $name ) ) {
				// Days of the site; the table is in UTC.
				$where[]  = 'created_at ' . $edge[0] . ' %s';
				$params[] = get_gmt_from_date( $given( $name ) . $edge[1] );
			}
		}
		$search = trim( Entries::cut( $given( 'search' ), 190 ) );
		if ( '' !== $search ) {
			$like = $wpdb->esc_like( $search ) . '%';
			$or   = array( 'uid LIKE %s', 'ref LIKE %s', 'charge LIKE %s', 'subscription LIKE %s', 'code = %s' );
			array_push( $params, $like, $like, $like, $like, $search );
			if ( ctype_digit( $search ) ) {
				$or[]     = 'entry_id = %d';
				$params[] = (int) $search;
			}
			if ( is_email( $search ) ) {
				$or[] = 'entry_id IN (SELECT id FROM %i WHERE email_hash = %s)';
				array_push( $params, \Liberonda\Forms\Install::table( 'entries' ), Entries::email_hash( $search ) );
			}
			$where[] = '(' . implode( ' OR ', $or ) . ')';
		}
		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * One page of rows.
	 *
	 * @return array|\WP_Error { rows, total }.
	 */
	public static function query( array $args ) {
		global $wpdb;
		$error = self::check( $args );
		if ( $error ) {
			return $error;
		}
		list( $where, $params ) = self::where( $args );
		$size                   = max( 1, min( 200, empty( $args['per_page'] ) ? 20 : (int) $args['per_page'] ) );
		$from                   = ( max( 1, empty( $args['page'] ) ? 1 : (int) $args['page'] ) - 1 ) * $size;
		$params                 = array_merge( array( Store::table() ), $params );
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- conditions are literals with their placeholders.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $params ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $size, $from ) ) ) );
		// phpcs:enable
		return array(
			'rows'  => array_filter( array_map( array( Store::class, 'get' ), (array) $ids ) ),
			'total' => $total,
		);
	}

	/** What arrived, by currency, with the same filters. */
	public static function totals( array $args ) {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		$params                 = array_merge( array( Store::table() ), $params );
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- as above.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT currency, SUM(CASE WHEN state IN ('paid','partly','refunded') THEN amount ELSE 0 END) arrived,
				SUM(refunded) refunded, SUM(state IN ('paid','partly','refunded')) number,
				SUM(CASE WHEN state IN ('waiting','failed','processing') THEN amount ELSE 0 END) awaited
				FROM %i WHERE $where GROUP BY currency ORDER BY number DESC, currency",
				$params
			),
			ARRAY_A
		);
		// phpcs:enable
		$lang = get_user_locale();
		return array_map(
			static function ( array $row ) use ( $lang ) {
				$show = static function ( $units ) use ( $row, $lang ) {
					return Units::show( (int) $units, $row['currency'], $lang );
				};
				return array(
					'currency' => $row['currency'],
					'number'   => (int) $row['number'],
					'arrived'  => $show( $row['arrived'] ),
					'refunded' => (int) $row['refunded'] ? $show( $row['refunded'] ) : '',
					'net'      => $show( (int) $row['arrived'] - (int) $row['refunded'] ),
					'awaited'  => (int) $row['awaited'] ? $show( $row['awaited'] ) : '',
				);
			},
			$rows
		);
	}

	/** A row for the list. */
	public static function item( array $row ) {
		static $titles = array();
		if ( ! array_key_exists( $row['form_id'], $titles ) ) {
			$form                       = Forms::get( $row['form_id'] );
			$titles[ $row['form_id'] ] = $form ? $form['title'] : '';
		}
		$entry  = $row['entry_id'] ? Entries::get( $row['entry_id'] ) : null;
		$emails = $entry ? Entries::emails( $entry, Entries::doc( $entry ) ) : array();
		$lang   = get_user_locale();
		$title  = $titles[ $row['form_id'] ];
		return array(
			'id'         => $row['id'],
			'entry_id'   => $entry ? $row['entry_id'] : 0,
			'form_id'    => $row['form_id'],
			'form_title' => '' !== $title ? $title : ( isset( $row['details']['title'] ) ? $row['details']['title'] : '' ),
			'parent_id'  => $row['parent_id'],
			'kind'       => $row['kind'],
			'state'      => $row['state'],
			'state_name' => Tags::state( $row['state'] ),
			'mode'       => $row['mode'],
			'provider'   => $row['provider'],
			'method'     => Tags::method( $row ),
			'currency'   => $row['currency'],
			'amount'     => Units::decimal( $row['amount'], $row['currency'] ),
			'shown'      => Units::show( $row['amount'], $row['currency'], $lang ),
			'refunded'   => $row['refunded'] ? Units::show( $row['refunded'], $row['currency'], $lang ) : '',
			'sub_state'  => $row['sub_state'],
			'who'        => $emails ? $emails[0] : '',
			'reference'  => Flow::reference( $row ),
			'created_at' => $row['created_at'],
			'paid_at'    => $row['paid_at'],
		);
	}

	/** Everything about one payment. */
	public static function detail( array $row ) {
		$lang    = get_user_locale();
		$code    = $row['currency'];
		$details = $row['details'];
		$left    = Desk::left( $row );
		$way     = Gateways::get( $row['provider'] );
		$person  = static function ( $id ) {
			$user = $id ? get_userdata( $id ) : null;
			return $user ? $user->display_name : '';
		};
		$refunds = array();
		foreach ( isset( $details['refunds'] ) ? $details['refunds'] : array() as $one ) {
			$refunds[] = array(
				'amount' => Units::show( $one['units'], $code, $lang ),
				'at'     => gmdate( 'Y-m-d H:i:s', (int) $one['at'] ),
				'how'    => $one['how'],
				'by'     => $person( isset( $one['by'] ) ? (int) $one['by'] : 0 ),
			);
		}
		$attempts = array();
		foreach ( Flow::attempts( $row ) as $one ) {
			$attempts[] = array(
				'method' => Gateways::name( $one['provider'] ),
				'mode'   => $one['mode'],
				'ref'    => $one['ref'],
				'at'     => gmdate( 'Y-m-d H:i:s', (int) $one['at'] ),
			);
		}
		$bill  = isset( $details['bill']['lines'] ) ? Quote::shown( $details['bill'], $lang ) : array();
		$open  = in_array( $row['state'], Flow::UNPAID, true ) || 'review' === $row['state'];
		$asks  = $way && ! $way::OFFLINE;
		$money = current_user_can( 'liberonda_forms_refund_payments' );
		return self::item( $row ) + array(
			'bill'         => $bill,
			'rhythm'       => ! empty( $details['bill']['repeat'] ) ? Quote::rhythm( $details['bill']['repeat'] ) : '',
			'error'        => isset( $details['error'] ) ? $details['error'] : '',
			'got'          => 'review' === $row['state'] && isset( $details['got'] ) ? Units::show( $details['got']['amount'], $details['got']['currency'], $lang ) : '',
			'charge'       => $row['charge'],
			'subscription' => $row['subscription'],
			'code'         => $row['code'],
			'by'           => $person( isset( $details['by'] ) ? (int) $details['by'] : 0 ),
			'expires_at'   => $row['expires_at'],
			'units'        => $row['refunded'],
			'left'         => Units::decimal( $left, $code ),
			'left_shown'   => Units::show( $left, $code, $lang ),
			'refunds'      => $refunds,
			'attempts'     => $attempts,
			'children'     => array_map( array( self::class, 'item' ), $row['parent_id'] ? array() : Store::children( $row['id'] ) ),
			'url'          => $row['parent_id'] || ! $row['entry_id'] ? '' : Page::url( $row ),
			'can'          => array(
				'refund'  => $money && $left > 0 && $asks && $way::REFUNDS && ! isset( $details['by'] ),
				'by_hand' => $money && $left > 0,
				'paid'    => $money && ! $row['parent_id'] && $open,
				'cancel'  => $money && '' !== $row['subscription'] && in_array( $row['sub_state'], array( 'active', 'paused' ), true ),
				'check'   => $asks && '' !== $row['ref'] . $row['subscription'],
			),
		);
	}
}
