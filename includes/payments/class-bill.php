<?php
/**
 * The bill in the page of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Calculations;
use Liberonda\Forms\Fields\Number;
use Liberonda\Forms\Logic;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Money;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Repeater\View;

defined( 'ABSPATH' ) || exit;

/**
 * What the script needs to show the same total the server will work out. It is for the eyes only:
 * Quote decides.
 *
 * @internal
 */
class Bill {

	/**
	 * Data for payment.js, or null when the form shows no bill.
	 *
	 * @param array  $doc  Document in the language of the page.
	 * @param string $lang Locale.
	 */
	public static function page_data( array $doc, $lang ) {
		$field = Form_Settings::on( $doc ) ? Form_Settings::field( $doc ) : null;
		if ( ! $field ) {
			return null;
		}
		$set      = Form_Settings::of( $doc );
		$currency = Form_Settings::currency( $doc );
		$units    = static function ( $decimal ) use ( $currency ) {
			return '' === $decimal ? 0 : (int) Units::of( $decimal, $currency );
		};
		$numeric  = array();
		$total    = '';
		foreach ( $doc['fields'] as $one ) {
			if ( in_array( $one['type'], Logic::NUMERIC, true ) ) {
				$numeric[] = $one['key'];
			}
			if ( 'calculation' === $one['type'] && ! empty( $one['total'] ) ) {
				$total = $one['key'];
			}
		}
		$tax  = ! empty( $set['tax'] ) && '' !== $set['tax_rate'];
		$name = '' !== $set['tax_label'] ? $set['tax_label'] : __( 'VAT', 'liberonda-forms' );
		return array(
			'key'      => $field['key'],
			'source'   => $set['source'],
			'label'    => '' !== $set['label'] ? $set['label'] : Merge_Tags::plain( (string) $doc['title'] ),
			'places'   => Money::decimals( $currency ),
			'pattern'  => Money::pattern( $currency, $lang ),
			'amount'   => $units( $set['amount'] ),
			'choices'  => array_map( $units, $set['choices'] ),
			'other'    => $set['other'] || ! $set['choices'],
			'min'      => $units( $set['min'] ),
			'max'      => $units( $set['max'] ),
			'items'    => 'total' === $set['source'] ? self::priced( $doc['fields'] ) : array(),
			'total'    => $total,
			'tax'      => $tax ? Units::points( $set['tax_rate'] ) : 0,
			'included' => $set['tax_included'],
			'taxName'  => $tax ? $name . ' ' . Number::show( $set['tax_rate'], $lang, false ) . '%' : '',
			'repeat'   => $set['repeat'],
			'rhythm'   => 'off' === $set['repeat'] ? '' : Quote::rhythm( $set ),
			'when'     => ! empty( $set['when'] ) ? $set['when'] : null,
			'numeric'  => $numeric,
			'words'    => self::words(),
		);
	}

	/** Every field with a price, in order, as Calculations::totals() reads them. */
	private static function priced( array $fields ) {
		$out   = array();
		$times = array();
		foreach ( $fields as $field ) {
			if ( 'quantity' === $field['type'] && ! empty( $field['product_field'] ) ) {
				$times[ $field['product_field'] ] = $field['key'];
			}
		}
		foreach ( $fields as $field ) {
			$item = array(
				'key'   => $field['key'],
				'label' => Merge_Tags::label( '' !== $field['label'] ? $field['label'] : $field['key'] ),
			);
			if ( 'repeater' === $field['type'] ) {
				$rows = self::priced( Rows::fields( $field ) );
				if ( $rows ) {
					$out[] = $item + array(
						'title' => View::title_pattern( $field ),
						'rows'  => $rows,
					);
				}
				continue;
			}
			$shape = Calculations::shape( $field );
			if ( 'product' === $field['type'] ) {
				$out[] = $item + array( 'price' => (float) $shape['price'] );
			} elseif ( isset( $shape['amounts'] ) && 'matrix' !== $field['type'] && 'ranking' !== $field['type'] ) {
				$out[] = $item + array(
					'amounts' => (object) $shape['amounts'],
					'names'   => (object) array_column( isset( $field['options'] ) ? $field['options'] : array(), 'label', 'value' ),
					'times'   => isset( $times[ $field['key'] ] ) ? $times[ $field['key'] ] : '',
				);
			}
		}
		return $out;
	}

	private static function words() {
		return array(
			'total'    => __( 'Total', 'liberonda-forms' ),
			/* translators: %s: discount code. */
			'discount' => __( 'Discount %s', 'liberonda-forms' ),
			/* translators: %s: name and rate of a tax. */
			'includes' => __( 'Includes %s', 'liberonda-forms' ),
			/* translators: 1: name of a product, 2: how many, 3: price of one. */
			'many'     => __( '%1$s, %2$s at %3$s', 'liberonda-forms' ),
			'nothing'  => __( 'Nothing to pay.', 'liberonda-forms' ),
			'choose'   => __( 'Choose an amount.', 'liberonda-forms' ),
			'number'   => __( 'Write the amount as a number.', 'liberonda-forms' ),
			'listed'   => __( 'Choose one of the amounts.', 'liberonda-forms' ),
			/* translators: %s: amount. */
			'least'    => __( 'Choose at least %s.', 'liberonda-forms' ),
			/* translators: %s: amount. */
			'most'     => __( 'Choose %s at most.', 'liberonda-forms' ),
			/* translators: %s: discount code. */
			'applied'  => __( 'The code %s is in the total.', 'liberonda-forms' ),
			'checking' => __( 'Checking the code…', 'liberonda-forms' ),
			'offline'  => __( 'The code could not be checked now. It is checked when you send the form.', 'liberonda-forms' ),
			'preview'  => __( 'Codes can be tried in the published form.', 'liberonda-forms' ),
		);
	}
}
