<?php
/**
 * Stored submissions.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, read as they are now.

/**
 * Entries, their searchable values and their notes.
 */
class Entries {

	const STATUSES = array( 'new', 'read', 'archived', 'quarantine', 'spam', 'trash' );

	/** Nothing to hook. */
	public static function init() {}

	/** Keyed hash that finds the entries of an e-mail address. */
	public static function email_hash( $email ) {
		$email = strtolower( Email_Address::stored( $email ) );
		return '' === $email ? '' : hash_hmac( 'sha256', $email, Settings::secret() );
	}

	/**
	 * Text that the column accepts: on an old utf8mb3 table the four byte characters
	 * (emoji, rare ideographs) are written as HTML entities instead of losing the message.
	 *
	 * @param string $table  Short table name.
	 * @param string $column Column.
	 */
	public static function storable( $table, $column, $text ) {
		global $wpdb;
		$text = (string) $text;
		if ( ! preg_match( '/[\x{10000}-\x{10FFFF}]/u', $text ) || ! in_array( $wpdb->get_col_charset( Install::table( $table ), $column ), array( 'utf8', 'utf8mb3' ), true ) ) {
			return $text;
		}
		return preg_replace_callback(
			'/[\x{10000}-\x{10FFFF}]/u',
			function ( $m ) {
				// The four bytes of UTF-8, back to the number of the character.
				$b = array_values( unpack( 'C4', $m[0] ) );
				return sprintf( '&#x%x;', ( ( $b[0] & 7 ) << 18 ) | ( ( $b[1] & 63 ) << 12 ) | ( ( $b[2] & 63 ) << 6 ) | ( $b[3] & 63 ) );
			},
			$text
		);
	}

