<?php
/**
 * The bill of a form, and how to pay it.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Payments\Form_Settings;
use Liberonda\Forms\Payments\Gateways;
use Liberonda\Forms\Payments\Quote;
use Liberonda\Forms\Payments\Units;

defined( 'ABSPATH' ) || exit;

/**
 * What it costs is a setting of the form, tab Payments. The answer holds only what the person may
 * choose: an amount when the form asks for one, a discount code, whether to pay every month, and
 * the way to pay. Nothing of a card is ever typed here.
 */
class Payment extends Input {

	const OTHER = 'other';

	/** An amount nobody could read. */
	const UNREAD = '?';

	/** Type key. */
	public function type(): string {
		return 'payment';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Payment', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'price';
	}

	/** Several boxes under one name. */
	public function is_group(): bool {
		return true;
	}

	/** An address cannot fill it in. */
	public function prefillable(): bool {
		return false;
	}

	/** Parts of the value. */
	public function parts(): array {
		return array(
			'amount'   => __( 'Amount', 'liberonda-forms' ),
			'code'     => __( 'Discount code', 'liberonda-forms' ),
			'repeat'   => __( 'Repeat', 'liberonda-forms' ),
			'provider' => __( 'How to pay', 'liberonda-forms' ),
		);
	}

	/** Boxes whose name the owner may change. */
	public function boxes(): array {
		return array_diff_key( $this->parts(), array( 'repeat' => true ) );
	}

	/**
	 * Script of the live bill.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'calc', 'payment' );
	}

	/**
	 * Reads what was chosen. Whether the form offers it is for the bill to say.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$take = static function ( $part ) use ( $raw ) {
			return isset( $raw[ $part ] ) ? self::clean( $raw[ $part ] ) : '';
		};
		$own    = $take( 'own' );
		$amount = $take( 'amount' );
		if ( self::OTHER === $amount || '' === $amount ) {
			$amount = '';
			if ( '' !== $own ) {
				$read   = Number::read( $own, isset( $field['lang'] ) ? $field['lang'] : determine_locale() );
				$amount = null === $read || '' === $read ? self::UNREAD : (string) $read;
			}
		}
		if ( '' !== $amount && ! preg_match( '/^\d{1,12}(\.\d{1,10})?$/D', $amount ) ) {
			$amount = self::UNREAD;
		}
		return array(
			'amount'   => $amount,
			'code'     => \Liberonda\Forms\Payments\Codes::plain( $take( 'code' ) ),
			'repeat'   => '1' === $take( 'repeat' ) ? '1' : '',
			'provider' => null !== Gateways::get( $take( 'provider' ) ) ? $take( 'provider' ) : '',
		);
	}

	/**
	 * Whether nothing was chosen.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return ! is_array( $value ) || '' === implode( '', array_filter( $value, 'is_scalar' ) );
	}

	/**
	 * Choosing an amount is filling in the form.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 */
	public function answered( $value, array $field ): bool {
		return is_array( $value ) && ( ! empty( $value['amount'] ) || ! empty( $value['provider'] ) );
	}

	/**
	 * Only the amount can be unreadable. What is missing is said by the bill, see Payments::errors().
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		return is_array( $value ) && isset( $value['amount'] ) && self::UNREAD === $value['amount']
			? array( 'amount:invalid' => $this->error( $field, 'invalid', __( 'Write the amount as a number.', 'liberonda-forms' ) ) )
			: array();
	}

	/**
	 * A bill that was sent does not change.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Stored value.
	 */
	public function revised( $value, $old ) {
		return $old;
	}

