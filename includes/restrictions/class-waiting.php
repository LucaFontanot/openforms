<?php
/**
 * The waiting list.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Notifications;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Submission_Record;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, read as they are now.

/**
 * An entry waits while it has the mark "waiting": its e-mails, its services and everything else that
 * follows a message wait with it. Giving a place removes the mark, once, and delivers the entry. The
 * order of the list is the order of the marks.
 *
 * @internal
 */
class Waiting {

	const EVENT = 'liberonda_forms_places_event';

	/** Forms whose places may have become free in this request. */
	private static $due = array();

	/** Entries stored by this request: their visitor is here. */
	private static $fresh = array();

	/** Add hooks. */
	public static function init() {
		add_action( 'liberonda_forms_entry_status_changed', array( self::class, 'moved' ), 5, 3 );
		add_action( 'liberonda_forms_entry_updated', array( self::class, 'updated' ), 10, 3 );
		add_action( 'liberonda_forms_entry_deleted', array( self::class, 'deleted' ), 10, 2 );
		add_action( 'liberonda_forms_form_deleted', array( self::class, 'forget' ) );
		// More places than before.
		add_action( 'liberonda_forms_form_published', array( self::class, 'due' ) );
		add_action( self::EVENT, array( self::class, 'cron' ) );
	}

