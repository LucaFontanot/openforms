<?php
/**
 * What the visitor is told about a message that was accepted.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The confirmation, the copy that is offered, and whether the script should ask for the queue.
 */
class Submission_Answer {

	/** The same answer for an accepted entry, a quarantined one and a repeated one. */
	public static function accepted( array $doc, array $entry ) {
		try {
			list( $id, $confirmation ) = Confirmation::pick( $doc, $entry );
			// A copy that always goes is not offered again.
			$copy                      = isset( $doc['settings']['copy']['mode'] ) && 'always' === $doc['settings']['copy']['mode'] ? '' : Copy::token( $doc, $entry );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			$id           = '';
			$copy         = '';
			$confirmation = array(
				'type' => 'message',
				'html' => '<p>' . esc_html__( 'Thank you. Your message was sent.', 'liberonda-forms' ) . '</p>',
			);
		}
		$out = array(
			'status'        => 'ok',
			'confirmation'  => $confirmation,
			'copy'          => $copy,
			'_entry'        => $entry['id'],
			'_confirmation' => $id,
		);
		if ( self::may_wait( $doc ) ) {
			$out['queue'] = true;
		}
		return $out;
	}

	/**
	 * Whether the script should ask for the queue. Read from the form, not from what was queued
	 * for this entry: a quarantined message must get the same answer as an accepted one.
	 */
	private static function may_wait( array $doc ) {
		foreach ( array( 'notifications', 'integrations' ) as $list ) {
			foreach ( isset( $doc[ $list ] ) ? (array) $doc[ $list ] : array() as $item ) {
				if ( ! empty( $item['enabled'] ) ) {
					return true;
				}
			}
		}
		$copy = isset( $doc['settings']['copy']['mode'] ) ? $doc['settings']['copy']['mode'] : 'off';
		try {
			return 'off' !== $copy || Mail_Cron::due();
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			return false;
		}
	}
}