	/** The characters that storable() wrote as entities. */
	public static function readable( $text ) {
		return preg_replace_callback(
			'/&#x(10[0-9a-f]{4}|[1-9a-f][0-9a-f]{4});/',
			function ( $m ) {
				return html_entity_decode( $m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			},
			(string) $text
		);
	}

	/**
	 * Store an entry and its values in one transaction.
	 *
	 * @param array $data { form_id, version, status, lang, data, user_id, email_hash, source_url, ip, spam_score, spam_reasons, submission_key }.
	 * @return int Entry id, 0 when nothing was stored.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$row = array(
			'form_id'        => (int) $data['form_id'],
			'version'        => isset( $data['version'] ) ? (int) $data['version'] : 0,
			'status'         => isset( $data['status'] ) ? $data['status'] : 'new',
			'lang'           => isset( $data['lang'] ) ? $data['lang'] : '',
			'data'           => wp_json_encode( (object) $data['data'] ),
			'user_id'        => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
			'email_hash'     => isset( $data['email_hash'] ) ? $data['email_hash'] : '',
			'source_url'     => isset( $data['source_url'] ) ? $data['source_url'] : '',
			'ip'             => ! empty( $data['ip'] ) ? $data['ip'] : null,
			'spam_score'     => isset( $data['spam_score'] ) ? (int) $data['spam_score'] : 0,
			'spam_reasons'   => wp_json_encode( isset( $data['spam_reasons'] ) ? $data['spam_reasons'] : array() ),
			// Written last: a half stored row, on an engine without transactions, is never taken for a double click.
			'submission_key' => null,
			'created_at'     => $now,
			'updated_at'     => $now,
		);
		if ( false === $row['data'] || false === $wpdb->query( 'START TRANSACTION' ) ) {
			return 0;
		}
		// A duplicate key is an expected answer here, not something to print.
		$hidden = $wpdb->suppress_errors( true );
		$ok     = (bool) $wpdb->insert( Install::table( 'entries' ), $row );
		$id     = $ok ? (int) $wpdb->insert_id : 0;
		$ok     = $ok && self::insert_values( $id, $row['form_id'], $data['data'] );
		if ( $ok && ! empty( $data['meta'] ) ) {
			// With the entry or not at all, but never at the price of the message.
			Extras::store( $id, $data['meta'] );
		}
		if ( $ok && ! empty( $data['submission_key'] ) ) {
			$ok = false !== $wpdb->update( Install::table( 'entries' ), array( 'submission_key' => $data['submission_key'] ), array( 'id' => $id ) );
		}
		$ok = $ok && false !== $wpdb->query( 'COMMIT' );
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $id ) {
				$wpdb->delete( Install::table( 'values' ), array( 'entry_id' => $id ) );
				$wpdb->delete( Install::table( 'entries' ), array( 'id' => $id ) );
			}
		}
		$wpdb->suppress_errors( $hidden );
		return $ok ? $id : 0;
	}

	private static function insert_values( $entry_id, $form_id, array $data ) {
		global $wpdb;
		$rows = array();
		foreach ( $data as $key => $value ) {
			if ( ! is_array( $value ) ) {
				$rows[] = array( $key, (string) $value );
				continue;
			}
			$list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			if ( $list && $value && is_array( $value[0] ) ) {
				// Rows of a group: all of them as one text, and each answer under "people.name".
				$rows = array_merge( $rows, self::row_values( $key, $value ) );
				continue;
			}
			if ( ! $list ) {
				$whole = array();
				foreach ( $value as $item ) {
					$whole = array_merge( $whole, array_filter( (array) $item, 'is_scalar' ) );
				}
				$rows[] = array( $key, trim( implode( ' ', $whole ) ) );
			}
			foreach ( $value as $part => $item ) {
				// A row of a table may hold several answers.
				foreach ( (array) $item as $one ) {
					if ( is_scalar( $one ) && '' !== (string) $one ) {
						$rows[] = array( $list ? $key : $key . '.' . $part, (string) $one );
					}
				}
			}
		}
		foreach ( $rows as $row ) {
			if ( '' === $row[1] ) {
				continue;
			}
			$done = $wpdb->insert(
				Install::table( 'values' ),
				array(
					'entry_id'   => $entry_id,
					'form_id'    => $form_id,
					'field_key'  => $row[0],
					'value'      => self::cut( self::storable( 'values', 'value', $row[1] ), 190 ),
					'text_value' => self::storable( 'values', 'text_value', $row[1] ),
				)
			);
			if ( ! $done ) {
				return false;
			}
		}
		return true;
	}

	/** What is searched of the rows of a group: array of { key, text }. */
	private static function row_values( $key, array $rows ) {
		$whole = array();
		$out   = array();
		foreach ( $rows as $row ) {
			foreach ( (array) $row as $sub => $value ) {
				$texts = array();
				foreach ( (array) $value as $item ) {
					$texts = array_merge( $texts, array_filter( (array) $item, 'is_scalar' ) );
				}
				$texts = array_filter( array_map( 'strval', $texts ), 'strlen' );
				$whole = array_merge( $whole, $texts );
				// An address or a name in one piece, several ticks each on its own.
				if ( is_array( $value ) && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
					$texts = array( implode( ' ', $texts ) );
				}
				foreach ( $texts as $text ) {
					$out[] = array( $key . '.' . $sub, $text );
				}
			}
		}
		return array_merge( array( array( $key, implode( ' ', $whole ) ) ), $out );
	}

	/**
	 * The first characters of a text: never half a character, which the database would refuse.
	 * WordPress provides mb_substr() where the extension is missing.
	 */
	public static function cut( $text, $length ) {
		return (string) mb_substr( (string) $text, 0, $length, 'UTF-8' );
	}

	/** One entry with its data and reasons decoded, or null. */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table( 'entries' ), $id ), ARRAY_A );
		return $row ? self::decode( $row ) + array( 'meta' => Extras::read( (int) $row['id'] ) ) : null;
	}

	/** The entry that already holds a submission key, or null. */
	public static function by_key( $key ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE submission_key = %s', Install::table( 'entries' ), $key ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	private static function decode( array $row ) {
		foreach ( array( 'id', 'form_id', 'version', 'user_id', 'spam_score' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		foreach ( array( 'data', 'spam_reasons' ) as $key ) {
			$value       = json_decode( (string) $row[ $key ], true );
			$row[ $key ] = is_array( $value ) ? $value : array();
		}
		return $row;
	}

	/** The e-mail addresses written in an entry. */
	public static function emails( array $entry, array $doc ) {
		$out = array();
		// After the others: the first address is that of who writes.
		$inside = array();
		foreach ( (array) ( isset( $doc['fields'] ) ? $doc['fields'] : array() ) as $field ) {
			$value = isset( $entry['data'][ $field['key'] ] ) ? $entry['data'][ $field['key'] ] : '';
			if ( 'email' === $field['type'] && is_string( $value ) && is_email( $value ) ) {
				$out[] = $value;
			}
			foreach ( Repeater\Rows::fields( $field ) as $inner ) {
				foreach ( 'email' === $inner['type'] ? array_column( Repeater\Rows::filled( $value ), $inner['key'] ) : array() as $one ) {
					if ( is_string( $one ) && is_email( $one ) ) {
						$inside[] = $one;
					}
				}
			}
		}
		return array_merge( $out, $inside );
	}

	/** The form an entry was sent with, falling back to the present one. */
	public static function doc( array $entry ) {
		$doc = Forms::version( $entry['form_id'], $entry['version'] );
		if ( ! $doc ) {
			$form = Forms::get( $entry['form_id'] );
			$doc  = $form ? $form['doc'] : array();
		}
		return $doc;
	}

	/** A value for every field, as conditions expect: a rule on a missing key is false. */
	public static function values( array $doc, array $data ) {
		$values = array();
		foreach ( (array) $doc['fields'] as $field ) {
			$values[ $field['key'] ] = isset( $data[ $field['key'] ] ) ? $data[ $field['key'] ] : '';
		}
		return $values;
	}

	/** As Entry_Search::where(): the conditions of the list and the export. */
	public static function where( array $args ) {
		return Entry_Search::where( $args );
	}

	/** What hooks are given of an entry: never the keys that find it again. */
	public static function shared( $entry ) {
		return is_array( $entry ) ? array_diff_key(
			$entry,
			array(
				'email_hash'     => 1,
				'submission_key' => 1,
			)
		) : $entry;
	}

	/** List of entries: { items, total }, or an error for a filter that is not understood. */
	public static function query( array $args = array() ) {
		$found = Entry_Search::query( $args );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$found['items'] = array_map( array( self::class, 'decode' ), $found['items'] );
		$meta           = Extras::read_many( array_column( $found['items'], 'id' ) );
		foreach ( $found['items'] as &$item ) {
			$item['meta'] = isset( $meta[ $item['id'] ] ) ? $meta[ $item['id'] ] : array();
		}
		return $found;
	}

	/** Number of entries per status. */
	public static function counts( $form = 0 ) {
		return Entry_Search::counts( $form );
	}

	/** As Entry_Search::statistics(). */
	public static function statistics( $form_id, $days ) {
		return Entry_Search::statistics( $form_id, $days );
	}

	/** Change the status only if it still is one of $from. True for the single request that did it. */
	private static function move( $id, array $from, $to ) {
		global $wpdb;
		$in     = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$before = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', Install::table( 'entries' ), $id ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- placeholders only.
		$done = 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s, updated_at = %s WHERE id = %d AND status IN ($in)", array_merge( array( Install::table( 'entries' ), $to, current_time( 'mysql', true ), $id ), $from ) ) );
		if ( $done && $before !== $to ) {
			if ( in_array( $before, array( 'spam', 'trash' ), true ) && ! in_array( $to, array( 'spam', 'trash' ), true ) ) {
				Unique::returned( (int) $id );
			}
			Hooks::action( 'liberonda_forms_entry_status_changed', (int) $id, $to, $before );
		}
		return $done;
	}

	/** The owner's verdict: spam, or good. Good lets a held entry through and takes it out of spam. */
	public static function judge( $id, $spam ) {
		$entry = self::get( $id );
		if ( ! $entry ) {
			return false;
		}
		if ( $spam ) {
			return 'spam' === $entry['status'] || self::reject( $id );
		}
		if ( 'quarantine' === $entry['status'] ) {
			return self::release( $id );
		}
		if ( 'spam' === $entry['status'] && ! self::set_status( $id, 'read' ) ) {
			return false;
		}
		$entry = self::get( $id );
		// Held before it was marked: it went back to quarantine.
		if ( 'quarantine' === $entry['status'] ) {
			return self::release( $id );
		}
		self::vote( $entry, false );
		return true;
	}

	/** Whether the entry went to quarantine and was never let through. */
	private static function held( $id ) {
		global $wpdb;
		$last = $wpdb->get_var( $wpdb->prepare( "SELECT text FROM %i WHERE entry_id = %d AND kind = 'event' AND text IN ('quarantined','released') ORDER BY id DESC LIMIT 1", Install::table( 'notes' ), $id ) );
		return 'quarantined' === $last;
	}

	/**
	 * Change the status. Leaving the quarantine for the inbox releases the entry.
	 * A held entry that comes back from the archive or the trash returns to quarantine.
	 */
	public static function set_status( $id, $status ) {
		$entry = self::get( $id );
		if ( ! $entry || ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}
		if ( $status === $entry['status'] ) {
			return true;
		}
		$inbox = 'new' === $status || 'read' === $status;
		if ( 'quarantine' === $entry['status'] && $inbox ) {
			return self::release( $id ) && ( 'new' === $status || self::move( $id, array( 'new' ), $status ) );
		}
		if ( 'spam' === $status ) {
			return self::reject( $id );
		}
		if ( $inbox && self::held( $id ) ) {
			$status = 'quarantine';
		}
		if ( ! self::move( $id, array( $entry['status'] ), $status ) ) {
			return false;
		}
		// Opening a message says nothing about it: only putting it away does.
		if ( 'archived' === $status && ! self::held( $id ) ) {
			self::vote( $entry, false );
		} elseif ( 'spam' === $entry['status'] && 'trash' !== $status ) {
			self::vote( $entry, null );
		}
		return true;
	}

	/**
	 * One vote of each entry in the word filter, replaced when the verdict changes.
	 *
	 * @param array     $entry Entry.
	 * @param bool|null $spam  True for spam, false for good, null to take the vote back.
	 */
	private static function vote( array $entry, $spam ) {
		global $wpdb;
		$table = Install::table( 'notes' );
		$lock  = 'vote' . $entry['id'];
		if ( ! Spam\Counter::lock( $lock ) ) {
			return;
		}
		$old  = explode( ':', (string) $wpdb->get_var( $wpdb->prepare( "SELECT text FROM %i WHERE entry_id = %d AND kind = 'vote' LIMIT 1", $table, $entry['id'] ) ) );
		$mark = Spam\Words::mark();
		// A vote cast with another secret is not in the table any more.
		$had = isset( $old[1] ) && $old[1] === $mark ? 'spam' === $old[0] : null;
		if ( $had !== $spam && Settings::get( 'spam.learn' ) ) {
			$doc = self::doc( $entry );
			if ( null !== $had ) {
				Spam\Guard::learn( $doc, $entry['data'], $had, -1 );
			}
			$wpdb->delete(
				$table,
				array(
					'entry_id' => (int) $entry['id'],
					'kind'     => 'vote',
				)
			);
			if ( null !== $spam ) {
				Spam\Guard::learn( $doc, $entry['data'], $spam );
				$wpdb->insert(
					$table,
					array(
						'entry_id'   => (int) $entry['id'],
						'user_id'    => 0,
						'kind'       => 'vote',
						'text'       => ( $spam ? 'spam:' : 'good:' ) . $mark,
						'created_at' => current_time( 'mysql', true ),
					)
				);
			}
		}
		Spam\Counter::unlock( $lock );
	}

	/** Whether the entry was held when it arrived and was never delivered since. */
	private static function undelivered( $id ) {
		global $wpdb;
		$notes = $wpdb->get_col( $wpdb->prepare( "SELECT text FROM %i WHERE entry_id = %d AND kind = 'event' AND text IN ('quarantined','released')", Install::table( 'notes' ), $id ) );
		return in_array( 'quarantined', $notes, true ) && ! in_array( 'released', $notes, true );
	}

	/** Quarantine to inbox: a message held on arrival has its mail and hooks now, once; the filter learns. */
	public static function release( $id ) {
		if ( ! self::move( $id, array( 'quarantine' ), 'new' ) ) {
			return false;
		}
		// An entry that was accepted and later moved here by hand has had all of it already.
		$first = self::undelivered( $id );
		self::note( $id, 'released', 'event' );
		$entry = self::get( $id );
		$doc   = self::doc( $entry );
		self::vote( $entry, false );
		if ( $first ) {
			Submission::deliver( $entry, $doc, true );
		}
		Hooks::action( 'liberonda_forms_entry_released', self::shared( $entry ), $doc );
		return true;
	}

	/** Mark as spam and teach the filter. */
	public static function reject( $id ) {
		if ( ! self::move( $id, array( 'new', 'read', 'archived', 'quarantine', 'trash' ), 'spam' ) ) {
			return false;
		}
		$entry = self::get( $id );
		self::vote( $entry, true );
		return true;
	}

	/** Replace some values of an entry, and their searchable copies. */
	public static function update_values( $id, array $values ) {
		global $wpdb;
		$entry = self::get( $id );
		if ( ! $entry ) {
			return false;
		}
		$doc    = self::doc( $entry );
		$values = Calculations::kept( $doc, $entry['data'], $values );
		$data   = array_merge( $entry['data'], $values );
		$mail = self::emails( array( 'data' => $data ), $doc );
		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->update(
			Install::table( 'entries' ),
			array(
				'data'       => wp_json_encode( (object) $data ),
				'email_hash' => self::email_hash( $mail ? $mail[0] : '' ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
		$ok = $ok && false !== $wpdb->delete( Install::table( 'values' ), array( 'entry_id' => (int) $id ) );
		$ok = $ok && self::insert_values( (int) $id, $entry['form_id'], $data );
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
		} else {
			$wpdb->query( 'COMMIT' );
			Hooks::action( 'liberonda_forms_entry_updated', (int) $id, self::shared( self::get( $id ) ), array_keys( $values ) );
		}
		return $ok;
	}

	/** Remove an entry with its values, notes and mail. */
	public static function delete( $id ) {
		global $wpdb;
		$entry = self::get( $id );
		// A page token that sent a message stays spent when the message is gone.
		if ( $entry && ! empty( $entry['submission_key'] ) ) {
			$left = strtotime( $entry['created_at'] . ' UTC' ) + Submission::TOKEN_AGE - time();
			if ( $left > 0 ) {
				set_transient( 'liberonda_forms_spent_' . $entry['submission_key'], 1, $left );
			}
		}
		foreach ( array( 'values', 'notes', 'mail', 'jobs' ) as $table ) {
			if ( false === $wpdb->delete( Install::table( $table ), array( 'entry_id' => (int) $id ) ) ) {
				return false;
			}
		}
		Mailer::forget( $id );
		Integrations::forget_entry( $id );
		$done = (bool) $wpdb->delete( Install::table( 'entries' ), array( 'id' => (int) $id ) );
		if ( $done ) {
			Hooks::action( 'liberonda_forms_entry_deleted', (int) $id, self::shared( $entry ) );
		}
		return $done;
	}

	/** Add a note or an event to an entry. */
	public static function note( $id, $text, $kind = 'note', $user_id = null ) {
		global $wpdb;
		$wpdb->insert(
			Install::table( 'notes' ),
			array(
				'entry_id'   => (int) $id,
				'user_id'    => null === $user_id ? get_current_user_id() : (int) $user_id,
				'kind'       => 'event' === $kind ? 'event' : 'note',
				'text'       => self::storable( 'notes', 'text', $text ),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Notes of an entry, oldest first. */
	public static function notes( $id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d AND kind NOT IN ( \'vote\', \'meta\', \'optin\', \'after\', \'approval\' ) ORDER BY id', Install::table( 'notes' ), $id ), ARRAY_A );
	}
}
