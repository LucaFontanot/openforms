<?php
/**
 * The bill in the page of a form.
 *
 * @package OpenForms
 */

namespace OpenForms\Payments;

use OpenForms\Calculations;
use OpenForms\Fields\Number;
use OpenForms\Logic;
use OpenForms\Merge_Tags;
use OpenForms\Money;
use OpenForms\Repeater\Rows;
use OpenForms\Repeater\View;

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
		$name = '' !== $set['tax_label'] ? $set['tax_label'] : __( 'VAT', 'openforms' );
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
			'total'    => __( 'Total', 'openforms' ),
			/* translators: %s: discount code. */
			'discount' => __( 'Discount %s', 'openforms' ),
			/* translators: %s: name and rate of a tax. */
			'includes' => __( 'Includes %s', 'openforms' ),
			/* translators: 1: name of a product, 2: how many, 3: price of one. */
			'many'     => __( '%1$s, %2$s at %3$s', 'openforms' ),
			'nothing'  => __( 'Nothing to pay.', 'openforms' ),
			'choose'   => __( 'Choose an amount.', 'openforms' ),
			'number'   => __( 'Write the amount as a number.', 'openforms' ),
			'listed'   => __( 'Choose one of the amounts.', 'openforms' ),
			/* translators: %s: amount. */
			'least'    => __( 'Choose at least %s.', 'openforms' ),
			/* translators: %s: amount. */
			'most'     => __( 'Choose %s at most.', 'openforms' ),
			/* translators: %s: discount code. */
			'applied'  => __( 'The code %s is in the total.', 'openforms' ),
			'checking' => __( 'Checking the code…', 'openforms' ),
			'offline'  => __( 'The code could not be checked now. It is checked when you send the form.', 'openforms' ),
			'preview'  => __( 'Codes can be tried in the published form.', 'openforms' ),
		);
	}
}
