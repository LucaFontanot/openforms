<?php
/**
 * Queue of e-mails, sent through wp_mail().
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a queue of its own, claimed row by row.

/**
 * A message is written down first and sent after the visitor has the answer.
 */
class Mailer {

	/** Minutes to wait after each failed attempt; then the message is given up. */
	const DELAYS = array( 5, 30, 120, 720 );

	/** Option that keeps the messages the table did not accept. */
	const SPILL = Mail_Spill::OPTION;

	/** What one request may spend sending while the visitor's connection is still open. */
	const INLINE_LIMIT  = 20;
	const INLINE_BUDGET = 4;

	/** Seconds the reply to a whole message gets for a visitor, and the two limits where nobody waits. */
	const REPLY_WAIT = 8;
	const CRON_LIMIT = 60;
	const CRON_REPLY = 120;

	/** Set for some minutes after the mail server could not be reached. */
	const DOWN = 'liberonda_forms_mail_down';

	/** @var int[] Rows written by this request. */
	private static $mine = array();

	private static $pending = false;

	/** Add hooks. */
	public static function init() {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( 'liberonda_forms_mail_event', array( self::class, 'cron' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'liberonda_forms_daily_event', Hooks::safe( array( self::class, 'digest' ) ), 20 );
		Mail_Cron::init();
	}

	/** The five minute interval. */
	public static function schedules( $schedules ) {
		$schedules['liberonda_forms_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes', 'liberonda-forms' ),
		);
		return $schedules;
	}