	/**
	 * What was chosen, for people.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		if ( $this->is_empty( $value ) ) {
			return '';
		}
		$words = array();
		if ( ! empty( $value['amount'] ) && self::UNREAD !== $value['amount'] ) {
			$words[] = Number::show( $value['amount'], $lang, true );
		}
		if ( ! empty( $value['repeat'] ) ) {
			$words[] = __( 'repeated', 'liberonda-forms' );
		}
		if ( ! empty( $value['code'] ) ) {
			/* translators: %s: discount code. */
			$words[] = sprintf( __( 'code %s', 'liberonda-forms' ), $value['code'] );
		}
		$way = Gateways::get( isset( $value['provider'] ) ? $value['provider'] : '' );
		if ( $way ) {
			$words[] = $way->name();
		}
		return implode( ', ', $words );
	}

	/**
	 * The boxes and the bill.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context, with the document.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$doc = isset( $ctx['doc'] ) ? $ctx['doc'] : array();
		if ( ! $doc || ! Form_Settings::on( $doc ) ) {
			return '<span class="lbf-pay-none">' . esc_html__( 'The payment appears here.', 'liberonda-forms' ) . '</span>';
		}
		$value           = ( is_array( $value ) ? $value : array() ) + array_fill_keys( array_keys( $this->parts() ), '' );
		$set             = Form_Settings::of( $doc );
		$currency        = Form_Settings::currency( $doc );
		$ctx['required'] = false;

		$html = '';
		if ( 'choice' === $set['source'] ) {
			$html .= $this->amounts( $field, $set, $value['amount'], $currency, $ctx );
		}
		if ( 'choice' === $set['repeat'] ) {
			$html .= '<span class="lbf-part lbf-pay-wide" data-lbf-part="repeat"><label class="lbf-choice"><input type="checkbox" ' . trim( $this->attrs( $field, $ctx, array(), 'repeat' ) ) . ' value="1"' . ( $value['repeat'] ? ' checked' : '' ) . '> <span class="lbf-choice-label">'
				/* translators: %s: "Every month". */
				. esc_html( sprintf( __( 'Repeat this payment: %s', 'liberonda-forms' ), Quote::rhythm( $set ) ) ) . '</span></label></span>';
		}
		if ( $set['codes'] ) {
			$html .= $this->part( $field, $ctx, 'code', '<span class="lbf-pay-code">' . $this->input( 'text', $field, $value['code'], $ctx, array( 'maxlength' => '40', 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false' ), 'code' )
				. '<button type="button" class="lbf-pay-apply" data-lbf-code hidden>' . esc_html__( 'Apply', 'liberonda-forms' ) . '</button></span><span class="lbf-help" role="status" data-lbf-code-said></span>' );
		}
		$html .= '<div class="lbf-pay-bill lbf-pay-wide" data-lbf-bill>' . $this->bill( $doc, $set, $value, $ctx ) . '</div><span class="lbf-sr" aria-live="polite" data-lbf-bill-said></span>';
		$html .= $this->ways( $field, $doc, $set, $value['provider'], $currency, $ctx );
		if ( '' !== $set['note_message'] ) {
			$html .= '<div class="lbf-help lbf-pay-wide">' . wp_kses_post( $set['note_message'] ) . '</div>';
		}
		return '<div class="lbf-parts lbf-pay">' . $html . '</div>';
	}

	/** One part with its name and its message. */
	private function part( array $field, array $ctx, $part, $control, $group = false ): string {
		$id    = $ctx['id'] . '-' . $part;
		$names = $this->parts();
		$name  = esc_html( isset( $field['part_labels'][ $part ] ) && '' !== $field['part_labels'][ $part ] ? $field['part_labels'][ $part ] : $names[ $part ] );
		$label = $group ? '<span class="lbf-pay-name" id="' . esc_attr( $id ) . '-name">' . $name . '</span>' : '<label for="' . esc_attr( $id ) . '">' . $name . '</label>';
		$error = empty( $ctx['part_errors'][ $part ] ) ? '' : '<span class="lbf-error" id="' . esc_attr( $id ) . '-error">' . wp_kses_post( $ctx['part_errors'][ $part ] ) . '</span>';
		return '<div class="lbf-part lbf-pay-wide" data-lbf-part="' . esc_attr( $part ) . '"' . ( $group ? ' role="group" aria-labelledby="' . esc_attr( $id ) . '-name"' : '' ) . '>' . $label . $control . $error . '</div>';
	}

	/** One radio button. */
	private function radio( array $field, array $ctx, $part, $n, $value, $label, $checked ): string {
		$own = array( 'id' => $ctx['id'] . '-' . $part . ( $n ? '-' . $n : '' ) );
		return '<label class="lbf-choice"><input type="radio" ' . trim( $this->attrs( array( 'placeholder' => '' ) + $field, $ctx, $own, $part ) ) . ' value="' . self::val( $value ) . '"' . ( $checked ? ' checked' : '' ) . '> <span class="lbf-choice-label">' . esc_html( $label ) . '</span></label>';
	}

	/** The amounts to choose from, and a box for another one. */
	private function amounts( array $field, array $set, $chosen, $currency, array $ctx ): string {
		$lang  = $ctx['lang'];
		$html  = '';
		$found = '' === $chosen;
		foreach ( $set['choices'] as $n => $choice ) {
			$units  = (int) Units::of( $choice, $currency );
			$on     = '' !== $chosen && self::UNREAD !== $chosen && Units::of( $chosen, $currency ) === $units;
			$found  = $found || $on;
			$html  .= $this->radio( $field, $ctx, 'amount', $n, $choice, Units::show( $units, $currency, $lang ), $on );
		}
		$free = $set['other'] || ! $set['choices'];
		if ( $set['choices'] ) {
			if ( $free ) {
				$html .= $this->radio( $field, $ctx, 'amount', count( $set['choices'] ), self::OTHER, __( 'Another amount', 'liberonda-forms' ), ! $found );
			}
			$html = '<span class="lbf-choices lbf-as-buttons">' . $html . '</span>';
		}
		if ( $free ) {
			$own   = array(
				'name'       => $ctx['name'] . '[own]',
				'inputmode'  => 'decimal',
				'maxlength'  => '20',
				'class'      => 'lbf-input lbf-pay-own',
				// Alone it has the name of the part; beside the choices it needs one.
				'id'         => $ctx['id'] . '-' . ( $set['choices'] ? 'own' : 'amount' ),
				'aria-label' => $set['choices'] ? __( 'Another amount', 'liberonda-forms' ) . ' (' . $currency . ')' : null,
			);
			$html .= '<span class="lbf-pay-free"><input type="text" ' . trim( $this->attrs( $field, $ctx, $own, 'amount' ) ) . ' value="' . self::val( $found || self::UNREAD === $chosen ? '' : Number::show( $chosen, $lang, true ) ) . '"> <span aria-hidden="true">' . esc_html( $currency ) . '</span></span>';
		}
		return $this->part( $field, $ctx, 'amount', $html, (bool) $set['choices'] );
	}

	/** The bill before the script is there: whole when nothing in it depends on the answers. */
	private function bill( array $doc, array $set, array $value, array $ctx ): string {
		if ( 'fixed' !== $set['source'] || ! empty( $set['when'] ) ) {
			return '<p class="lbf-pay-later">' . esc_html__( 'You see the total on the next page, before you pay.', 'liberonda-forms' ) . '</p>';
		}
		$html = '';
		foreach ( Quote::shown( Quote::of( $doc, array( $this->key_of( $doc ) => array( 'repeat' => $value['repeat'] ) ), 0, $ctx['lang'] ), $ctx['lang'] ) as $row ) {
			$html .= '<tr class="lbf-pay-' . esc_attr( $row['kind'] ) . '"><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['amount'] ) . '</td></tr>';
		}
		return '<table>' . $html . '</table>';
	}

	private function key_of( array $doc ): string {
		return (string) Form_Settings::field( $doc )['key'];
	}

	/** The ways to pay, when there is more than one. */
	private function ways( array $field, array $doc, array $set, $chosen, $currency, array $ctx ): string {
		$offered = Gateways::offered( $set, null, $currency, 'always' === $set['repeat'] ? $set : null );
		if ( count( $offered ) < 2 ) {
			return '';
		}
		$chosen = isset( $offered[ $chosen ] ) ? $chosen : (string) key( $offered );
		$html   = '';
		$n      = 0;
		foreach ( $offered as $id => $one ) {
			$html .= $this->radio( $field, $ctx, 'provider', $n++, $id, $one->label(), $id === $chosen );
		}
		return $this->part( $field, $ctx, 'provider', '<span class="lbf-choices">' . $html . '</span>', true );
	}
}
