<?php
/**
 * Payments that come back every month or year.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Hooks;

defined( 'ABSPATH' ) || exit;

/**
 * The provider takes the money by itself. This only keeps the list up to date and ends a
 * subscription after the number of payments the form asked for.
 *
 * @internal
 */
class Subscriptions {

	/**
	 * Ask the provider for the payments of a subscription so far.
	 *
	 * @return array|\WP_Error The row afterwards.
	 */
	public static function sync( array $row ) {
		if ( '' === $row['subscription'] || $row['parent_id'] ) {
			return $row;
		}
		$found = Gateways::with(
			$row,
			static function ( Gateway $one ) use ( $row ) {
				$list  = $one->renewals( $row );
				$state = is_wp_error( $list ) ? $list : $one->subscription( $row );
				return is_wp_error( $state ) ? $state : array( $list, $state );
			}
		);
		if ( is_wp_error( $found ) ) {
			Flow::trouble( $row, $found );
			return $found;
		}
		$events = Store::alone(
			$row,
			static function ( array $now ) use ( $found ) {
				return self::written( $now, $found[0], $found[1] );
			}
		);
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		foreach ( $events as $event ) {
			if ( 'renewed' === $event[0] ) {
				self::renewed( $event[1], Store::get( $row['id'] ) );
			} elseif ( 'refunded' === $event[0] ) {
				Arrival::refunded( Store::get( $event[1]['id'] ), $event[2] );
			} else {
				self::ended( Store::get( $row['id'] ) );
			}
		}
		$now = Store::get( $row['id'] );
		if ( $now && in_array( $now['sub_state'], array( 'active', 'paused' ), true ) && self::complete( $now ) ) {
			self::cancel( $now );
			$now = Store::get( $row['id'] );
		}
		return $now;
	}

	/** Adds what is new. Runs under the lock of the first payment. */
	private static function written( array $now, array $list, $state ) {
		$known = array( $now['charge'] => $now );
		foreach ( Store::children( $now['id'] ) as $child ) {
			$known[ $child['charge'] ] = $child;
		}
		$events = array();
		foreach ( $list as $one ) {
			$one    = array_merge( Flow::BLANK, $one );
			$charge = substr( (string) $one['charge'], 0, 190 );
			if ( 'paid' !== $one['state'] || '' === $charge ) {
				continue;
			}
			if ( isset( $known[ $charge ] ) ) {
				$back = Flow::given_back( $known[ $charge ], (int) $one['refunded'] );
				if ( $back ) {
					$events[] = array( 'refunded', $known[ $charge ], $back['refunded'] );
				}
				continue;
			}
			// The first payment is the row itself, also when the provider names it in another way here.
			if ( ! empty( $one['first'] ) ) {
				continue;
			}
			$code  = strtoupper( (string) $one['currency'] );
			$child = Store::add(
				array(
					'entry_id'     => $now['entry_id'],
					'form_id'      => $now['form_id'],
					'parent_id'    => $now['id'],
					'kind'         => 'renewal',
					'provider'     => $now['provider'],
					'mode'         => $now['mode'],
					'state'        => 'paid',
					'currency'     => preg_match( '/^[A-Z]{3}$/D', $code ) ? $code : $now['currency'],
					'amount'       => (int) $one['amount'],
					'ref'          => substr( (string) $one['ref'], 0, 190 ),
					'charge'       => $charge,
					'subscription' => $now['subscription'],
					'paid_at'      => gmdate( 'Y-m-d H:i:s', empty( $one['at'] ) ? time() : (int) $one['at'] ),
					'details'      => array_intersect_key( $now['details'], array_flip( array( 'title', 'lang' ) ) ),
				)
			);
			if ( $child ) {
				$known[ $charge ] = $child;
				$events[]         = array( 'renewed', $child );
			}
		}
		// Written also when nothing changed: the round goes on with the one not seen for longest.
		$state = in_array( $state, array( 'active', 'paused', 'ended' ), true ) ? $state : $now['sub_state'];
		Store::change( $now['id'], array( 'sub_state' => $state ) );
		if ( 'ended' === $state && 'ended' !== $now['sub_state'] ) {
			$events[] = array( 'ended' );
		}
		return $events;
	}

	/** Whether as many payments were made as the form asked for. */
	private static function complete( array $row ) {
		$times = isset( $row['details']['bill']['repeat']['times'] ) ? (int) $row['details']['bill']['repeat']['times'] : 0;
		if ( ! $times || ! $row['paid_at'] ) {
			return false;
		}
		$made = array_filter(
			Store::children( $row['id'] ),
			static function ( $child ) {
				return 'renewal' === $child['kind'];
			}
		);
		return 1 + count( $made ) >= $times;
	}

	private static function renewed( array $child, array $row ) {
		/* translators: %s: amount. */
		Arrival::note( $child, sprintf( __( 'Next payment of the subscription: %s.', 'liberonda-forms' ), Units::show( $child['amount'], $child['currency'], get_locale() ) ) );
		/**
		 * Fires when the next payment of a subscription arrived.
		 *
		 * @param array $renewal The new payment.
		 * @param array $payment The first one.
		 */
		Hooks::action( 'liberonda_forms_payment_renewed', Arrival::shared( $child ), Arrival::shared( $row ) );
	}

	private static function ended( array $row ) {
		Arrival::note( $row, __( 'The subscription ended.', 'liberonda-forms' ) );
		/**
		 * Fires when a subscription ended, whoever ended it.
		 *
		 * @param array $payment The first payment.
		 */
		Hooks::action( 'liberonda_forms_payment_subscription_ended', Arrival::shared( $row ) );
	}

	/**
	 * End a subscription: no more money is taken. What was paid stays paid.
	 *
	 * @return true|\WP_Error
	 */
	public static function cancel( array $row ) {
		if ( '' === $row['subscription'] || ! in_array( $row['sub_state'], array( 'active', 'paused' ), true ) ) {
			return new \WP_Error( 'liberonda_forms_pay_state', __( 'There is no subscription to end.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		$done = Gateways::with(
			$row,
			static function ( Gateway $one ) use ( $row ) {
				$done = $one->cancel( $row );
				// Ended at the provider already: that is what was wanted.
				return is_wp_error( $done ) && 'ended' === $one->subscription( $row ) ? true : $done;
			}
		);
		if ( is_wp_error( $done ) ) {
			Flow::trouble( $row, $done );
			return $done;
		}
		$first = Store::alone(
			$row,
			static function ( array $now ) {
				return 'ended' !== $now['sub_state'] && Store::change( $now['id'], array( 'sub_state' => 'ended' ) );
			}
		);
		if ( true === $first ) {
			self::ended( Store::get( $row['id'] ) );
		}
		return is_wp_error( $first ) ? $first : true;
	}
}