	/** Make sure the queue is looked at. */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'liberonda_forms_mail_event' ) ) {
			wp_schedule_event( time() + 60, 'liberonda_forms_five_minutes', 'liberonda_forms_mail_event' );
		}
	}

	/** An address that can safely go in a header, or ''. */
	public static function address( $email ) {
		$email = is_string( $email ) ? trim( $email ) : '';
		$email = Email_Address::stored( $email );
		return '' !== $email && ! preg_match( '/[\x00-\x20,;<>"]/', $email ) && is_email( $email ) ? $email : '';
	}

	/** A text as one line. */
	public static function line( $text ) {
		return trim( preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) $text ) );
	}

	/**
	 * Write a message into the queue.
	 *
	 * @param array $mail { entry_id, form_id, kind, recipient, subject, body_html, body_text, headers, status,
	 *                    source: id of the notification, next_at: when it leaves (UTC), attach: see Mail_Attachments }.
	 * @return int Id, 0 when refused or when it is kept to be written again later.
	 */
	public static function queue( array $mail ) {
		$id = self::write( $mail );
		if ( null === $id ) {
			return 0;
		}
		if ( ! $id ) {
			// A test message is asked for by a person who sees that it failed.
			if ( ! isset( $mail['kind'] ) || 'test' !== $mail['kind'] ) {
				Mail_Spill::add( $mail );
			}
			return 0;
		}
		self::$mine[] = $id;
		Hooks::action( 'liberonda_forms_mail_queued', $id, self::summary( self::get( $id ) ) );
		if ( ! isset( $mail['status'] ) || 'queued' === $mail['status'] ) {
			self::later();
		}
		return $id;
	}

	/**
	 * Insert one row.
	 *
	 * @param array $mail As for queue().
	 * @return int|null Id, 0 when the table refused it, null when there is nothing to write.
	 */
	public static function write( array $mail ) {
		global $wpdb;
		$recipient = self::address( isset( $mail['recipient'] ) ? $mail['recipient'] : '' );
		$status    = isset( $mail['status'] ) && in_array( $mail['status'], array( 'held', 'failed' ), true ) ? $mail['status'] : 'queued';
		// Without an address a row only says that nothing could be sent.
		if ( ! $recipient && 'failed' !== $status ) {
			return null;
		}
		$now    = current_time( 'mysql', true );
		$due    = isset( $mail['next_at'] ) && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', (string) $mail['next_at'] ) ? $mail['next_at'] : $now;
		$hidden = $wpdb->suppress_errors( true );
		$done   = $wpdb->insert(
			Install::table( 'mail' ),
			array(
				'entry_id'   => isset( $mail['entry_id'] ) ? (int) $mail['entry_id'] : 0,
				'form_id'    => isset( $mail['form_id'] ) ? (int) $mail['form_id'] : 0,
				'kind'       => isset( $mail['kind'] ) ? $mail['kind'] : 'notification',
				'recipient'  => $recipient,
				'subject'    => Entries::storable( 'mail', 'subject', self::line( isset( $mail['subject'] ) ? $mail['subject'] : '' ) ),
				'body_html'  => Entries::storable( 'mail', 'body_html', isset( $mail['body_html'] ) ? $mail['body_html'] : '' ),
				'body_text'  => Entries::storable( 'mail', 'body_text', isset( $mail['body_text'] ) ? $mail['body_text'] : '' ),
				'headers'    => wp_json_encode( array_map( array( self::class, 'line' ), isset( $mail['headers'] ) ? array_values( $mail['headers'] ) : array() ) ),
				'status'     => $status,
				'attempts'   => 0,
				'last_error' => isset( $mail['error'] ) ? self::line( $mail['error'] ) : '',
				'next_at'    => max( $due, $now ),
				'created_at' => $now,
				'source'     => isset( $mail['source'] ) ? substr( (string) $mail['source'], 0, 20 ) : '',
				'attach'     => Mail_Attachments::stored( isset( $mail['attach'] ) ? $mail['attach'] : array() ),
			)
		);
		$wpdb->suppress_errors( $hidden );
		return $done ? (int) $wpdb->insert_id : 0;
	}

	/** Drop the waiting messages of a deleted entry. */
	public static function forget( $entry_id ) {
		Mail_Spill::forget_entry( $entry_id );
	}

	/** Send what was queued once the visitor has the answer. */
	public static function later() {
		if ( ! self::$pending && Submission::filtered( 'liberonda_forms_send_after_response', true ) ) {
			self::$pending = true;
			add_action( 'shutdown', array( self::class, 'on_shutdown' ), 100 );
		}
	}

	/**
	 * Leave the mail to WP-Cron only when it is known to run. Otherwise send it now,
	 * after closing the connection where the server allows it.
	 */
	public static function on_shutdown() {
		self::$pending = false;
		if ( Submission::filtered( 'liberonda_forms_mail_in_background', Mail_Cron::background() ) ) {
			// Its own arguments: WordPress would refuse a copy of the recurring event.
			wp_schedule_single_event( time(), 'liberonda_forms_mail_event', array( 'now' ) );
			spawn_cron();
			return;
		}
		ignore_user_abort( true );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		Mail_Cron::ask();
		// One such run at a time: the others' messages stay queued for it or for later.
		if ( Spam\Counter::lock( 'mailrun', 0 ) ) {
			try {
				self::run( self::INLINE_LIMIT, self::INLINE_BUDGET );
			} finally {
				Spam\Counter::unlock( 'mailrun' );
			}
		}
	}

	/** Cron entry point. */
	public static function cron() {
		self::run( 50 );
	}

	/**
	 * Send due messages: those of this request first, then the others, until none is left.
	 *
	 * @param int $limit  Most messages.
	 * @param int $budget Seconds a visitor's request may spend, 0 where nobody waits.
	 * @return int How many were accepted by the site.
	 */
	public static function run( $limit = 20, $budget = 0 ) {
		global $wpdb;
		$start = microtime( true );
		$table = Install::table( 'mail' );
		self::reclaim();
		$sent  = 0;
		$tried = array();
		$until = $budget ? $start + $budget : 0;
		$batch = function ( array $ids ) use ( &$sent, &$tried, $limit, $budget, $until ) {
			foreach ( $ids as $id ) {
				$left = $budget ? $until - microtime( true ) : 0;
				// A server that just could not be reached is not waited for by the next visitors.
				if ( count( $tried ) >= $limit || ( $budget && ( $left < 1 || get_transient( self::DOWN ) ) ) ) {
					return false;
				}
				$tried[ (int) $id ] = true;
				$sent              += self::send( (int) $id, $budget ? max( 1, (int) ceil( $left ) ) : 0 ) ? 1 : 0;
			}
			return (bool) $ids;
		};
		if ( self::$mine ) {
			$marks = implode( ',', array_fill( 0, count( self::$mine ), '%d' ) );
			$due   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'queued' AND next_at <= %s AND id IN ( $marks ) ORDER BY id", array_merge( array( $table, current_time( 'mysql', true ) ), self::$mine ) ) ); // phpcs:ignore WordPress.DB
			$batch( array_map( 'intval', $due ) );
		}
		Mail_Spill::retry( $until );
		// Asked again each time: what was queued meanwhile does not wait for another visit.
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'queued' AND next_at <= %s ORDER BY next_at, id LIMIT %d", $table, current_time( 'mysql', true ), $limit ) );
			$ids = array_values( array_diff( array_map( 'intval', $ids ), array_keys( $tried ) ) );
		} while ( $batch( $ids ) );
		return $sent;
	}

	/** A process that died while sending leaves its row behind; it counts as a failed attempt. */
	private static function reclaim() {
		global $wpdb;
		$table = Install::table( 'mail' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'sending' AND next_at <= %s", $table, current_time( 'mysql', true ) ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$handed = 0 === strpos( (string) $row['last_error'], Mail_Delivery::UNSURE );
			$left   = ! $handed && (int) $row['attempts'] <= count( self::DELAYS );
			$error  = ( $handed ? Mail_Delivery::UNSURE : '' ) . __( 'The process that was sending it was stopped.', 'liberonda-forms' );
			$set   = array(
				'status'     => $left ? 'queued' : 'failed',
				'last_error' => $error,
			);
			if ( self::settle( $row, $set ) && ! $left ) {
				Hooks::action( 'liberonda_forms_mail_failed', (int) $row['id'], self::summary( $row ), $error, true );
			}
		}
	}

	/** Write how a claim ended, unless the row was taken back and claimed again meanwhile. */
	private static function settle( array $row, array $set, array $where = array( 'status' => 'sending' ) ) {
		global $wpdb;
		return 1 === $wpdb->update(
			Install::table( 'mail' ),
			$set,
			$where + array(
				'id'       => (int) $row['id'],
				'attempts' => (int) $row['attempts'],
			)
		);
	}

	/** Claim one row and send it. The claim is a single statement, so two runs never send twice. */
	private static function send( $id, $timeout = 0 ) {
		global $wpdb;
		$table = Install::table( 'mail' );
		$now   = current_time( 'mysql', true );
		$until = gmdate( 'Y-m-d H:i:s', time() + 10 * MINUTE_IN_SECONDS );
		if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'sending', attempts = attempts + 1, next_at = %s WHERE id = %d AND status = 'queued' AND next_at <= %s", $table, $until, $id, $now ) ) ) {
			return false;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		if ( ! $row ) {
			return false;
		}
		$began = microtime( true );
		// Written before the message leaves: a process that dies from here on must not send it again.
		$handing = static function () use ( $row ) {
			self::settle( $row, array( 'last_error' => Mail_Delivery::UNSURE . __( 'The process that was sending it was stopped.', 'liberonda-forms' ) ) );
		};
		$out     = Mail_Delivery::send( $row, $timeout, $handing );
		$error   = $out['error'];
		$unsure  = $out['unsure'];
		if ( '' === $error ) {
			if ( get_transient( self::DOWN ) ) {
				delete_transient( self::DOWN );
			}
			Mail_Attachments::note( $row, $out['missing'] );
			// Also when the row was taken back but not claimed again: it has left and must not leave twice.
			self::settle(
				$row,
				array(
					'status'     => 'sent',
					'sent_at'    => current_time( 'mysql', true ),
					/* translators: %s: e-mail addresses. */
					'last_error' => $out['refused'] ? Entries::cut( Mail_Delivery::PARTLY . sprintf( __( 'The server refused these addresses, so they did not get it: %s', 'liberonda-forms' ), implode( ', ', $out['refused'] ) ), 500 ) : '',
				),
				array()
			);
			Hooks::action( 'liberonda_forms_mail_sent', $id, self::summary( $row ) );
			return true;
		}
		// The server, not this message, is at fault: it could not be reached or did not answer.
		if ( preg_match( '/connect|timed? ?out|instantiate mail/i', $error ) || ( $timeout && microtime( true ) - $began >= $timeout ) ) {
			set_transient( self::DOWN, 1, 5 * MINUTE_IN_SECONDS );
		}
		$try  = (int) $row['attempts'];
		$left = ! $unsure && $try <= count( self::DELAYS );
		if ( $unsure ) {
			$error = Mail_Delivery::UNSURE . __( 'The mail server did not confirm that it took the message. It may have been delivered, so it is not sent again by itself.', 'liberonda-forms' ) . ' ' . $error;
		}
		$set = array(
			'status'     => $left ? 'queued' : 'failed',
			'next_at'    => gmdate( 'Y-m-d H:i:s', time() + MINUTE_IN_SECONDS * ( $left ? self::DELAYS[ $try - 1 ] : 0 ) ),
			'last_error' => Entries::cut( $error, 500 ),
		);
		if ( self::settle( $row, $set ) ) {
			Hooks::action( 'liberonda_forms_mail_failed', $id, self::summary( $row ), $error, ! $left );
		}
		return false;
	}

	/** What the hooks say about a message. */
	private static function summary( $row ) {
		$out = array();
		foreach ( array( 'id', 'entry_id', 'form_id', 'attempts' ) as $key ) {
			$out[ $key ] = isset( $row[ $key ] ) ? (int) $row[ $key ] : 0;
		}
		foreach ( array( 'kind', 'recipient', 'subject' ) as $key ) {
			$out[ $key ] = isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
		}
		return $out;
	}

	/** Try a message again from the start. */
	public static function resend( $id ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, next_at = %s, last_error = '' WHERE id = %d AND recipient <> '' AND status IN ('sent','failed','queued')", Install::table( 'mail' ), current_time( 'mysql', true ), $id ) );
		$row = self::get( $id );
		if ( false === $done || ! $row || '' === $row['recipient'] ) {
			return false;
		}
		self::later();
		return true;
	}

	/** One row of the queue. */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table( 'mail' ), $id ), ARRAY_A );
	}

	/**
	 * The log, without the bodies.
	 *
	 * @param array $args entry, form, status, kind, search, page, per_page.
	 * @return array items, total.
	 */
	public static function log( array $args = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array( Install::table( 'mail' ) );
		if ( ! empty( $args['entry'] ) ) {
			$where[]  = 'entry_id = %d';
			$params[] = (int) $args['entry'];
		}
		if ( ! empty( $args['status'] ) && is_string( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['form'] ) ) {
			$where[]  = 'form_id = %d';
			$params[] = (int) $args['form'];
		}
		if ( ! empty( $args['kind'] ) && is_string( $args['kind'] ) ) {
			$where[]  = 'kind = %s';
			$params[] = $args['kind'];
		}
		if ( ! empty( $args['search'] ) && is_string( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( $args['search'] ) ) . '%';
			$where[]  = '( recipient LIKE %s OR subject LIKE %s )';
			$params[] = $like;
			$params[] = $like;
		}
		$where    = implode( ' AND ', $where );
		$per_page = max( 1, min( 200, ! empty( $args['per_page'] ) ? (int) $args['per_page'] : 50 ) );
		$offset   = ( max( 1, ! empty( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- conditions are literals with their placeholders.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $params ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, entry_id, form_id, kind, source, recipient, subject, status, attempts, last_error, next_at, created_at, sent_at FROM %i WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable
		$late = gmdate( 'Y-m-d H:i:s', time() - Mail_Cron::LATE );
		foreach ( $rows as &$row ) {
			$row['recipient'] = Email_Address::readable( $row['recipient'] );
			$row['explain']   = 'failed' === $row['status'] || '' !== $row['last_error'] ? Mail_Check::explain( $row['last_error'] ) : '';
			// The log says why a message is still there.
			if ( 'queued' === $row['status'] && '' === $row['last_error'] && $row['next_at'] <= $late ) {
				$row['last_error'] = Mail_Cron::reason();
			}
			foreach ( array( 'id', 'entry_id', 'form_id', 'attempts' ) as $key ) {
				$row[ $key ] = (int) $row[ $key ];
			}
		}
		return array(
			'items' => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * The HTML mail around a content.
	 *
	 * @param string     $title     Subject.
	 * @param string     $content   HTML.
	 * @param string     $lang      Locale.
	 * @param string     $footer    One more line under the card.
	 * @param array|null $look      Tokens of Mail_Themes::resolve(); the brand of the site when null.
	 * @param string     $preheader Words the inbox shows after the subject.
	 */
	public static function page( $title, $content, $lang, $footer = '', $look = null, $preheader = '' ) {
		return Receipt::template(
			'email',
			array(
				'title'     => $title,
				'content'   => $content,
				'footer'    => $footer,
				'preheader' => $preheader,
				'look'      => $look ? $look : Mail_Themes::resolve(),
				'lang'      => str_replace( '_', '-', $lang ? $lang : get_locale() ),
				'rtl'       => (bool) Languages::is_rtl( $lang ? $lang : get_locale() ),
			)
		);
	}

	/** Once a day, tell the owner that something waits in quarantine. */
	public static function digest() {
		global $wpdb;
		if ( 'daily' !== Settings::get( 'spam.digest' ) ) {
			return false;
		}
		$since = (string) get_option( 'liberonda_forms_digest_last', '' );
		$rows  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, MAX(id) top FROM %i WHERE status = 'quarantine' AND id > %d", Install::table( 'entries' ), (int) $since ), ARRAY_A );
		if ( ! $rows || ! $rows['n'] ) {
			return false;
		}
		update_option( 'liberonda_forms_digest_last', (int) $rows['top'], false );
		/* translators: %d: number of messages. */
		$text    = sprintf( _n( '%d new entry is waiting in quarantine.', '%d new entries are waiting in quarantine.', (int) $rows['n'], 'liberonda-forms' ), (int) $rows['n'] );
		$link    = admin_url( 'admin.php?page=liberonda-forms-entries&status=quarantine' );
		$subject = sprintf( '%s: %s', wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ), $text );
		return (bool) self::queue(
			array(
				'kind'      => 'digest',
				'recipient' => get_option( 'admin_email' ),
				'subject'   => $subject,
				'body_html' => self::page( $subject, '<p>' . esc_html( $text ) . '</p><p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Read them', 'liberonda-forms' ) . '</a></p>', get_locale() ),
				'body_text' => $text . "\n" . $link,
			)
		);
	}

	/** Send a test message now. Returns the queue row. */
	public static function test( $to ) {
		$subject = __( 'Test message from Liberonda Forms', 'liberonda-forms' );
		$text    = __( 'If you can read this, the site accepts and sends e-mail.', 'liberonda-forms' );
		return self::try_now(
			array(
				'kind'      => 'test',
				'recipient' => $to,
				'subject'   => $subject,
				'body_html' => self::page( $subject, '<p>' . esc_html( $text ) . '</p>', get_locale() ),
				'body_text' => $text,
			)
		);
	}

	/** Send one message while a person of the panel waits. Returns the queue row, null when it was refused. */
	public static function try_now( array $mail ) {
		$id = self::queue( $mail );
		if ( ! $id ) {
			return null;
		}
		self::send( $id );
		return self::get( $id );
	}
}
