<?php
/**
 * What happens when a payment changes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Notifications;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * The entry that waited goes on its way, people are told, other plugins are called. None of it can
 * change what is known about the money.
 *
 * @internal
 */
class Arrival {

	/** Entries in these states are not spoken about. */
	const QUIET = array( 'quarantine', 'spam', 'trash' );

	/** Add hooks. */
	public static function init() {
		add_action( 'liberonda_forms_entry_released', array( self::class, 'released' ), 20, 1 );
		add_action( 'liberonda_forms_entry_status_changed', array( self::class, 'moved' ), 20, 3 );
	}

	/** A payment as other plugins get it. */
	public static function shared( array $row ): array {
		return array(
			'id'           => $row['id'],
			'uid'          => $row['uid'],
			'entry_id'     => $row['entry_id'],
			'form_id'      => $row['form_id'],
			'parent_id'    => $row['parent_id'],
			'kind'         => $row['kind'],
			'provider'     => $row['provider'],
			'mode'         => $row['mode'],
			'state'        => $row['state'],
			'currency'     => $row['currency'],
			'amount'       => Units::decimal( $row['amount'], $row['currency'] ),
			'refunded'     => Units::decimal( $row['refunded'], $row['currency'] ),
			'reference'    => Flow::reference( $row ),
			'charge'       => $row['charge'],
			'subscription' => $row['subscription'],
			'code'         => $row['code'],
			'paid_at'      => $row['paid_at'],
		);
	}

	/**
	 * The events of one answer.
	 *
	 * @param int   $id     Payment.
	 * @param array $events Event => what it is about.
	 */
	public static function after( $id, array $events ) {
		foreach ( $events as $event => $about ) {
			$row = Store::get( $id );
			if ( ! $row ) {
				return;
			}
			if ( 'paid' === $event ) {
				self::paid( $row, $about );
			} elseif ( 'processing' === $event ) {
				self::note( $row, __( 'The payment is on its way: the provider is still working on it.', 'liberonda-forms' ) );
				self::tell( $id, 'unpaid' );
			} elseif ( 'failed' === $event ) {
				$why = isset( $row['details']['error'] ) ? $row['details']['error'] : '';
				/* translators: %s: reason given by the provider. */
				self::note( $row, '' === $why ? __( 'The payment did not succeed.', 'liberonda-forms' ) : sprintf( __( 'The payment did not succeed: %s', 'liberonda-forms' ), $why ) );
				self::tell( $id, 'failed' );
				/**
				 * Fires when a try to pay failed. The person can try again.
				 *
				 * @param array $payment Payment.
				 */
				Hooks::action( 'liberonda_forms_payment_failed', self::shared( $row ) );
			} elseif ( 'review' === $event ) {
				/* translators: %s: reason. */
				self::note( $row, sprintf( __( 'The payment needs your attention, nothing was sent: %s', 'liberonda-forms' ), $about ) );
				/**
				 * Fires when money arrived that is not what was asked for.
				 *
				 * @param array  $payment Payment.
				 * @param string $why     What is wrong.
				 */
				Hooks::action( 'liberonda_forms_payment_review', self::shared( $row ), $about );
			} elseif ( 'double' === $event ) {
				/* translators: 1: amount, 2: provider. */
				self::note( $row, sprintf( __( 'This was paid twice: %1$s arrived again through %2$s. You can give it back from the page Payments.', 'liberonda-forms' ), Units::show( $about['amount'], $about['currency'], get_locale() ), Gateways::name( $about['provider'] ) ) );
				/**
				 * Fires when somebody paid the same thing again.
				 *
				 * @param array $double  The payment that is too much.
				 * @param array $payment The first one.
				 */
				Hooks::action( 'liberonda_forms_payment_double', self::shared( $about ), self::shared( $row ) );
			} elseif ( 'refunded' === $event ) {
				self::refunded( $row, $about );
			}
		}
	}

