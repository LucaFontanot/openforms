<?php
/**
 * Runs of integrations on their way into the table.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a queue of its own.

/**
 * A run the table does not accept waits in an option until it does.
 *
 * @internal
 */
class Integration_Spill {

	const OPTION = 'liberonda_forms_job_retry';

	/** Most runs that wait. */
	const MOST = 1000;

	/** Runs written while the lock is held. */
	const BATCH = 50;

	/** Write a run down: { entry, form, name, held back, reason why it is skipped }. */
	public static function keep( array $job ) {
		if ( ! self::insert( $job ) ) {
			self::change(
				static function ( $jobs ) use ( $job ) {
					$jobs[] = $job;
					return $jobs;
				}
			);
		}
	}

	/** True when the run is in the table, written now or before. */
	private static function insert( array $job ) {
		global $wpdb;
		$now    = current_time( 'mysql', true );
		$held   = ! empty( $job[3] );
		$status = $held ? 'failed' : 'queued';
		$why    = $held ? __( 'Not sent: a check of another plugin failed for this entry. Look at it, then use "Try again".', 'liberonda-forms' ) : '';
		if ( ! empty( $job[4] ) ) {
			// The owner sees that it was meant to stay here, and why.
			$status = 'skipped';
			$why    = $job[4];
		}
		$hidden = $wpdb->suppress_errors( true );
		// The unique key makes a second request for the same run change nothing.
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (entry_id, form_id, integration, status, attempts, last_error, next_at, created_at) VALUES (%d, %d, %s, %s, 0, %s, %s, %s)", Install::table( 'jobs' ), $job[0], $job[1], $job[2], $status, $why, $now, $now ) );
		$wpdb->suppress_errors( $hidden );
		return false !== $done;
	}

	/** Runs that are not in the table yet, as the database has them now. */
	public static function waiting() {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return array_values( array_filter( (array) get_option( self::OPTION, array() ), 'is_array' ) );
	}

	/** Change the list; the lock keeps two requests from writing over each other. */
	private static function change( callable $change ) {
		$locked = Counter::lock( 'jobspill' );
		try {
			$old  = self::waiting();
			$jobs = array_slice( array_values( $change( $old ) ), -self::MOST );
			if ( ! $jobs ) {
				delete_option( self::OPTION );
			} elseif ( $jobs !== $old ) {
				update_option( self::OPTION, $jobs, false );
			}
		} finally {
			if ( $locked ) {
				Counter::unlock( 'jobspill' );
			}
		}
	}

	/** Try to write them again, a few at a time, so that a visitor never waits long for the lock. */
	public static function retry() {
		if ( ! self::waiting() ) {
			return;
		}
		$tried = array();
		do {
			$more = false;
			self::change(
				static function ( $jobs ) use ( &$tried, &$more ) {
					$batch = 0;
					foreach ( $jobs as $i => $job ) {
						$name = md5( (string) wp_json_encode( $job ) );
						if ( isset( $tried[ $name ] ) ) {
							continue;
						}
						if ( $batch >= self::BATCH ) {
							$more = true;
							break;
						}
						++$batch;
						$tried[ $name ] = true;
						// Killed after this, the run is written a second time, which changes nothing.
						if ( self::insert( $job ) ) {
							unset( $jobs[ $i ] );
						}
					}
					return $jobs;
				}
			);
		} while ( $more );
	}

	/** Forget the runs with this number of an entry (position 0) or a form (position 1). */
	public static function forget( $position, $id ) {
		if ( ! self::waiting() ) {
			return;
		}
		self::change(
			static function ( $jobs ) use ( $position, $id ) {
				return array_filter(
					$jobs,
					static function ( $job ) use ( $position, $id ) {
						return (int) $job[ $position ] !== $id;
					}
				);
			}
		);
	}
}
