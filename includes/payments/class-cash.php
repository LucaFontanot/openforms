<?php
/**
 * Payment on the spot.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * The person pays when they come. The owner marks the payment as paid.
 *
 * @internal
 */
class Cash extends Gateway {

	const ID      = 'cash';
	const REFUNDS = false;
	const OFFLINE = true;
	const HOOK    = false;
	const MODES   = false;

	public function about(): array {
		return array(
			'name'     => __( 'Pay on the spot', 'liberonda-forms' ),
			'category' => 'payment',
			'text'     => __( 'People pay when they come: cash, or whatever you take there. You mark the payment as paid.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'Write where and when people pay. They read it after sending the form, with the amount and a reference.', 'liberonda-forms' ),
			),
			'link'     => '',
		);
	}

	protected function pair(): array {
		return array(
			self::setting(
				'text',
				__( 'Where and when to pay', 'liberonda-forms' ),
				array(
					'required' => true,
					'help'     => __( 'For example: at the entrance, in cash or by card, from 8 o\'clock.', 'liberonda-forms' ),
				)
			),
		);
	}

	/** Nobody is asked. */
	public function test() {
		return '' === $this->own( 'text' ) ? self::no( __( 'Write where and when people pay.', 'liberonda-forms' ) ) : $this->name();
	}

	public function start( array $payment, array $order ) {
		$text = Languages::in(
			$order['lang'],
			function () use ( $payment, $order ) {
				/* translators: 1: amount, 2: reference. */
				$first = sprintf( __( 'You pay %1$s on the spot. Your reference: %2$s.', 'liberonda-forms' ), Units::show( $payment['amount'], $payment['currency'], $order['lang'] ), strtoupper( $order['reference'] ) );
				return '<p>' . esc_html( $first ) . '</p><p>' . esc_html( $this->own( 'text' ) ) . '</p>';
			}
		);
		return array(
			'ref'  => $order['reference'],
			'text' => $text,
		);
	}

	/** Only the owner knows. */
	public function ask( array $payment ) {
		return null;
	}

	public function refund( array $payment, $units, $key ) {
		return self::no( __( 'Give the money back yourself, then write it down here.', 'liberonda-forms' ) );
	}
}
