<?php
/**
 * Finding and counting entries.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, read as they are now.

/**
 * The list, the export and the numbers. Callers use the methods of Entries.
 */
class Entry_Search {

	/** What a list or an export may be asked. */
	const ARGS = array( 'form', 'status', 'search', 'from', 'to', 'field', 'value', 'only', 'waiting', 'payment', 'page', 'per_page', 'order' );

	/**
	 * A filter that is not understood is an error, never "everything": whoever deletes what a
	 * search finds would empty the inbox. null, '' and false mean not asked.
	 *
	 * @return \WP_Error|null
	 */
	public static function check( array $args ) {
		$unknown = array_diff( array_keys( $args ), self::ARGS );
		if ( $unknown ) {
			return self::refuse( (string) reset( $unknown ) );
		}
		$given = static function ( $key ) use ( $args ) {
			return isset( $args[ $key ] ) && '' !== $args[ $key ] && false !== $args[ $key ];
		};
		if ( $given( 'status' ) ) {
			$status = (array) $args['status'];
			if ( ! $status ) {
				return self::refuse( 'status' );
			}
			foreach ( $status as $one ) {
				if ( ! is_string( $one ) || ( 'all' !== $one && ! in_array( $one, Entries::STATUSES, true ) ) ) {
					return self::refuse( 'status' );
				}
			}
		}
		foreach ( array( 'form', 'page', 'per_page' ) as $key ) {
			if ( $given( $key ) && ( ! is_scalar( $args[ $key ] ) || ! ctype_digit( (string) $args[ $key ] ) ) ) {
				return self::refuse( $key );
			}
		}
		foreach ( array( 'from', 'to' ) as $key ) {
			if ( $given( $key ) && ( ! is_string( $args[ $key ] ) || ! preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/D', $args[ $key ], $d ) || ! checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) ) {
				return self::refuse( $key );
			}
		}
		foreach ( array( 'search', 'field', 'value' ) as $key ) {
			if ( $given( $key ) && ! is_string( $args[ $key ] ) && ! is_int( $args[ $key ] ) && ! is_float( $args[ $key ] ) ) {
				return self::refuse( $key );
			}
		}
		if ( $given( 'field' ) !== $given( 'value' ) ) {
			return self::refuse( $given( 'field' ) ? 'value' : 'field' );
		}
		if ( $given( 'payment' ) && ! in_array( $args['payment'], array_merge( Payments\Store::STATES, array( 'arrived', 'open' ) ), true ) ) {
			return self::refuse( 'payment' );
		}
		if ( $given( 'order' ) && ( ! is_string( $args['order'] ) || ! in_array( strtolower( $args['order'] ), array( 'asc', 'desc' ), true ) ) ) {
			return self::refuse( 'order' );
		}
		return null;
	}

	private static function refuse( $name ) {
		/* translators: %s: name of a filter. */
		return new \WP_Error( 'liberonda_forms_bad_filter', sprintf( __( 'This filter is not understood: %s.', 'liberonda-forms' ), $name ), array( 'status' => 400 ) );
	}

	/**
	 * WHERE clause shared by the list and the export.
	 *
	 * @param array $args form, status, search, from, to, field, value; "only", for a reader who
	 *                    is not given every answer: list of array( form id, versions, field keys )
	 *                    that search, field and value may look into.
	 * @return array { 0: SQL with placeholders, 1: values }.
	 */
	public static function where( array $args ) {
		global $wpdb;
		// A caller that did not check gets nothing.
		if ( self::check( $args ) ) {
			return array( '1=0', array() );
		}
		foreach ( array( 'search', 'field', 'value' ) as $key ) {
			if ( isset( $args[ $key ] ) && false !== $args[ $key ] ) {
				$args[ $key ] = (string) $args[ $key ];
			}
		}
		$where  = array( '1=1' );
		$params = array();
		$status = array_values( array_intersect( (array) ( isset( $args['status'] ) ? $args['status'] : array() ), Entries::STATUSES ) );
		if ( isset( $args['status'] ) && in_array( 'all', (array) $args['status'], true ) ) {
			$status = array();
		} elseif ( ! $status ) {
			$status = array( 'new', 'read', 'archived' );
		}
		if ( $status ) {
			$where[] = 'e.status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')';
			$params  = array_merge( $params, $status );
		}
		if ( ! empty( $args['form'] ) ) {
			$where[]  = 'e.form_id = %d';
			$params[] = (int) $args['form'];
		}
		foreach ( array( 'from' => array( '>=', ' 00:00:00' ), 'to' => array( '<=', ' 23:59:59' ) ) as $key => $edge ) {
			if ( ! empty( $args[ $key ] ) && is_string( $args[ $key ] ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $args[ $key ] ) ) {
				// The dates of the filter are days of the site; the table is in UTC.
				$where[]  = 'e.created_at ' . $edge[0] . ' %s';
				$params[] = get_gmt_from_date( $args[ $key ] . $edge[1] );
			}
		}
		if ( ! empty( $args['waiting'] ) ) {
			$where[]  = "EXISTS (SELECT 1 FROM %i w WHERE w.entry_id = e.id AND w.kind = 'waiting')";
			$params[] = Install::table( 'marks' );
		}
		if ( ! empty( $args['payment'] ) ) {
			$groups   = array(
				'arrived' => Payments\Store::DONE,
				'open'    => array( 'waiting', 'failed', 'processing' ),
			);
			$states   = isset( $groups[ $args['payment'] ] ) ? $groups[ $args['payment'] ] : array( $args['payment'] );
			$where[]  = 'EXISTS (SELECT 1 FROM %i y WHERE y.entry_id = e.id AND y.parent_id = 0 AND y.state IN (' . implode( ',', array_fill( 0, count( $states ), '%s' ) ) . '))';
			$params[] = Payments\Store::table();
			$params   = array_merge( $params, $states );
		}
		$values = Install::table( 'values' );
		if ( isset( $args['field'], $args['value'] ) && '' !== $args['field'] && '' !== $args['value'] ) {
			list( $scope, $scoped ) = self::scope( $args, 'v' );
			$where[]                = "EXISTS (SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.field_key = %s AND v.value = %s$scope)";
			$params                 = array_merge( $params, array( $values, $args['field'], Entries::cut( $args['value'], 190 ) ), $scoped );
		}
		if ( isset( $args['search'] ) && '' !== trim( (string) $args['search'] ) ) {
			$search = trim( Entries::cut( $args['search'], 200 ) );
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			list( $scope, $scoped ) = self::scope( $args, 's' );
			$or                     = array( "EXISTS (SELECT 1 FROM %i s WHERE s.entry_id = e.id AND s.text_value LIKE %s$scope)" );
			$params                 = array_merge( $params, array( $values, $like ), $scoped );
			// The hash finds the sender whichever field holds the address, hidden ones included.
			if ( ! isset( $args['only'] ) && is_email( Email_Address::stored( $search ) ) ) {
				$or[]     = 'e.email_hash = %s';
				$params[] = Entries::email_hash( $search );
			}
			// An international domain is stored in ASCII: look for that spelling too.
			$ascii = Email_Address::stored( $search );
			if ( $ascii === $search && preg_match( '/^[^\s@]+$/u', $search ) ) {
				$ascii = substr( Email_Address::stored( "x@$search" ), 2 );
			}
			if ( $ascii !== $search ) {
				list( $scope, $scoped ) = self::scope( $args, 'a' );
				$or[]                   = "EXISTS (SELECT 1 FROM %i a WHERE a.entry_id = e.id AND a.value LIKE %s$scope)";
				$params                 = array_merge( $params, array( $values, '%' . $wpdb->esc_like( $ascii ) . '%' ), $scoped );
			}
			if ( ctype_digit( $search ) ) {
				$or[]     = 'e.id = %d';
				$params[] = (int) $search;
			}
			$where[] = '(' . implode( ' OR ', $or ) . ')';
		}
		return array( implode( ' AND ', $where ), $params );
	}

