<?php
/**
 * What has to happen to payments without anybody asking.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\After\Clean;
use Liberonda\Forms\After\Letter;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Notices get lost and people close the page too early, so open payments are asked about. Runs
 * from WP-Cron every five minutes and stops in time for the next one.
 *
 * @internal
 */
class Worker {

	const EVENT = 'liberonda_forms_payment_event';

	/** Seconds one run may take. */
	const LONGEST = 25;

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::EVENT, array( self::class, 'run' ) );
	}

	/** Make sure the payments are looked at. */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + 90, 'liberonda_forms_five_minutes', self::EVENT );
		}
	}

	/** One round. */
	public static function run() {
		if ( ! Counter::lock( 'payworker' ) ) {
			return;
		}
		try {
			$stop = time() + self::LONGEST;
			$now  = gmdate( 'Y-m-d H:i:s' );
			self::each( Store::unfinished( gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ) ), 'finish', $stop );
			self::each( Store::due( Store::OPEN, 'expires_at', $now ), 'expire', $stop );
			self::each( Store::waiting(), 'visit', $stop );
			self::each( Store::going( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), 'renew', $stop );
			Store::purge( gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) );
		} finally {
			Counter::unlock( 'payworker' );
		}
	}

	private static function each( array $rows, $method, $stop ) {
		foreach ( $rows as $row ) {
			if ( time() >= $stop ) {
				return;
			}
			try {
				self::$method( $row );
			} catch ( \Throwable $e ) {
				Submission::log( $e );
			}
		}
	}

	/** Goes to the end of the line, whatever happens next. */
	private static function touch( array $row ) {
		Store::change( $row['id'], array() );
	}

	private static function finish( array $row ) {
		self::touch( $row );
		Arrival::settle( $row );
		Arrival::hand_over( $row );
		Arrival::tell( $row['id'], 'paid' );
	}

	private static function renew( array $row ) {
		self::touch( $row );
		Subscriptions::sync( $row );
	}

	private static function visit( array $row ) {
		self::touch( $row );
		$row = Flow::attempts( $row ) ? Flow::look( $row ) : $row;
		if ( ! is_wp_error( $row ) && in_array( $row['state'], Store::OPEN, true ) ) {
			self::remind( $row );
		}
	}

	/** One e-mail to somebody who did not pay yet, when the form asks for it. */
	private static function remind( array $row ) {
		$entry = Entries::get( $row['entry_id'] );
		if ( ! $entry || isset( $row['details']['reminded'] ) || in_array( $entry['status'], Arrival::QUIET, true ) ) {
			return;
		}
		$doc  = Entries::doc( $entry );
		$set  = Form_Settings::of( $doc );
		$made = (int) strtotime( $row['created_at'] . ' UTC' );
		$ends = (int) strtotime( $row['expires_at'] . ' UTC' );
		if ( empty( $set['remind'] ) || $made + $set['remind'] * HOUR_IN_SECONDS > time() || $ends <= time() ) {
			return;
		}
		// Written down first: no reminder is better than many.
		if ( ! Store::change( $row['id'], array( 'details' => array( 'reminded' => time() ) + $row['details'] ), Store::OPEN ) ) {
			return;
		}
		$url  = Page::url( $row );
		$cost = Units::show( $row['amount'], $row['currency'], $entry['lang'] );
		Letter::send(
			$entry,
			$doc,
			Clean::address( $doc, $entry, $set['email_field'] ),
			'payment',
			static function ( array $local ) use ( $url, $cost, $ends ) {
				return array(
					/* translators: %s: title of a form. */
					'subject' => sprintf( __( 'Your payment is still open: %s', 'liberonda-forms' ), \Liberonda\Forms\Merge_Tags::plain( (string) $local['title'] ) ),
					/* translators: 1: amount, 2: date. */
					'html'    => '<p>' . esc_html( sprintf( __( 'We have your answers, but not your payment of %1$s yet. You can pay until %2$s.', 'liberonda-forms' ), $cost, wp_date( get_option( 'date_format' ), $ends ) ) ) . '</p><p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Pay now', 'liberonda-forms' ) . '</a></p><p>' . esc_html__( 'If you have paid meanwhile, or changed your mind, you do not have to do anything.', 'liberonda-forms' ) . '</p>',
				);
			}
		);
	}

	/** The time is over: one last question, then it is closed. Money that arrives later is still found. */
	private static function expire( array $row ) {
		if ( Flow::attempts( $row ) ) {
			$seen = Flow::look( $row );
			if ( is_wp_error( $seen ) && (int) strtotime( $row['expires_at'] . ' UTC' ) > time() - DAY_IN_SECONDS ) {
				return;
			}
			$row = is_wp_error( $seen ) ? Store::get( $row['id'] ) : $seen;
		}
		if ( ! $row || (int) strtotime( $row['expires_at'] . ' UTC' ) > time() || ! Store::change( $row['id'], array( 'state' => 'expired' ), Store::OPEN ) ) {
			return;
		}
		Arrival::note( $row, __( 'The time to pay is over and nothing arrived.', 'liberonda-forms' ) );
		$entry = Entries::get( $row['entry_id'] );
		$set   = $entry ? Form_Settings::of( Entries::doc( $entry ) ) : array();
		if ( $entry && isset( $set['unpaid'] ) && 'trash' === $set['unpaid'] && in_array( $entry['status'], array( 'new', 'read', 'archived' ), true ) ) {
			$now = Store::get( $row['id'] );
			Store::change( $row['id'], array( 'details' => array( 'trashed' => true ) + $now['details'] ) );
			Entries::set_status( $entry['id'], 'trash' );
		}
		/**
		 * Fires when nobody paid in time.
		 *
		 * @param array $payment Payment.
		 */
		Hooks::action( 'liberonda_forms_payment_expired', Arrival::shared( Store::get( $row['id'] ) ) );
	}
}
