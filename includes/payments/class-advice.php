<?php
/**
 * What is still missing for a form to take payments.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Calculations;

defined( 'ABSPATH' ) || exit;

/**
 * Shown with the other issues of the form, before a visitor finds out.
 *
 * @internal
 */
class Advice {

	/**
	 * Issues of a form.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Gets level, code, message and field.
	 */
	public static function issues( array $doc, callable $add ) {
		$field  = Form_Settings::field( $doc );
		$number = count( array_keys( array_column( $doc['fields'], 'type' ), 'payment', true ) );
		if ( ! Form_Settings::on( $doc ) ) {
			if ( $field ) {
				$add( 'warning', 'payment_off', __( 'The form has a payment field, but payments are off: visitors see nothing there. Turn them on in the tab Payments.', 'liberonda-forms' ), $field['key'] );
			}
			return;
		}
		$set      = Form_Settings::of( $doc );
		$currency = Form_Settings::currency( $doc );
		$units    = static function ( $decimal ) use ( $currency ) {
			return '' === $decimal ? 0 : (int) Units::of( $decimal, $currency );
		};
		if ( $number > 1 ) {
			$add( 'error', 'payment_twice', __( 'Keep one payment field only: a form has one bill.', 'liberonda-forms' ), $field['key'] );
		}
		if ( ! $field ) {
			$needed = 'choice' === $set['source'] || 'choice' === $set['repeat'] || $set['codes'];
			$add( $needed ? 'error' : 'warning', 'payment_field', $needed ? __( 'Add the field "Payment" to the form: people choose the amount, the code or the repetition there.', 'liberonda-forms' ) : __( 'Add the field "Payment" to the form, so that people see what they will pay before they send it.', 'liberonda-forms' ) );
		}

		// What it costs.
		if ( 'fixed' === $set['source'] && ! $units( $set['amount'] ) ) {
			$add( 'error', 'payment_amount', __( 'Write how much has to be paid, in the tab Payments.', 'liberonda-forms' ) );
		} elseif ( 'total' === $set['source'] && ! self::priced( $doc ) ) {
			$add( 'error', 'payment_amount', __( 'Nothing in the form has a price. Add a product, write an amount beside the choices, or mark a calculation as the total to pay.', 'liberonda-forms' ) );
		} elseif ( 'choice' === $set['source'] ) {
			if ( ! $set['choices'] && ! $set['other'] ) {
				$add( 'error', 'payment_amount', __( 'Write the amounts people can choose from, in the tab Payments.', 'liberonda-forms' ) );
			}
			if ( $units( $set['max'] ) && $units( $set['max'] ) < $units( $set['min'] ) ) {
				$add( 'error', 'payment_limits', __( 'The largest amount is smaller than the smallest one.', 'liberonda-forms' ) );
			}
		}
		if ( $set['tax'] && '' === $set['tax_rate'] ) {
			$add( 'warning', 'payment_tax', __( 'The tax has no rate, so it is not in the bill.', 'liberonda-forms' ) );
		}
		foreach ( $set['codes'] as $item ) {
			if ( '' === $item['code'] || '' === $item['value'] ) {
				$add( 'warning', 'payment_code', __( 'A discount code is not finished: it needs a code and how much it takes off.', 'liberonda-forms' ) );
				break;
			}
		}

		self::ways( $set, $currency, $add );

		if ( $set['remind'] && ! in_array( 'email', array_column( $doc['fields'], 'type' ), true ) ) {
			$add( 'warning', 'payment_remind', __( 'The reminder to pay needs an e-mail field in the form.', 'liberonda-forms' ) );
		}
		foreach ( $doc['confirmations'] as $item ) {
			if ( 'message' !== $item['type'] ) {
				$add( 'advice', 'payment_after', __( 'After paying, people land on the page of the payment. Your message after sending is shown there; a redirect follows once the payment has arrived.', 'liberonda-forms' ) );
				break;
			}
		}
	}

	/** Whether anything in a form can cost something. */
	private static function priced( array $doc ) {
		foreach ( \Liberonda\Forms\Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			if ( 'product' === $field['type'] || ( 'calculation' === $field['type'] && ! empty( $field['total'] ) ) ) {
				return true;
			}
			if ( 'matrix' !== $field['type'] && 'ranking' !== $field['type'] && array_filter( (array) ( isset( Calculations::shape( $field )['amounts'] ) ? Calculations::shape( $field )['amounts'] : array() ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** The ways to pay: one at least must be ready and take what the form asks for. */
	private static function ways( array $set, $currency, callable $add ) {
		if ( ! $set['providers'] ) {
			$add( 'error', 'payment_ways', __( 'Choose how people can pay, in the tab Payments.', 'liberonda-forms' ) );
			return;
		}
		$repeat = 'off' === $set['repeat'] ? null : $set;
		$ready  = 0;
		foreach ( $set['providers'] as $id ) {
			$way = Gateways::get( $id );
			if ( ! $way ) {
				continue;
			}
			$name = $way->name();
			if ( ! $way->in_mode( '' )->configured() ) {
				/* translators: %s: name of a payment service. */
				$add( 'warning', 'payment_keys', sprintf( __( '%s is not connected yet, so nobody can choose it. Enter its keys in Liberonda Forms > Integrations.', 'liberonda-forms' ), $name ) );
				continue;
			}
			if ( ! $way->takes( PHP_INT_MAX, $currency ) ) {
				/* translators: 1: name of a payment service, 2: currency code. */
				$add( 'warning', 'payment_currency', sprintf( __( '%1$s does not take %2$s, so nobody can choose it.', 'liberonda-forms' ), $name, $currency ) );
				continue;
			}
			if ( $repeat && ! $way->takes( PHP_INT_MAX, $currency, $repeat ) ) {
				/* translators: %s: name of a payment service. */
				$add( 'warning', 'payment_repeat', sprintf( __( '%s cannot repeat a payment, so it is offered only for single payments.', 'liberonda-forms' ), $name ) );
				if ( 'always' === $set['repeat'] ) {
					continue;
				}
			}
			++$ready;
			if ( ! $way::OFFLINE && 'test' === $way->mode() ) {
				/* translators: %s: name of a payment service. */
				$add( 'warning', 'payment_test', sprintf( __( '%s is in test mode: no money arrives.', 'liberonda-forms' ), $name ) );
			}
		}
		if ( ! $ready ) {
			$add( 'error', 'payment_ways', __( 'None of the ways to pay you chose can be used now.', 'liberonda-forms' ) );
		}
	}
}