	/** The condition that keeps a subquery on values inside "only": array( SQL, values ). */
	private static function scope( array $args, $alias ) {
		if ( ! isset( $args['only'] ) ) {
			return array( '', array() );
		}
		$any    = array();
		$params = array();
		foreach ( (array) $args['only'] as $group ) {
			list( $form, $versions, $keys ) = $group;
			if ( ! $versions || ! $keys ) {
				continue;
			}
			// A part of a name or an address is stored as "key.part".
			$any[]  = '(e.form_id = %d AND e.version IN (' . implode( ',', array_fill( 0, count( $versions ), '%d' ) ) . ") AND SUBSTRING_INDEX($alias.field_key, '.', 1) IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . '))';
			$params = array_merge( $params, array( $form ), $versions, $keys );
		}
		return array( $any ? ' AND (' . implode( ' OR ', $any ) . ')' : ' AND 1=0', $params );
	}

	/** Which versions of which forms the entries were sent with: array of { form_id, version }. */
	public static function sent_with( $form = 0 ) {
		global $wpdb;
		$table = Install::table( 'entries' );
		$sql   = $form ? $wpdb->prepare( 'SELECT DISTINCT form_id, version FROM %i WHERE form_id = %d', $table, $form ) : $wpdb->prepare( 'SELECT DISTINCT form_id, version FROM %i', $table );
		return (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	}

	/** The rows of one page, as stored, and their total: Entries::query() decodes them. */
	public static function query( array $args = array() ) {
		global $wpdb;
		$error = self::check( $args );
		if ( $error ) {
			return $error;
		}
		list( $where, $params ) = self::where( $args );
		$per_page = max( 1, min( 500, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		$order    = isset( $args['order'] ) && is_string( $args['order'] ) && 'asc' === strtolower( $args['order'] ) ? 'ASC' : 'DESC';
		$params   = array_merge( array( Install::table( 'entries' ) ), $params );
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- conditions are literals with their placeholders.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i e WHERE $where", $params ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT e.* FROM %i e WHERE $where ORDER BY e.created_at $order, e.id $order LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => (array) $rows,
			'total' => $total,
		);
	}

	/** Number of entries per status. */
	public static function counts( $form = 0 ) {
		global $wpdb;
		$out  = array_fill_keys( Entries::STATUSES, 0 );
		$sql  = $form ? $wpdb->prepare( 'SELECT status, COUNT(*) n FROM %i WHERE form_id = %d GROUP BY status', Install::table( 'entries' ), $form ) : $wpdb->prepare( 'SELECT status, COUNT(*) n FROM %i GROUP BY status', Install::table( 'entries' ) );
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		foreach ( (array) $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		$out['total'] = $out['new'] + $out['read'] + $out['archived'];
		return $out;
	}

	/**
	 * Numbers about the entries of a form: by status, and for those in the inbox by day (UTC)
	 * and by language.
	 */
	public static function statistics( $form_id, $days ) {
		global $wpdb;
		$statuses = self::counts( (int) $form_id );
		unset( $statuses['total'] );
		$in    = "status IN ('new','read','archived')";
		$since = gmdate( 'Y-m-d 00:00:00', time() - DAY_IN_SECONDS * ( (int) $days - 1 ) );
		$table = Install::table( 'entries' );
		// phpcs:disable WordPress.DB.PreparedSQL -- a literal condition.
		$per_day   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) date, COUNT(*) count FROM %i WHERE form_id = %d AND $in AND created_at >= %s GROUP BY DATE(created_at) ORDER BY 1", $table, $form_id, $since ), ARRAY_A );
		$languages = (array) $wpdb->get_results( $wpdb->prepare( "SELECT lang language, COUNT(*) count FROM %i WHERE form_id = %d AND $in GROUP BY lang ORDER BY 2 DESC, 1", $table, $form_id ), ARRAY_A );
		// phpcs:enable
		$number = static function ( array $row ) {
			return array( 'count' => (int) $row['count'] ) + $row;
		};
		return array(
			'statuses'  => $statuses,
			'per_day'   => array_map( $number, $per_day ),
			'languages' => array_map( $number, $languages ),
		);
	}
}
