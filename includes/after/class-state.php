<?php
/**
 * What was done after an entry was sent.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Install;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * One row of the notes table per entry, of a kind of its own, so it goes away with the entry.
 *
 * @internal
 */
class State {

	const KIND = 'after';

	/** Everything known about an entry. */
	public static function get( $entry_id ) {
		global $wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT text FROM %i WHERE entry_id = %d AND kind = %s ORDER BY id LIMIT 1', Install::table( 'notes' ), $entry_id, self::KIND ) );
		$data = json_decode( (string) $json, true );
		return is_array( $data ) ? $data : array();
	}

	/** One value. */
	public static function read( $entry_id, $key, $default = null ) {
		$all = self::get( $entry_id );
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/** Writes one value. */
	public static function set( $entry_id, $key, $value ) {
		self::change(
			$entry_id,
			static function ( array $all ) use ( $key, $value ) {
				$all[ $key ] = $value;
				return $all;
			}
		);
	}

	/**
	 * Changes the state while nobody else does.
	 *
	 * @param int      $entry_id Entry.
	 * @param callable $change   Gets the state, returns the new one, or null to leave it.
	 * @return bool False when it was left or could not be written.
	 */
	public static function change( $entry_id, callable $change ) {
		global $wpdb;
		$lock = 'after' . (int) $entry_id;
		if ( ! Counter::lock( $lock ) ) {
			return false;
		}
		try {
			$next = $change( self::get( $entry_id ) );
			if ( null === $next ) {
				return false;
			}
			$table = Install::table( 'notes' );
			$json  = wp_json_encode( $next );
			$id    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE entry_id = %d AND kind = %s ORDER BY id LIMIT 1', $table, $entry_id, self::KIND ) );
			if ( $id ) {
				return false !== $wpdb->update( $table, array( 'text' => $json ), array( 'id' => $id ) );
			}
			return (bool) $wpdb->insert(
				$table,
				array(
					'entry_id'   => (int) $entry_id,
					'user_id'    => 0,
					'kind'       => self::KIND,
					'text'       => $json,
					'created_at' => current_time( 'mysql', true ),
				)
			);
		} finally {
			Counter::unlock( $lock );
		}
	}

	/**
	 * Claims something that may happen only once for an entry.
	 *
	 * @return bool False when it was claimed before.
	 */
	public static function once( $entry_id, $key ) {
		return self::change(
			$entry_id,
			static function ( array $all ) use ( $key ) {
				if ( isset( $all[ $key ] ) && ! self::died( $all, array_search( $key, self::MARKS, true ) ) ) {
					return null;
				}
				$all[ $key ] = time();
				if ( isset( $all['failed'] ) ) {
					// It is being tried again.
					unset( $all['failed'][ array_search( $key, self::MARKS, true ) ] );
				}
				return $all;
			}
		);
	}

	/** What claims each step, so that it is given back when the step fails. */
	const MARKS = array(
		'account'  => 'account_done',
		'post'     => 'post_done',
		'download' => 'download_sent',
	);

	/** A step did not work: it may be tried again, unless what it makes is there already. */
	public static function failed( $entry_id, $step ) {
		if ( ! isset( self::MARKS[ $step ] ) ) {
			return;
		}
		self::change(
			$entry_id,
			static function ( array $all ) use ( $step ) {
				if ( 'download' !== $step && ! empty( $all[ $step ] ) ) {
					return null;
				}
				unset( $all[ self::MARKS[ $step ] ] );
				$all['failed'] = array( $step => time() ) + ( isset( $all['failed'] ) ? (array) $all['failed'] : array() );
				return $all;
			}
		);
	}

	/** Steps that did not work, or were interrupted. */
	public static function failures( $entry_id ) {
		$all  = self::get( $entry_id );
		$said = isset( $all['failed'] ) ? (array) $all['failed'] : array();
		$out  = array();
		foreach ( array_keys( self::MARKS ) as $step ) {
			if ( isset( $said[ $step ] ) || self::died( $all, $step ) ) {
				$out[] = $step;
			}
		}
		return $out;
	}

	/** Claimed some minutes ago, with nothing to show for it: the process that did it is gone. */
	private static function died( array $all, $step ) {
		return in_array( $step, array( 'account', 'post' ), true ) && empty( $all[ $step ] )
			&& isset( $all[ self::MARKS[ $step ] ] ) && (int) $all[ self::MARKS[ $step ] ] < time() - 5 * MINUTE_IN_SECONDS;
	}
}
