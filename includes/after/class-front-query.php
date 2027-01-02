<?php
/**
 * Finds the entries a page may show.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Apart from the list of the panel, which finds everything.
 *
 * @internal
 */
class Front_Query {

	/**
	 * Entries of one person, or the approved ones of everybody.
	 *
	 * @param int      $form_id Form.
	 * @param int      $user_id Person; 0 for the approved ones.
	 * @param string[] $keys    Fields that are shown: the search looks nowhere else.
	 * @param string   $words   Search.
	 * @param int      $page    Page.
	 * @param int      $per     Entries on a page.
	 * @return array { items, total }.
	 */
	public static function find( $form_id, $user_id, array $keys, $words, $page, $per ) {
		global $wpdb;
		$entries = Install::table( 'entries' );
		$sql     = 'FROM %i e WHERE e.form_id = %d AND e.status IN ( \'new\', \'read\', \'archived\' )';
		$args    = array( $entries, $form_id );
		if ( $user_id ) {
			$sql   .= ' AND e.user_id = %d';
			$args[] = $user_id;
		} else {
			$sql   .= ' AND EXISTS ( SELECT 1 FROM %i n WHERE n.entry_id = e.id AND n.kind = \'approval\' AND n.text = \'approved\' )';
			$args[] = Install::table( 'notes' );
		}
		if ( '' !== $words && $keys ) {
			$sql   .= ' AND EXISTS ( SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.field_key IN ( ' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ' ) AND ( v.value LIKE %s OR v.text_value LIKE %s ) )';
			$like   = '%' . $wpdb->esc_like( $words ) . '%';
			$args   = array_merge( $args, array( Install::table( 'values' ) ), $keys, array( $like, $like ) );
		}
		// phpcs:disable WordPress.DB -- built of fixed pieces above, values prepared.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $sql, $args ) );
		$ids   = $total ? $wpdb->get_col( $wpdb->prepare( 'SELECT e.id ' . $sql . ' ORDER BY e.id DESC LIMIT %d OFFSET %d', array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ) ) : array();
		// phpcs:enable
		return array(
			'items' => array_values( array_filter( array_map( array( Entries::class, 'get' ), $ids ) ) ),
			'total' => $total,
		);
	}
}