	/** The money is there. */
	private static function paid( array $row, $before ) {
		/* translators: 1: amount, 2: way to pay. */
		self::note( $row, sprintf( __( 'Paid: %1$s, %2$s.', 'liberonda-forms' ), Units::show( $row['amount'], $row['currency'], get_locale() ), Gateways::name( $row['provider'] ) ) );
		try {
			self::settle( $row );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
		if ( 'expired' === $before && ! empty( $row['details']['trashed'] ) ) {
			$entry = Entries::get( $row['entry_id'] );
			if ( $entry && 'trash' === $entry['status'] ) {
				Entries::set_status( $row['entry_id'], 'new' );
				self::note( $row, __( 'The payment arrived late, so this entry came back from the bin.', 'liberonda-forms' ) );
			}
		}
		self::hand_over( $row );
		self::tell( $row['id'], 'paid' );
		/**
		 * Fires once when a payment arrived.
		 *
		 * @param array $payment Payment.
		 */
		Hooks::action( 'liberonda_forms_payment_paid', self::shared( Store::get( $row['id'] ) ) );
	}

	/** What a provider still wants after the first payment of a subscription. */
	public static function settle( array $row ) {
		$entry = Entries::get( $row['entry_id'] );
		$way   = Gateways::get( $row['provider'] );
		// Marked as paid by hand, or without a provider: nobody is waiting for anything.
		if ( ! $entry || ! $way || $way::OFFLINE || '' === $row['ref'] || isset( $row['details']['by'] ) ) {
			return true;
		}
		$order = Flow::order( $row, $entry, Entries::doc( $entry ) );
		$done  = Gateways::with(
			$row,
			static function ( Gateway $one ) use ( $row, $order ) {
				return $one->complete( $row ) ? true : $one->settled( $row, $order );
			}
		);
		if ( is_wp_error( $done ) ) {
			Flow::trouble( $row, $done );
			return $done;
		}
		if ( is_array( $done ) && ! empty( $done['subscription'] ) ) {
			Store::change( $row['id'], array( 'subscription' => substr( (string) $done['subscription'], 0, 190 ) ) );
		}
		return true;
	}

	/** Money went back. */
	public static function refunded( array $row, $units ) {
		/* translators: %s: amount. */
		self::note( $row, sprintf( __( 'Given back: %s.', 'liberonda-forms' ), Units::show( $units, $row['currency'], get_locale() ) ) );
		self::tell( $row['id'], 'refunded' );
		/**
		 * Fires when money was given back.
		 *
		 * @param array  $payment Payment.
		 * @param string $amount  How much this time.
		 */
		Hooks::action( 'liberonda_forms_payment_refunded', self::shared( $row ), Units::decimal( $units, $row['currency'] ) );
	}

	/** An event in the history of the entry. */
	public static function note( array $row, $text ) {
		if ( $row['entry_id'] ) {
			Entries::note( $row['entry_id'], $text, 'event' );
		}
	}

	/** Send what waited for the money. Submission asks Payments::waits(), which lets it through once. */
	public static function hand_over( array $row ) {
		$row = Store::get( $row['id'] );
		if ( ! $row || 1 !== $row['held'] || ! in_array( $row['state'], Store::DONE, true ) ) {
			return;
		}
		$entry = Entries::get( $row['entry_id'] );
		if ( $entry && ! in_array( $entry['status'], self::QUIET, true ) ) {
			Submission::deliver( $entry, Entries::doc( $entry ), true );
		}
	}

	/**
	 * The e-mails of one moment: unpaid, paid, failed, refunded. Each moment speaks once, refunds
	 * every time.
	 */
	public static function tell( $id, $moment ) {
		$row   = Store::get( $id );
		$entry = $row ? Entries::get( $row['entry_id'] ) : null;
		if ( ! $entry || $row['parent_id'] || in_array( $entry['status'], self::QUIET, true ) ) {
			return;
		}
		$first = Store::alone(
			$row,
			static function ( array $now ) use ( $moment ) {
				$told = isset( $now['details']['told'] ) ? $now['details']['told'] : array();
				if ( in_array( $moment, $told, true ) ) {
					return 'refunded' === $moment;
				}
				$told[] = $moment;
				return Store::change( $now['id'], array( 'details' => array( 'told' => $told ) + $now['details'] ) );
			}
		);
		if ( true !== $first ) {
			return;
		}
		try {
			Notifications::send( $entry, Entries::doc( $entry ), '', $moment );
		} catch ( \Throwable $e ) {
			Submission::log( $e );
		}
	}

	/** The moments of an entry that have passed, for e-mails that waited for a confirmed address. */
	public static function reached( $entry_id ): array {
		$row = Store::of_entry( $entry_id );
		return $row && isset( $row['details']['told'] ) ? $row['details']['told'] : array();
	}

	/** An entry left the quarantine: what was not said then is said now. */
	public static function released( $entry ) {
		$row = Store::of_entry( isset( $entry['id'] ) ? (int) $entry['id'] : 0 );
		if ( ! $row || $row['amount'] <= 0 ) {
			return;
		}
		$way = Gateways::get( $row['provider'] );
		if ( in_array( $row['state'], Store::DONE, true ) ) {
			self::hand_over( $row );
			self::tell( $row['id'], 'paid' );
		} elseif ( 'processing' === $row['state'] || ( 'waiting' === $row['state'] && $way && $way::OFFLINE && Flow::attempts( $row ) ) ) {
			self::tell( $row['id'], 'unpaid' );
		}
	}

	/** An entry came back from the bin or from spam, and its money had arrived meanwhile. */
	public static function moved( $id, $to, $before ) {
		if ( in_array( $to, self::QUIET, true ) || ! in_array( $before, array( 'spam', 'trash' ), true ) ) {
			return;
		}
		$row = Store::of_entry( (int) $id );
		if ( $row && $row['amount'] > 0 && in_array( $row['state'], Store::DONE, true ) ) {
			self::hand_over( $row );
			self::tell( $row['id'], 'paid' );
		}
	}
}
