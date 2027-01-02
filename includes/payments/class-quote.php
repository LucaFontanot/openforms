<?php
/**
 * What an entry costs.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Calculations;

defined( 'ABSPATH' ) || exit;

/**
 * Worked out from the form and from the answers, always here. Nothing the browser says about a
 * price is read, except the amount a person is asked to choose.
 *
 * @internal
 */
class Quote {

	/**
	 * The bill.
	 *
	 * @param array  $doc     Document, in the language the lines are wanted in.
	 * @param array  $values  Answers as stored: only fields that were shown.
	 * @param int    $form_id Form, for the codes that were used already.
	 * @param string $lang    Locale.
	 * @return array { lines: { label, quantity, price, amount }[], subtotal, discount, code, tax, tax_label,
	 *               tax_included, total, currency, repeat, problem, part }. Amounts in units. "problem" is
	 *               what the person must put right, "part" the box it is about.
	 */
	public static function of( array $doc, array $values, $form_id = 0, $lang = '' ) {
		$lang     = '' !== (string) $lang ? $lang : \Liberonda\Forms\Languages::current();
		$set      = Form_Settings::of( $doc );
		$currency = Form_Settings::currency( $doc );
		$field    = Form_Settings::field( $doc );
		$answer   = $field && isset( $values[ $field['key'] ] ) && is_array( $values[ $field['key'] ] ) ? $values[ $field['key'] ] : array();
		$out      = array(
			'lines'        => array(),
			'subtotal'     => 0,
			'discount'     => 0,
			'code'         => '',
			'tax'          => 0,
			'tax_label'    => '',
			'tax_included' => ! empty( $set['tax_included'] ),
			'total'        => 0,
			'currency'     => $currency,
			'repeat'       => null,
			'problem'      => '',
			'part'         => '',
		);
		$source   = isset( $set['source'] ) ? $set['source'] : 'fixed';
		$label    = ! empty( $set['label'] ) ? $set['label'] : ( isset( $doc['title'] ) ? (string) $doc['title'] : '' );
		if ( 'total' === $source ) {
			$out = self::counted( $doc, $values, $label ) + $out;
		} else {
			$units = 'choice' === $source ? self::chosen( $set, $answer, $currency, $lang, $out ) : (int) Units::of( $set['amount'], $currency );
			if ( $units > 0 ) {
				$out['lines'][] = self::line( $label, '1', $units, $units );
			}
			$out['subtotal'] = $units;
		}
		$typed = isset( $answer['code'] ) ? $answer['code'] : '';
		if ( '' !== Codes::plain( $typed ) && ! empty( $set['codes'] ) ) {
			$item    = Codes::find( $set, $typed );
			$refused = Codes::refusal( $item, $form_id, $out['subtotal'], $currency, $lang );
			if ( '' === $refused ) {
				$out['code']     = $item['code'];
				$out['discount'] = Codes::off( $item, $out['subtotal'], $currency );
			} elseif ( '' === $out['problem'] ) {
				$out['problem'] = $refused;
				$out['part']    = 'code';
			}
		}
		$rest = $out['subtotal'] - $out['discount'];
		if ( ! empty( $set['tax'] ) && '' !== $set['tax_rate'] ) {
			$points           = Units::points( $set['tax_rate'] );
			$name             = '' !== $set['tax_label'] ? $set['tax_label'] : __( 'VAT', 'liberonda-forms' );
			$out['tax_label'] = $name . ' ' . \Liberonda\Forms\Fields\Number::show( $set['tax_rate'], $lang, false ) . '%';
			// Inside the price it is the price less the price without it.
			$out['tax'] = $out['tax_included'] ? $rest - Units::share( $rest, 10000, 10000 + $points ) : Units::share( $rest, $points );
		}
		$out['total'] = $rest + ( $out['tax_included'] ? 0 : $out['tax'] );
		if ( $out['total'] > Units::MOST && '' === $out['problem'] ) {
			$out['problem'] = __( 'This amount is too large to be paid online.', 'liberonda-forms' );
			$out['part']    = 'amount';
		}
		if ( 'always' === $set['repeat'] || ( 'choice' === $set['repeat'] && ! empty( $answer['repeat'] ) ) ) {
			$out['repeat'] = array(
				'unit'  => $set['unit'],
				'every' => $set['every'],
				'times' => $set['times'],
			);
		}
		return $out;
	}

	/** The products and options of the form, or one line when a calculation says another total. */
	private static function counted( array $doc, array $values, $label ) {
		$found    = Calculations::totals( $doc, $values );
		$currency = $found['currency'];
		$total    = max( 0, (int) Units::of( $found['total'], $currency ) );
		$lines    = array();
		$sum      = 0;
		foreach ( $found['items'] as $item ) {
			$amount  = (int) Units::of( $item['amount'], $currency );
			$sum    += $amount;
			$lines[] = self::line( $item['label'], $item['quantity'], (int) Units::of( $item['price'], $currency ), $amount );
		}
		return array(
			'lines'    => $sum === $total ? $lines : ( $total ? array( self::line( $label, '1', $total, $total ) ) : array() ),
			'subtotal' => $total,
			'currency' => $currency,
		);
	}

