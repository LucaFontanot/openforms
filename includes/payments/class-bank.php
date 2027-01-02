<?php
/**
 * Bank transfer.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * The person reads where to send the money and which reference to write. The owner marks the
 * payment as paid when it is on the account. Nothing is asked of anybody.
 *
 * @internal
 */
class Bank extends Gateway {

	const ID      = 'bank';
	const REFUNDS = false;
	const OFFLINE = true;
	const HOOK    = false;
	const MODES   = false;

	public function about(): array {
		return array(
			'name'     => __( 'Bank transfer', 'liberonda-forms' ),
			'category' => 'payment',
			'text'     => __( 'Shows your account and a reference for the transfer. You mark the payment as paid when the money is there.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'Enter the account that receives the money, as it is written on your statement.', 'liberonda-forms' ),
				__( 'People see it after sending the form, with the amount and a reference that is different for each payment.', 'liberonda-forms' ),
			),
			'link'     => '',
		);
	}

	protected function pair(): array {
		return array(
			self::setting( 'holder', __( 'Account holder', 'liberonda-forms' ), array( 'required' => true ) ),
			self::setting( 'account', __( 'IBAN or account number', 'liberonda-forms' ), array( 'required' => true ) ),
			self::setting( 'bic', __( 'BIC or SWIFT code', 'liberonda-forms' ), array( 'help' => __( 'Needed for transfers from other countries.', 'liberonda-forms' ) ) ),
			self::setting( 'bank', __( 'Name of the bank', 'liberonda-forms' ) ),
			self::setting(
				'reason',
				__( 'Reason for the transfer', 'liberonda-forms' ),
				array(
					'default' => '{reference}',
					'help'    => __( '{reference} is the reference of the payment, {title} what is paid for. The reference is added when you leave it out.', 'liberonda-forms' ),
				)
			),
			self::setting( 'note', __( 'More to say', 'liberonda-forms' ), array( 'help' => __( 'Shown under the account, for example until when you wait for the money.', 'liberonda-forms' ) ) ),
		);
	}

	/** Letters and digits of the account. */
	private static function bare( $text ) {
		return strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $text ) );
	}

	/** Whether it is written like an IBAN. */
	private static function like_iban( $text ) {
		return (bool) preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', self::bare( $text ) );
	}

	/** Whether the check digits of an IBAN are right. */
	private static function right( $iban ) {
		$iban = self::bare( $iban );
		$rest = 0;
		foreach ( str_split( substr( $iban, 4 ) . substr( $iban, 0, 4 ) ) as $sign ) {
			$value = ctype_digit( $sign ) ? (int) $sign : ord( $sign ) - 55;
			$rest  = ( $rest * ( $value > 9 ? 100 : 10 ) + $value ) % 97;
		}
		return 1 === $rest;
	}

	/** Nobody is asked: the account is looked at here. */
	public function test() {
		$account = $this->own( 'account' );
		if ( '' === $this->own( 'holder' ) || '' === self::bare( $account ) ) {
			return self::no( __( 'Enter the account holder and the account.', 'liberonda-forms' ) );
		}
		if ( self::like_iban( $account ) && ! self::right( $account ) ) {
			return self::no( __( 'Check the IBAN: a letter or a digit is wrong.', 'liberonda-forms' ) );
		}
		$bic = self::bare( $this->own( 'bic' ) );
		if ( '' !== $bic && ! preg_match( '/^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/D', $bic ) ) {
			return self::no( __( 'A BIC has 8 or 11 letters and digits.', 'liberonda-forms' ) );
		}
		return self::shown( $account );
	}

	/** An IBAN in groups of four, as banks print it. */
	private static function shown( $account ) {
		return self::like_iban( $account ) ? trim( chunk_split( self::bare( $account ), 4, ' ' ) ) : $account;
	}

	/** What the person writes in the transfer: 140 letters are what a transfer in euros takes. */
	private function reason( array $order ) {
		$mark = strtoupper( $order['reference'] );
		$text = $this->own( 'reason' );
		$text = '' === $text ? '{reference}' : $text;
		$text = false === strpos( $text, '{reference}' ) ? '{reference} ' . $text : $text;
		$room = 140 - strlen( $mark ) - strlen( str_replace( array( '{reference}', '{title}' ), '', $text ) );
		return self::cut( strtr( $text, array(
			'{reference}' => $mark,
			'{title}'     => $room > 0 ? self::cut( $order['title'], $room ) : '',
		) ), 140 );
	}

	public function start( array $payment, array $order ) {
		$text = Languages::in(
			$order['lang'],
			function () use ( $payment, $order ) {
				$rows = array(
					__( 'Amount', 'liberonda-forms' )         => Units::show( $payment['amount'], $payment['currency'], $order['lang'] ),
					__( 'Account holder', 'liberonda-forms' ) => $this->own( 'holder' ),
					self::like_iban( $this->own( 'account' ) ) ? 'IBAN' : __( 'Account number', 'liberonda-forms' ) => self::shown( $this->own( 'account' ) ),
					'BIC'                               => $this->own( 'bic' ),
					__( 'Bank', 'liberonda-forms' )           => $this->own( 'bank' ),
					__( 'Reason for the transfer', 'liberonda-forms' ) => $this->reason( $order ),
				);
				$html = '<p>' . esc_html__( 'Please send the money to this account. Write the reason exactly as it is here: it tells us that the payment is yours.', 'liberonda-forms' ) . '</p><dl>';
				foreach ( $rows as $name => $value ) {
					if ( '' !== (string) $value ) {
						$html .= '<dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
					}
				}
				$note = $this->own( 'note' );
				return $html . '</dl>' . ( '' !== $note ? '<p>' . esc_html( $note ) . '</p>' : '' );
			}
		);
		return array(
			'ref'  => $order['reference'],
			'text' => $text,
		);
	}

	/** Only the owner sees the account. */
	public function ask( array $payment ) {
		return null;
	}

	public function refund( array $payment, $units, $key ) {
		return self::no( __( 'Send the money back with a transfer of your own, then write it down here.', 'liberonda-forms' ) );
	}
}
