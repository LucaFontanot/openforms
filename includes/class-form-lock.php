<?php
/**
 * Two people editing one form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Writes a working copy only when it is still the one that was read.
 */
class Form_Lock {

	/**
	 * Why the last run() wrote nothing, when somebody else had saved first.
	 *
	 * @var array|null
	 */
	private static $conflict = null;

	/**
	 * What the stored copy is now, when it stopped the last run().
	 *
	 * @return array|null revision, updated_at.
	 */
	public static function conflict() {
		return self::$conflict;
	}

	/**
	 * The short name of one state of a working copy.
	 *
	 * @param string $json Stored document.
	 * @return string
	 */
	public static function revision( $json ) {
		return substr( md5( (string) $json ), 0, 16 );
	}

	/**
	 * Runs a write with the row of the form locked, so that nobody saves between the check of the
	 * revision and the write.
	 *
	 * @param int      $id       Form id.
	 * @param string   $revision Expected revision, or ''.
	 * @param callable $write    Gets the stored JSON; a false result undoes everything.
	 * @return mixed What $write returned, false when it did not run.
	 */
	public static function run( $id, $revision, $write ) {
		global $wpdb;
		self::$conflict = null;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB
		// Not from the cache: it must be what is stored at this moment.
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT doc, updated_at FROM %i WHERE id = %d FOR UPDATE', Install::table( 'forms' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$result = false;
		if ( $row && '' !== (string) $revision && self::revision( $row['doc'] ) !== (string) $revision ) {
			self::$conflict = array(
				'revision'   => self::revision( $row['doc'] ),
				'updated_at' => $row['updated_at'],
			);
		} elseif ( $row ) {
			$result = $write( $row['doc'] );
		}
		$wpdb->query( $result ? 'COMMIT' : 'ROLLBACK' ); // phpcs:ignore WordPress.DB
		// Only now: a reader could put the old row back before the commit.
		wp_cache_delete( 'form_' . (int) $id, Forms::GROUP );
		return $result;
	}
}