	/** The amount the person chose; whatever is wrong with it goes into the bill. */
	private static function chosen( array $set, array $answer, $currency, $lang, array &$out ) {
		$typed = isset( $answer['amount'] ) ? (string) $answer['amount'] : '';
		$units = Units::of( $typed, $currency );
		$given = array();
		foreach ( $set['choices'] as $choice ) {
			$given[] = Units::of( $choice, $currency );
		}
		$out['part'] = 'amount';
		if ( null === $units || $units <= 0 ) {
			$out['problem'] = __( 'Choose an amount.', 'liberonda-forms' );
			return 0;
		}
		if ( in_array( $units, $given, true ) ) {
			$out['part'] = '';
			return $units;
		}
		$least = '' === $set['min'] ? 0 : (int) Units::of( $set['min'], $currency );
		$most  = '' === $set['max'] ? 0 : (int) Units::of( $set['max'], $currency );
		if ( ! $set['other'] && $given ) {
			$out['problem'] = __( 'Choose one of the amounts.', 'liberonda-forms' );
		} elseif ( $units < $least ) {
			/* translators: %s: amount. */
			$out['problem'] = sprintf( __( 'Choose at least %s.', 'liberonda-forms' ), Units::show( $least, $currency, $lang ) );
		} elseif ( $most && $units > $most ) {
			/* translators: %s: amount. */
			$out['problem'] = sprintf( __( 'Choose %s at most.', 'liberonda-forms' ), Units::show( $most, $currency, $lang ) );
		} else {
			$out['part'] = '';
			return $units;
		}
		return 0;
	}

	private static function line( $label, $quantity, $price, $amount ) {
		return array(
			'label'    => \Liberonda\Forms\Entries::cut( (string) $label, 200 ),
			'quantity' => (string) $quantity,
			'price'    => (int) $price,
			'amount'   => (int) $amount,
		);
	}

	/** The bill as people read it, for the page, the panel and the e-mails. */
	public static function shown( array $quote, $lang ) {
		$code = $quote['currency'];
		$rows = array();
		foreach ( $quote['lines'] as $line ) {
			$many   = '1' !== $line['quantity'];
			$rows[] = array(
				'kind'   => 'line',
				/* translators: 1: name of a product, 2: how many, 3: price of one. */
				'label'  => $many ? sprintf( __( '%1$s, %2$s at %3$s', 'liberonda-forms' ), $line['label'], \Liberonda\Forms\Fields\Number::show( $line['quantity'], $lang, true ), Units::show( $line['price'], $code, $lang ) ) : $line['label'],
				'amount' => Units::show( $line['amount'], $code, $lang ),
			);
		}
		if ( $quote['discount'] ) {
			$rows[] = array(
				'kind'   => 'discount',
				/* translators: %s: discount code. */
				'label'  => sprintf( __( 'Discount %s', 'liberonda-forms' ), $quote['code'] ),
				'amount' => Units::show( -$quote['discount'], $code, $lang ),
			);
		}
		if ( $quote['tax'] && ! $quote['tax_included'] ) {
			$rows[] = array(
				'kind'   => 'tax',
				'label'  => $quote['tax_label'],
				'amount' => Units::show( $quote['tax'], $code, $lang ),
			);
		}
		$rows[] = array(
			'kind'   => 'total',
			'label'  => $quote['repeat'] ? self::rhythm( $quote['repeat'] ) : __( 'Total', 'liberonda-forms' ),
			'amount' => Units::show( $quote['total'], $code, $lang ),
		);
		if ( $quote['tax'] && $quote['tax_included'] ) {
			$rows[] = array(
				'kind'   => 'included',
				/* translators: %s: name and rate of a tax. */
				'label'  => sprintf( __( 'Includes %s', 'liberonda-forms' ), $quote['tax_label'] ),
				'amount' => Units::show( $quote['tax'], $code, $lang ),
			);
		}
		return $rows;
	}

	/** How often a subscription is paid, in words. */
	public static function rhythm( array $repeat ) {
		$every = (int) $repeat['every'];
		$words = array(
			/* translators: %d: number of days. */
			'day'   => 1 === $every ? __( 'Every day', 'liberonda-forms' ) : sprintf( _n( 'Every %d day', 'Every %d days', $every, 'liberonda-forms' ), $every ),
			/* translators: %d: number of weeks. */
			'week'  => 1 === $every ? __( 'Every week', 'liberonda-forms' ) : sprintf( _n( 'Every %d week', 'Every %d weeks', $every, 'liberonda-forms' ), $every ),
			/* translators: %d: number of months. */
			'month' => 1 === $every ? __( 'Every month', 'liberonda-forms' ) : sprintf( _n( 'Every %d month', 'Every %d months', $every, 'liberonda-forms' ), $every ),
			/* translators: %d: number of years. */
			'year'  => 1 === $every ? __( 'Every year', 'liberonda-forms' ) : sprintf( _n( 'Every %d year', 'Every %d years', $every, 'liberonda-forms' ), $every ),
		);
		$text  = $words[ $repeat['unit'] ];
		$times = (int) $repeat['times'];
		if ( $times ) {
			/* translators: 1: "Every month", 2: number of payments. */
			$text = sprintf( _n( '%1$s, %2$d payment', '%1$s, %2$d payments', $times, 'liberonda-forms' ), $text, $times );
		}
		return $text;
	}
}
