<?php
/**
 * A copy of the answers for the person who sent them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the mail queue.

/**
 * The only mail that goes to an address typed by a visitor, so it is limited.
 */
class Copy {

	const PER_ADDRESS = 3;
	const TOKEN_TTL   = DAY_IN_SECONDS;

	/** Field types that never appear in a copy. */
	const SKIP = array( 'password', 'hidden' );

	/** Nothing to hook. */
	public static function init() {}

	private static function setting( array $doc, $name, $fallback ) {
		return isset( $doc['settings']['copy'][ $name ] ) ? $doc['settings']['copy'][ $name ] : $fallback;
	}

	/** The validated address the copy would go to, or ''. */
	public static function address( array $doc, array $values ) {
		$wanted = self::setting( $doc, 'email_field', '' );
		foreach ( (array) $doc['fields'] as $field ) {
			if ( 'email' === $field['type'] && ( '' === $wanted || $field['key'] === $wanted ) ) {
				$value = isset( $values[ $field['key'] ] ) ? Mailer::address( $values[ $field['key'] ] ) : '';
				if ( $value ) {
					return $value;
				}
			}
		}
		return '';
	}

	/** Whether this form and these answers allow a copy. */
	public static function offered( array $doc, array $values ) {
		return 'off' !== self::setting( $doc, 'mode', 'off' ) && '' !== self::address( $doc, $values );
	}

	/** The token that lets the confirmation ask for the copy again, or ''. */
	public static function token( array $doc, array $entry ) {
		return self::offered( $doc, $entry['data'] ) ? Settings::sign( 'copy', array( 'e' => $entry['id'] ), self::TOKEN_TTL ) : '';
	}

	private static function pending( $entry_id ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id = %d AND kind = 'copy' AND status IN ('queued','held','sending') LIMIT 1", Install::table( 'mail' ), $entry_id ) )
			|| Mail_Spill::has( $entry_id, 'copy' );
	}

	/**
	 * Queue a copy, within the limits. While the entry is in quarantine it waits.
	 *
	 * @return bool False when a limit was reached or there is nothing to send to.
	 */
	public static function request( array $entry, array $doc, $ip ) {
		if ( ! self::offered( $doc, $entry['data'] ) ) {
			return false;
		}
		$lock = 'copy' . $entry['id'];
		if ( ! Spam\Counter::lock( $lock ) ) {
			return false;
		}
		$done = (bool) self::pending( $entry['id'] );
		if ( ! $done ) {
			$to = self::address( $doc, $entry['data'] );
			if ( Spam\Counter::attempt( 'cn' . Spam\Counter::hash( Spam\Counter::network( $ip ) ), Spam\Counter::send_limit( $ip ) )
				&& Spam\Counter::attempt( 'ca' . Spam\Counter::hash( Spam\Counter::mailbox( $to ) ), self::PER_ADDRESS ) ) {
				$done = (bool) Mailer::queue(
					array_merge(
						self::message( $entry, $doc ),
						array( 'status' => 'quarantine' === $entry['status'] || Restrictions::waiting( $entry['id'] ) ? 'held' : 'queued' )
					)
				);
				// A copy kept for later is a copy on its way.
				$done = $done || Mail_Spill::has( $entry['id'], 'copy' );
			}
		}
		Spam\Counter::unlock( $lock );
		return $done;
	}

	/** Send the copy that waited for the release, written again with a fresh link. */
	public static function release( array $entry, array $doc ) {
		global $wpdb;
		$table = Install::table( 'mail' );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id = %d AND kind = 'copy' AND status = 'held' LIMIT 1", $table, $entry['id'] ) );
		if ( ! $id ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id = %d AND status = 'held'", $table, $id ) );
		Mailer::queue( self::message( $entry, $doc ) );
	}

	/** The message in the language the person used. */
	private static function message( array $entry, array $doc ) {
		$lang = $entry['lang'] ? $entry['lang'] : get_locale();
		return Languages::in(
			$lang,
			function () use ( $entry, $doc, $lang ) {
				$local = Schema::localize( $doc, $lang );
				$title = wp_specialchars_decode( (string) $local['title'], ENT_QUOTES );
				/* translators: %s: form title. */
				$subject = sprintf( __( 'Copy of your answers: %s', 'liberonda-forms' ), $title );
				$intro   = __( 'Here is what you sent.', 'liberonda-forms' );
				if ( 'link' === self::setting( $doc, 'delivery', 'text' ) ) {
					$days = Cleaner::whole( self::setting( $doc, 'days', 7 ) );
					$days = max( 1, null === $days ? 7 : $days );
					$url  = Receipt::url( $entry['id'], $days );
					/* translators: %d: number of days. */
					$note = sprintf( _n( 'The link works for %d day.', 'The link works for %d days.', $days, 'liberonda-forms' ), $days );
					$html = '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Read your answers', 'liberonda-forms' ) . '</a></p><p>' . esc_html( $note ) . '</p>';
					$text = __( 'Read your answers', 'liberonda-forms' ) . ': ' . $url . "\n" . $note;
				} else {
					$rows = self::rows( $local, $entry, true );
					$html = '<p>' . esc_html( $intro ) . '</p>' . Merge_Tags::table( $rows, 'html' );
					$text = $intro . "\n\n" . Merge_Tags::table( $rows, 'text' );
				}
				return array(
					'entry_id'  => $entry['id'],
					'form_id'   => $entry['form_id'],
					'kind'      => 'copy',
					'recipient' => self::address( $doc, $entry['data'] ),
					'subject'   => $subject,
					'body_html' => Mailer::page( $subject, $html, $lang ),
					'body_text' => $text,
				);
			}
		);
	}

	/** The answers the owner lets the person have back. Never notes, scores or passwords. */
	public static function rows( array $doc, array $entry, $mask ) {
		return Merge_Tags::rows(
			$doc,
			$entry,
			array(
				'keys' => (array) self::setting( $doc, 'fields', array() ),
				'skip' => self::SKIP,
				'mask' => $mask,
			)
		);
	}
}
