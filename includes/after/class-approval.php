<?php
/**
 * Yes or no of an administrator to an entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Install;
use Liberonda\Forms\Notifications;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Submission_Record;

defined( 'ABSPATH' ) || exit;

/**
 * An answer is a row of the notes table of its own kind, so that lists can look for it. Accounts,
 * posts, downloads and public tables can wait for the yes.
 */
class Approval {

	const KIND = 'approval';

	const STATES = array( 'pending', 'approved', 'rejected' );

	/** Nothing to hook. */
	public static function init() {}

	/** The part as stored. */
	public static function clean( array $part ) {
		return Clean::base( $part ) + array(
			'email_field' => Clean::key( $part, 'email_field' ),
			'mail_yes'    => Clean::flag( $part, 'mail_yes', true ),
			'yes_subject' => Clean::line( $part, 'yes_subject' ),
			'yes_message' => Cleaner::rich( Cleaner::at( $part, 'yes_message' ) ),
			'mail_no'     => Clean::flag( $part, 'mail_no' ),
			'no_subject'  => Clean::line( $part, 'no_subject' ),
			'no_message'  => Cleaner::rich( Cleaner::at( $part, 'no_message' ) ),
		);
	}

	/** What translators see. */
	public static function texts( array $part ) {
		return $part['enabled'] ? array_intersect_key( $part, array_flip( array( 'yes_subject', 'yes_message', 'no_subject', 'no_message' ) ) ) : array();
	}

	/** The words used where the owner wrote none. */
	public static function words() {
		return array(
			'yes_subject' => __( 'Your request was accepted: {form:title}', 'liberonda-forms' ),
			'yes_message' => __( "Hello,\n\ngood news: we accepted what you sent us.", 'liberonda-forms' ),
			'no_subject'  => __( 'About your request: {form:title}', 'liberonda-forms' ),
			'no_message'  => __( "Hello,\n\nthank you for writing to us. We are sorry, but we cannot accept your request.", 'liberonda-forms' ),
		);
	}

	/** pending, approved, rejected, or '' when nobody has to decide. */
	public static function state( $entry_id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT text FROM %i WHERE entry_id = %d AND kind = %s ORDER BY id DESC LIMIT 1', Install::table( 'notes' ), $entry_id, self::KIND ) );
	}

	/** States of several entries: id => state. */
	public static function states( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, text FROM %i WHERE kind = 'approval' AND entry_id IN ( $marks ) ORDER BY id", array_merge( array( Install::table( 'notes' ) ), array_map( 'intval', $ids ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_column( (array) $rows, 'text', 'entry_id' );
	}

	private static function write( $entry_id, $state ) {
		global $wpdb;
		$table = Install::table( 'notes' );
		$row   = array(
			'text'       => $state,
			'user_id'    => get_current_user_id(),
			'created_at' => current_time( 'mysql', true ),
		);
		$id    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE entry_id = %d AND kind = %s LIMIT 1', $table, $entry_id, self::KIND ) );
		return $id ? false !== $wpdb->update( $table, $row, array( 'id' => $id ) ) : (bool) $wpdb->insert(
			$table,
			$row + array(
				'entry_id' => (int) $entry_id,
				'kind'     => self::KIND,
			)
		);
	}

	/** Whether somebody has to decide: the form asks for it, or one of its parts waits for the yes. */
	public static function needed( array $doc, array $entry ) {
		$on = static function ( $name ) use ( $doc, $entry ) {
			return After::active( $doc, $name, $entry ) ? $doc['settings'][ $name ] : array();
		};
		$download = $on( 'download' );
		$pdf      = $on( 'pdf' );
		$account  = $on( 'account' );
		$post     = $on( 'post' );
		$front    = $on( 'front' );
		return $on( 'approval' ) || Notifications::awaits( $doc, $entry ) || ( $download && 'approved' === $download['wait'] ) || ( $pdf && 'approved' === $pdf['wait'] ) || ! empty( $account['approve'] ) || ! empty( $post['approve'] ) || ! empty( $front['public'] );
	}

	/** A new entry waits for an answer. */
	public static function wait( $entry_id ) {
		if ( '' === self::state( $entry_id ) ) {
			self::write( $entry_id, 'pending' );
		}
	}

	/** What somebody decided about has changed, or is about to: somebody looks again. */
	public static function again( $entry_id ) {
		self::write( $entry_id, 'pending' );
	}

	/** Nothing changed after all: the answer of before stays, unless somebody gave another. */
	public static function restore( $entry_id, $state ) {
		if ( 'pending' === self::state( $entry_id ) ) {
			self::write( $entry_id, $state );
		}
	}

	/** Whether an entry sent before the form asked for a yes can get one now. */
	public static function late( array $entry ) {
		$form = Forms::get( (int) $entry['form_id'] );
		return ! empty( $form['doc'] ) && self::needed( $form['doc'], $entry );
	}

	/**
	 * Says yes or no. The caller checked who may.
	 *
	 * @param int    $entry_id Entry.
	 * @param string $state    approved or rejected.
	 * @return bool False when there is nothing to decide or it was already so.
	 */
	public static function decide( $entry_id, $state ) {
		$entry = Entries::get( $entry_id );
		$old   = $entry ? self::state( $entry['id'] ) : '';
		if ( $entry && 'approved' === $state && in_array( $entry['status'], Submission_Record::INBOX, true ) && ( 'approved' === $old || ( '' === $old && ! self::late( $entry ) ) ) ) {
			// Accepted already: only what went wrong then is done again.
			return After::again( $entry );
		}
		if ( ! $entry || $old === $state || ( '' === $old && ! self::late( $entry ) ) || ! in_array( $state, array( 'approved', 'rejected' ), true ) || ! in_array( $entry['status'], Submission_Record::INBOX, true ) || ! self::write( $entry['id'], $state ) ) {
			return false;
		}
		Entries::note( $entry['id'], $state, 'event' );
		$doc  = Entries::doc( $entry );
		$part = isset( $doc['settings']['approval'] ) ? $doc['settings']['approval'] : self::clean( array() );
		$word = 'approved' === $state ? 'yes' : 'no';
		if ( $part['enabled'] && $part[ 'mail_' . $word ] ) {
			try {
				Letter::send(
					$entry,
					$doc,
					Clean::address( $doc, $entry, $part['email_field'] ),
					$state,
					static function ( array $local ) use ( $word ) {
						$own   = $local['settings']['approval'];
						$words = self::words();
						return array(
							'subject' => '' !== $own[ $word . '_subject' ] ? $own[ $word . '_subject' ] : $words[ $word . '_subject' ],
							'html'    => '' !== $own[ $word . '_message' ] ? $own[ $word . '_message' ] : $words[ $word . '_message' ],
						);
					},
					true
				);
			} catch ( \Throwable $e ) {
				// What waits for the answer must not be lost with the e-mail.
				Submission::log( $e );
				Entries::note( $entry['id'], __( 'The e-mail about your answer could not be written because of an error on the site.', 'liberonda-forms' ), 'event', 0 );
			}
		}
		/**
		 * Fires when an administrator accepts an entry (liberonda_forms_entry_approved) or refuses it
		 * (liberonda_forms_entry_rejected).
		 *
		 * @param array $entry The entry, without the keys that find it again.
		 * @param array $doc   The form it was sent with.
		 */
		Hooks::action( 'liberonda_forms_entry_' . $state, Entries::shared( $entry ), $doc );
		return true;
	}
}