	/**
	 * Writes a mark.
	 *
	 * @param array  $entry id and form_id.
	 * @param string $kind  waiting, told or browser.
	 * @param string $mark  What is remembered, '' when the kind says it all.
	 */
	public static function mark( array $entry, $kind, $mark = '' ): bool {
		global $wpdb;
		return (bool) $wpdb->insert(
			Install::table( 'marks' ),
			array(
				'entry_id'   => (int) $entry['id'],
				'form_id'    => (int) $entry['form_id'],
				'kind'       => $kind,
				'mark'       => $mark,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Whether an entry has a mark.
	 *
	 * @param int    $entry_id Entry.
	 * @param string $kind     Kind.
	 */
	public static function has( $entry_id, $kind = 'waiting' ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE entry_id = %d AND kind = %s LIMIT 1', Install::table( 'marks' ), $entry_id, $kind ) );
	}

	/**
	 * A new entry, under the lock of the form. One in quarantine gets the same mark: its visitor must
	 * read the same answer, and it counts for nothing until it is released.
	 *
	 * @param array $entry Entry as stored.
	 * @param array $doc   Document.
	 */
	public static function stored( array $entry, array $doc ) {
		self::$fresh[ $entry['id'] ] = true;
		if ( Places::missing( (int) $entry['form_id'], $doc, $entry['data'], (int) $entry['id'] ) ) {
			self::mark( $entry, 'waiting' );
		}
	}

	/**
	 * Whether the delivery of an entry waits for a place. The first time the person is told.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Document.
	 */
	public static function waits( array $entry, array $doc ): bool {
		if ( ! self::has( $entry['id'] ) ) {
			return false;
		}
		if ( ! self::has( $entry['id'], 'told' ) && self::mark( $entry, 'told' ) ) {
			Entries::note( $entry['id'], __( 'On the waiting list: the e-mails wait for a place.', 'liberonda-forms' ), 'event', 0 );
			Notifications::send( $entry, $doc, isset( self::$fresh[ $entry['id'] ] ) ? Counter::client_ip() : '', 'waiting' );
		}

		return true;
	}

	/**
	 * An entry comes into the inbox or leaves it. Runs before a released entry is delivered.
	 *
	 * @param int    $id     Entry.
	 * @param string $to     New status.
	 * @param string $before Old status.
	 */
	public static function moved( $id, $to, $before ) {
		$in  = in_array( $to, Submission_Record::INBOX, true );
		$was = in_array( $before, Submission_Record::INBOX, true );
		if ( $in === $was ) {
			return;
		}
		$entry = Entries::get( $id );
		$doc   = $entry ? Forms::published( $entry['form_id'] ) : null;
		if ( ! $doc || ! Places::sets( $doc ) ) {
			return;
		}
		if ( $in ) {
			self::settle( $entry, $doc );
		}
		self::due( $entry['form_id'] );
	}

	/** Who comes back when all is taken goes on the list, or keeps the place and a note says so. */
	private static function settle( array $entry, array $doc ) {
		$lock = 'limit' . $entry['form_id'];
		if ( ! Counter::lock( $lock, 10 ) ) {
			return;
		}
		try {
			if ( self::has( $entry['id'] ) ) {
				return;
			}
			$missing = Places::missing( $entry['form_id'], $doc, $entry['data'], $entry['id'] );
			if ( ! $missing ) {
				return;
			}
			// What was delivered once has its place: the person was told so.
			$notes = array_column( Entries::notes( $entry['id'] ), 'text' );
			if ( in_array( 'quarantined', $notes, true ) && ! in_array( 'released', $notes, true ) && ! in_array( false, array_column( $missing, 2 ), true ) ) {
				self::mark( $entry, 'waiting' );
				return;
			}
			self::note_over( $entry, $doc, $missing );
		} finally {
			Counter::unlock( $lock );
		}
	}

	private static function note_over( array $entry, array $doc, array $missing ) {
		foreach ( $missing as list( $key, $value ) ) {
			/* translators: %s: name of a choice. */
			Entries::note( $entry['id'], sprintf( __( 'More entries than places: "%s" was full when this entry got it.', 'liberonda-forms' ), Places::label( $doc, $key, $value ) ), 'event', 0 );
		}
	}

	/**
	 * Answers were corrected: another choice may be taken, and the old one is free.
	 *
	 * @param int   $id    Entry.
	 * @param array $entry Entry as it is now.
	 * @param array $keys  Changed fields.
	 */
	public static function updated( $id, $entry, $keys ) {
		$doc = is_array( $entry ) ? Forms::published( $entry['form_id'] ) : null;
		if ( ! $doc || ! array_intersect( (array) $keys, array_keys( Places::sets( $doc ) ) ) || ! in_array( $entry['status'], Submission_Record::INBOX, true ) ) {
			return;
		}
		if ( ! self::has( $id ) ) {
			$sets   = Places::sets( $doc );
			$counts = Places::counts( $entry['form_id'], $sets );
			$over   = array();
			foreach ( Places::chosen( $sets, $entry['data'] ) as list( $key, $value ) ) {
				// This entry is among those counted.
				list( $number ) = Places::count( $counts, $key, $value );
				if ( in_array( $key, (array) $keys, true ) && $number > $sets[ $key ]['limits'][ $value ] ) {
					$over[] = array( $key, $value );
				}
			}
			self::note_over( $entry, $doc, $over );
		}
		self::due( $entry['form_id'] );
	}

	/**
	 * An entry is gone, and its marks with it.
	 *
	 * @param int   $id    Entry.
	 * @param array $entry What it was.
	 */
	public static function deleted( $id, $entry ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'marks' ), array( 'entry_id' => (int) $id ) );
		// Old entries that the retention rule removes were for something that is over.
		if ( is_array( $entry ) && ! doing_action( 'liberonda_forms_daily_event' ) ) {
			self::due( $entry['form_id'] );
		}
	}

	/**
	 * A form is gone.
	 *
	 * @param int $form_id Form.
	 */
	public static function forget( $form_id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'marks' ), array( 'form_id' => (int) $form_id ) );
		wp_clear_scheduled_hook( self::EVENT, array( (int) $form_id ) );
	}

	/**
	 * Places of a form may be free: looked at once, when this request ends. WP-Cron does it if the
	 * process is stopped before.
	 *
	 * @param int $form_id Form.
	 */
	public static function due( $form_id ) {
		$form_id = (int) $form_id;
		if ( isset( self::$due[ $form_id ] ) || ! self::anybody( $form_id ) ) {
			return;
		}
		if ( ! self::$due ) {
			add_action( 'shutdown', array( self::class, 'on_shutdown' ), 90 );
		}
		self::$due[ $form_id ] = true;
		if ( ! wp_next_scheduled( self::EVENT, array( $form_id ) ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::EVENT, array( $form_id ) );
		}
	}

	private static function anybody( $form_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND kind = 'waiting' LIMIT 1", Install::table( 'marks' ), $form_id ) );
	}

	/** The places that became free in this request. */
	public static function on_shutdown() {
		$forms     = array_keys( self::$due );
		self::$due = array();
		foreach ( $forms as $form_id ) {
			try {
				// Somebody else holds the form: the scheduled event tries again.
				if ( null !== self::fill( $form_id ) ) {
					wp_clear_scheduled_hook( self::EVENT, array( $form_id ) );
				}
			} catch ( \Throwable $e ) {
				Submission::log( $e );
			}
		}
	}

	/**
	 * Cron entry point.
	 *
	 * @param int $form_id Form.
	 */
	public static function cron( $form_id = 0 ) {
		try {
			if ( null === self::fill( (int) $form_id ) ) {
				wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::EVENT, array( (int) $form_id ) );
			}
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
	}

	/**
	 * Gives the free places to those who wait, first come first served, where the owner wants it to
	 * happen by itself. Nobody gets a place of a form that is over.
	 *
	 * @param int $form_id Form.
	 * @return int[]|null Entries that got one; null when another request holds the form.
	 */
	public static function fill( $form_id ) {
		$doc  = Forms::published( $form_id );
		$lock = 'limit' . $form_id;
		if ( ! $doc || in_array( Forms::availability( $form_id, $doc )['reason'], array( 'closed', 'late' ), true ) ) {
			return array();
		}
		if ( ! Counter::lock( $lock, 10 ) ) {
			return null;
		}
		$given = array();
		try {
			$sets   = Places::sets( $doc );
			$counts = Places::counts( $form_id, $sets );
			foreach ( self::line( $form_id ) as $id ) {
				$entry = Entries::get( $id );
				$free  = null !== $entry;
				$mine  = $entry ? Places::chosen( $sets, $entry['data'] ) : array();
				foreach ( $mine as list( $key, $value ) ) {
					$free = $free && 'auto' === $sets[ $key ]['waiting'] && Places::free( $sets, $counts, $key, $value ) > 0;
				}
				if ( $free && self::unmark( $id ) ) {
					$given[] = $id;
					$counts  = Places::counts( $form_id, $sets );
				}
			}
		} finally {
			Counter::unlock( $lock );
		}
		foreach ( $given as $id ) {
			self::placed( $id );
		}

		return $given;
	}

	/**
	 * The moment of the e-mails an entry reached by way of the list: "placed", or "" when it never
	 * waited or still does.
	 *
	 * @param int $id Entry.
	 */
	public static function moment( $id ): string {
		return self::has( $id, 'told' ) && ! self::has( $id ) ? 'placed' : '';
	}

	/** Entries of the inbox that wait, in their order. */
	private static function line( $form_id ): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT e.id FROM %i m INNER JOIN %i e ON e.id = m.entry_id WHERE m.form_id = %d AND m.kind = 'waiting' AND e.status IN ('new','read','archived') ORDER BY m.id LIMIT 500", Install::table( 'marks' ), Install::table( 'entries' ), $form_id ) ) );
	}

	/** True for the single request that took the entry off the list. */
	private static function unmark( $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete(
			Install::table( 'marks' ),
			array(
				'entry_id' => (int) $id,
				'kind'     => 'waiting',
			)
		);
	}

	/**
	 * Gives a place by hand, also when all are taken: the owner decides.
	 *
	 * @param int $id Entry.
	 */
	public static function give( $id ): bool {
		$entry = Entries::get( $id );
		if ( ! $entry || ! in_array( $entry['status'], Submission_Record::INBOX, true ) || ! self::unmark( $id ) ) {
			return false;
		}
		self::placed( $id, null );

		return true;
	}

	/** The person has a place: what waited happens now. */
	private static function placed( $id, $user_id = 0 ) {
		$entry = Entries::get( $id );
		if ( ! $entry ) {
			return;
		}
		$doc = Entries::doc( $entry );
		Entries::note( $id, __( 'Got a place from the waiting list.', 'liberonda-forms' ), 'event', $user_id );
		// First the delivery: an address that has to be confirmed is asked for then, and the e-mails
		// that need it wait for that too.
		Submission::deliver( $entry, $doc, true );
		try {
			Notifications::send( $entry, $doc, '', 'placed' );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
	}

	/**
	 * What the page of an entry shows: null when it does not wait.
	 *
	 * @param array $entry Entry.
	 * @return array|null place: its number in the line, choices: what it waits for, free: whether
	 *                    there is room for it now.
	 */
	public static function about( array $entry ) {
		if ( ! self::has( $entry['id'] ) ) {
			return null;
		}
		$doc    = Forms::published( $entry['form_id'] );
		$sets   = $doc ? Places::sets( $doc ) : array();
		$counts = $sets ? Places::counts( $entry['form_id'], $sets ) : array();
		$free   = true;
		$names  = array();
		foreach ( Places::chosen( $sets, $entry['data'] ) as list( $key, $value ) ) {
			$free    = $free && Places::free( $sets, $counts, $key, $value ) > 0;
			$names[] = Places::label( $doc, $key, $value );
		}
		$at = array_search( $entry['id'], self::line( $entry['form_id'] ), true );

		return array(
			'place'   => false === $at ? 0 : $at + 1,
			'choices' => $names,
			'free'    => $free,
		);
	}
}
