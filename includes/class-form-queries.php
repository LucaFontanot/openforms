<?php
/**
 * Reading forms: lists, totals and the shape in which they are returned.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A part of Forms: nothing else uses it.
 *
 * @internal
 */
trait Form_Queries {

	/**
	 * Forms, newest first.
	 *
	 * @param array $args status, search, page, per_page (0 for all).
	 * @return array[] Each as get() returns it.
	 */
	public static function all( array $args = array() ) {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		$sql = 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC';
		if ( ! empty( $args['per_page'] ) ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = (int) $args['per_page'];
			$params[] = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * (int) $args['per_page'];
		}
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$counts = self::counts();
		$forms  = array();
		foreach ( (array) $rows as $row ) {
			$forms[] = self::hydrate( $row, isset( $counts[ $row['id'] ] ) ? $counts[ $row['id'] ] : 0 );
		}
		return $forms;
	}

	/**
	 * How many forms all() would list without pages.
	 *
	 * @param array $args status, search.
	 * @return int
	 */
	public static function total( array $args = array() ): int {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . implode( ' AND ', $where ), $params ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The filter of all() and total().
	 *
	 * @param array $args status, search.
	 * @return array { 0: conditions, 1: values, the table first }.
	 */
	private static function where( array $args ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array( Install::table( 'forms' ) );
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'title LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}
		return array( $where, $params );
	}

	/**
	 * Id and title of every form, for a filter.
	 *
	 * @return array[]
	 */
	public static function names() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i ORDER BY title, id', Install::table( 'forms' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map(
			static function ( $row ) {
				return array(
					'id'    => (int) $row['id'],
					'title' => $row['title'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Turns a row into a form.
	 *
	 * @param array $row     Row.
	 * @param int   $entries Entries received.
	 * @return array
	 */
	private static function hydrate( array $row, $entries ) {
		return array(
			'id'         => (int) $row['id'],
			'title'      => $row['title'],
			'status'     => $row['status'],
			'doc'        => self::decode( $row['doc'] ),
			'version'    => (int) $row['version'],
			'revision'   => Form_Lock::revision( $row['doc'] ),
			'created_at' => $row['created_at'],
			'updated_at' => $row['updated_at'],
			'entries'    => (int) $entries,
		);
	}

	/**
	 * Accepted entries of a form. Quarantine, spam and trash take no place.
	 *
	 * @param int $id Form id.
	 * @return int
	 */
	private static function count( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE form_id = %d AND status IN ('new','read','archived')", Install::table( 'entries' ), $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Accepted entries of every form.
	 *
	 * @return array Form id => count.
	 */
	private static function counts() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, COUNT(*) AS total FROM %i WHERE status IN ('new','read','archived') GROUP BY form_id", Install::table( 'entries' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_column( (array) $rows, 'total', 'form_id' );
	}
}
