<?php
/**
 * What the owner does with a payment by hand.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Giving money back, and saying that a bank transfer arrived.
 *
 * @internal
 */
class Desk {

	/** The most that can be given back now, in units. */
	public static function left( array $row ) {
		if ( 'review' === $row['state'] && isset( $row['details']['got'] ) && $row['details']['got']['currency'] === $row['currency'] ) {
			return max( 0, $row['details']['got']['amount'] - $row['refunded'] );
		}
		return in_array( $row['state'], Store::DONE, true ) ? max( 0, $row['amount'] - $row['refunded'] ) : 0;
	}

	/**
	 * Give money back.
	 *
	 * @param array  $row     Payment.
	 * @param int    $units   How much.
	 * @param int    $before  How much had been given back when the owner looked: two clicks are one refund.
	 * @param bool   $by_hand The money goes back some other way; it is only written down.
	 * @return array|\WP_Error The row afterwards.
	 */
	public static function refund( array $row, $units, $before, $by_hand = false ) {
		$done = Store::alone(
			$row,
			static function ( array $now ) use ( $units, $before, $by_hand ) {
				if ( $now['refunded'] !== (int) $before ) {
					return new \WP_Error( 'liberonda_forms_pay_changed', __( 'This payment changed meanwhile. Look at it again before you give money back.', 'liberonda-forms' ), array( 'status' => 409 ) );
				}
				if ( $units < 1 || $units > self::left( $now ) ) {
					return new \WP_Error( 'liberonda_forms_pay_amount', __( 'This is more than what can be given back.', 'liberonda-forms' ), array( 'status' => 400 ) );
				}
				$ref = '';
				if ( ! $by_hand ) {
					$answer = self::asked( $now, $units );
					if ( is_wp_error( $answer ) ) {
						return $answer;
					}
					$ref = is_array( $answer ) && isset( $answer['ref'] ) ? substr( (string) $answer['ref'], 0, 190 ) : '';
				}
				$total              = $now['refunded'] + $units;
				$details            = $now['details'];
				$details['refunds'] = array_merge(
					isset( $details['refunds'] ) ? $details['refunds'] : array(),
					array(
						array(
							'units' => $units,
							'at'    => time(),
							'how'   => $by_hand ? 'hand' : 'panel',
							'ref'   => $ref,
							'by'    => get_current_user_id(),
						),
					)
				);
				unset( $details['error'] );
				return Store::change(
					$now['id'],
					array(
						'refunded' => $total,
						'state'    => self::left( $now ) === $units ? 'refunded' : ( 'review' === $now['state'] ? 'review' : 'partly' ),
						'details'  => $details,
					)
				);
			}
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$row = Store::get( $row['id'] );
		if ( ! $done ) {
			return new \WP_Error( 'liberonda_forms_pay_saved', __( 'The money was given back, but this could not be written down. Press "Ask the provider" to bring it up to date.', 'liberonda-forms' ), array( 'status' => 500 ) );
		}
		Arrival::refunded( $row, $units );
		return $row;
	}

	/** Ask the provider for the refund, with a name that makes a repeated one the same. */
	private static function asked( array $now, $units ) {
		$gateway = Gateways::get( $now['provider'] );
		if ( ! $gateway || ! $gateway::REFUNDS || $gateway::OFFLINE ) {
			return new \WP_Error( 'liberonda_forms_pay_by_hand', __( 'This way to pay cannot give money back from here. Send it back yourself, then write it down here.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		$key = 'r' . $now['uid'] . '-' . $now['refunded'] . '-' . $units;
		return Gateways::with(
			$now,
			static function ( Gateway $one ) use ( $now, $units, $key ) {
				return $one->refund( $now, $units, $key );
			}
		);
	}

	/**
	 * The owner says that the money is there.
	 *
	 * @return array|\WP_Error The row afterwards.
	 */
	public static function paid( array $row ) {
		if ( $row['parent_id'] ) {
			return new \WP_Error( 'liberonda_forms_pay_state', __( 'This cannot be marked as paid.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		$before = '';
		$done   = Store::alone(
			$row,
			static function ( array $now ) use ( &$before ) {
				$before  = $now['state'];
				$details = $now['details'];
				unset( $details['error'] );
				return Store::change(
					$now['id'],
					array(
						'state'      => 'paid',
						'provider'   => '' !== $now['provider'] ? $now['provider'] : 'manual',
						'paid_at'    => current_time( 'mysql', true ),
						'expires_at' => null,
						'details'    => array( 'by' => get_current_user_id() ) + $details,
					),
					array_merge( Flow::UNPAID, array( 'review' ) )
				);
			}
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( ! $done ) {
			return new \WP_Error( 'liberonda_forms_pay_state', __( 'This cannot be marked as paid.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		Arrival::note( $row, __( 'Marked as paid by hand.', 'liberonda-forms' ) );
		Arrival::after( $row['id'], array( 'paid' => $before ) );
		return Store::get( $row['id'] );
	}
}
