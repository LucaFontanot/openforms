<?php
/**
 * What happens to drafts by itself: one reminder, and the end.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Runs every hour with WP-Cron.
 *
 * @internal
 */
class Clock {

	const EVENT = 'liberonda_forms_drafts_event';

	/** Drafts looked at in one go, and seconds a run may take. */
	const BATCH  = 50;
	const BUDGET = 40;

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::EVENT, Hooks::safe( array( self::class, 'work' ) ) );
	}

	/** Make sure the event exists. */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::EVENT );
		}
	}

	/** Deletes what is over, then reminds. */
	public static function work() {
		$stop = time() + self::BUDGET;
		do {
			$gone = 0;
			$rows = Store::over( self::BATCH );
			foreach ( $rows as $row ) {
				$gone += Store::delete( $row ) ? 1 : 0;
			}
		} while ( $gone && count( $rows ) === self::BATCH && time() < $stop );
		do {
			$rows = Store::due( self::BATCH );
			foreach ( $rows as $row ) {
				// Claimed before it is written: a run that dies here reminds nobody twice.
				if ( Store::claim_reminder( $row['id'] ) ) {
					self::remind( $row );
				}
			}
		} while ( count( $rows ) === self::BATCH && time() < $stop );
	}

	/** Writes the reminder, unless the owner or the form say otherwise by now. */
	private static function remind( array $row ) {
		$doc = Forms::published( $row['form_id'] );
		$to  = $row['data']['remind'];
		if ( ! $doc || '' === $to || ! Options::of( $doc )['remind'] || ! Forms::availability( $row['form_id'], $doc )['open'] ) {
			return;
		}
		/**
		 * Whether the reminder of a draft is sent.
		 *
		 * @param bool $send    Yes.
		 * @param int  $id      Number of the draft.
		 * @param int  $form_id Form.
		 */
		if ( ! Submission::filtered( 'liberonda_forms_draft_reminder', true, $row['id'], $row['form_id'] ) ) {
			return;
		}
		$token = Store::token();
		if ( Store::change( $row['id'], array( 'second_hash' => Store::hash( $token ) ) ) ) {
			Letters::send( $row, $doc, $token, 'reminder', $to );
		}
	}
}
