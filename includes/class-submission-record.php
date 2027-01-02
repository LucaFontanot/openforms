<?php
/**
 * What another plugin may change of an entry before it is stored.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The filter liberonda_forms_entry_data, and what stays out of its reach.
 */
class Submission_Record {

	/** Statuses of a message that is delivered. */
	const INBOX = array( 'new', 'read', 'archived' );

	/**
	 * Apply the filter. It never sees the key of the message or the hash of the address,
	 * cannot change the form, cannot store a password or a status that does not exist.
	 *
	 * @param array $record  Entry about to be stored, without email_hash.
	 * @param array $doc     Form.
	 * @param array $secrets Keys of the password fields.
	 * @return array The record to store, with email_hash.
	 */
	public static function filtered( array $record, array $doc, array $secrets ) {
		try {
			$key      = $record['submission_key'];
			$filtered = Submission::filtered( 'liberonda_forms_entry_data', array_diff_key( $record, array( 'submission_key' => 1 ) ) );
			if ( is_array( $filtered ) && isset( $filtered['data'] ) && is_array( $filtered['data'] ) ) {
				if ( ! isset( $filtered['status'] ) || ! in_array( $filtered['status'], Entries::STATUSES, true ) ) {
					$filtered['status'] = $record['status'];
				}
				$record = array_merge(
					$record,
					$filtered,
					array(
						'form_id'        => $record['form_id'],
						'submission_key' => $key,
					)
				);
				foreach ( array_keys( $secrets ) as $name ) {
					if ( isset( $record['data'][ $name ] ) && '' !== $record['data'][ $name ] ) {
						$record['data'][ $name ] = 'set';
					}
				}
			}
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
		try {
			return self::sealed( $record, $doc );
		} catch ( \Throwable $e ) {
			// A shape that cannot even be read is one that cannot be saved.
			Submission::log( $e );
			return array( 'email_hash' => '' ) + $record;
		}
	}

	/** The record with the hash of its address. */
	public static function sealed( array $record, array $doc ) {
		$emails               = Entries::emails( $record, $doc );
		$record['email_hash'] = Entries::email_hash( $emails ? $emails[0] : '' );
		return $record;
	}

	/**
	 * As Entries::create(), where what cannot even be tried counts as not saved.
	 *
	 * @param bool $filtered Whether another plugin changed it: then nothing of it may be altered
	 *                       in silence, as WordPress does with a broken text inside a list.
	 */
	public static function create( array $record, $filtered = false ) {
		if ( $filtered && false === json_encode( array( $record['data'], $record['spam_reasons'] ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			return 0;
		}
		try {
			return Entries::create( $record );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			global $wpdb;
			$wpdb->query( 'ROLLBACK' );
			return 0;
		}
	}
}
