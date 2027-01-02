<?php
/**
 * Nexi XPay.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The hosted page of XPay, through the API with a key. The older one, with an alias and a MAC, is
 * closed to new shops.
 *
 * @internal
 */
class Nexi extends Gateway {

	use Provider_Values;

	const ID = 'nexi';

	/** The address for notices goes with each payment. */
	const HOOK = false;

	/** Those whose smallest unit is the same here and there. */
	const CURRENCIES = array( 'EUR', 'ALL', 'AOA', 'ARS', 'AUD', 'AED', 'AZN', 'BAM', 'BRL', 'CAD', 'CHF', 'CLP', 'CNY', 'COP', 'CZK', 'DKK', 'EGP', 'GBP', 'HKD', 'HUF', 'INR', 'JPY', 'KRW', 'MXN', 'MYR', 'NGN', 'NOK', 'PHP', 'PLN', 'QAR', 'RON', 'RSD', 'SAR', 'SEK', 'SGD', 'THB', 'TRY', 'TWD', 'USD', 'VND', 'ZAR' );

	/** Languages of the page, by those of the site. */
	const LANGUAGES = array( 'it' => 'ita', 'en' => 'eng', 'es' => 'spa', 'fr' => 'fra', 'de' => 'deu', 'ru' => 'rus', 'pt' => 'por', 'ja' => 'jpn', 'ar' => 'ara', 'zh' => 'zha', 'el' => 'ell', 'sl' => 'slv', 'cs' => 'cze', 'sk' => 'slk', 'hu' => 'hun', 'ro' => 'ron', 'pl' => 'pol', 'hr' => 'hrv', 'bs' => 'bos' );

	const FAILED = array( 'DECLINED', 'DENIED_BY_RISK', 'THREEDS_FAILED', 'FAILED' );

	public function about(): array {
		return array(
			'name'     => 'Nexi XPay',
			'category' => 'payment',
			'text'     => __( 'Cards and other methods on the payment page of Nexi. Single payments.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the XPay back office open Terminals, then API keys, and create a key for your terminal.', 'liberonda-forms' ),
				__( 'For tests use the key of the sandbox that Nexi gives to developers.', 'liberonda-forms' ),
				__( 'A contract with an alias and a MAC key only is of the older kind: ask Nexi for a terminal with API keys.', 'liberonda-forms' ),
			),
			'link'     => 'https://xpay.nexigroup.com/',
		);
	}

	public function label(): string {
		return __( 'Card', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ), 'secret' ),
		);
	}

	protected function base(): string {
		return ( $this->testing() ? 'https://xpaysandbox.nexigroup.com' : 'https://xpay.nexigroup.com' ) . '/api/phoenix-0.0/psp/api/v1';
	}

	protected function auth(): array {
		return array(
			'X-Api-Key'      => $this->own( 'secret' ),
			'Correlation-Id' => wp_generate_uuid4(),
		);
	}

	public function test() {
		$found = $this->get( '/orders', array( 'maxRecords' => 1 ) );
		if ( is_wp_error( $found ) ) {
			return 401 === self::refusal( $found ) ? self::no( __( 'Nexi did not accept the key. Check that it is for the mode you chose: the sandbox has keys of its own.', 'liberonda-forms' ) ) : $found;
		}
		return $this->testing() ? __( 'Nexi XPay, sandbox', 'liberonda-forms' ) : __( 'Nexi XPay, live', 'liberonda-forms' );
	}

	public function start( array $payment, array $order ) {
		$ref  = self::named( $order );
		$lang = strtolower( substr( (string) $order['lang'], 0, 2 ) );
		$data = array(
			'order'          => array(
				'orderId'     => $ref,
				'amount'      => (string) $payment['amount'],
				'currency'    => $payment['currency'],
				'description' => self::cut( $order['title'], 255 ),
				'customField' => $payment['uid'],
			),
			'paymentSession' => array(
				'actionType'      => 'PAY',
				'amount'          => (string) $payment['amount'],
				'language'        => isset( self::LANGUAGES[ $lang ] ) ? self::LANGUAGES[ $lang ] : 'eng',
				'resultUrl'       => $order['back'],
				'cancelUrl'       => $order['cancel'],
				'notificationUrl' => $order['hook'],
				'captureType'     => 'IMPLICIT',
			),
		);
		if ( '' !== $order['email'] ) {
			$data['order']['customerInfo'] = array( 'cardHolderEmail' => $order['email'] );
		}
		$out = $this->call( 'POST', '/orders/hpp', array(
			'json'    => $data,
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => $ref,
			'url' => (string) self::at( $out['data'], 'hostedPage' ),
		);
	}

	/** The operations of an order, oldest first. Empty when nobody has tried to pay. */
	private function operations( $ref ) {
		$got = $this->get( '/orders/' . rawurlencode( $ref ) );
		if ( is_wp_error( $got ) ) {
			return 404 === self::refusal( $got ) ? array() : $got;
		}
		$all = array_values( array_filter( (array) self::at( $got, 'operations' ), 'is_array' ) );
		usort( $all, static function ( $a, $b ) {
			return strcmp( (string) self::at( $a, 'operationTime' ), (string) self::at( $b, 'operationTime' ) );
		} );
		return $all;
	}

	/** The operation that took the money, or null. */
	private static function taken( array $all ) {
		$found = null;
		foreach ( $all as $one ) {
			$type = self::at( $one, 'operationType' );
			if ( 'EXECUTED' === self::at( $one, 'operationResult' ) && ( 'CAPTURE' === $type || ( 'AUTHORIZATION' === $type && ! $found ) ) ) {
				$found = $one;
			}
		}
		return $found;
	}

	public function ask( array $payment ) {
		if ( '' === $payment['ref'] ) {
			return null;
		}
		$all = $this->operations( $payment['ref'] );
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		$more = array( 'ref' => $payment['ref'] );
		$one  = self::taken( $all );
		if ( $one ) {
			$back = 0;
			foreach ( $all as $other ) {
				$given = in_array( self::at( $other, 'operationType' ), array( 'REFUND', 'VOID' ), true ) && in_array( self::at( $other, 'operationResult' ), array( 'EXECUTED', 'REFUNDED', 'VOIDED' ), true );
				$back += $given ? (int) self::at( $other, 'operationAmount' ) : 0;
			}
			$units = (int) self::at( $one, 'operationAmount' );
			return self::answer( 'paid', $more + array(
				'amount'   => $units,
				'currency' => (string) self::at( $one, 'operationCurrency' ),
				// An order has several operations; its own name is the one that stays.
				'charge'   => $payment['ref'],
				'refunded' => min( $units, $back ),
				'method'   => (string) ( self::at( $one, 'paymentCircuit' ) ? self::at( $one, 'paymentCircuit' ) : self::at( $one, 'paymentMethod' ) ),
			) );
		}
		$last = $all ? (string) self::at( end( $all ), 'operationResult' ) : '';
		if ( in_array( $last, self::FAILED, true ) ) {
			return self::answer( 'failed', $more + array( 'error' => __( 'The card was refused.', 'liberonda-forms' ) ) );
		}
		return self::answer( in_array( $last, array( 'AUTHORIZED', 'PENDING' ), true ) ? 'processing' : 'waiting', $more );
	}

	/** Notices carry no signature: they only say which order to ask about. */
	public function event( $body, array $headers, array $params ) {
		$id = self::at( json_decode( $body, true ), 'operation', 'orderId' );
		return is_string( $id ) && preg_match( '/^[0-9a-f]{20}$/D', $id ) ? array(
			'ref'   => $id,
			'start' => substr( $id, 0, 16 ),
		) : array();
	}

	public function refund( array $payment, $units, $key ) {
		$all = $this->operations( $payment['charge'] );
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		$id = (string) self::at( self::taken( $all ), 'operationId' );
		if ( '' === $id ) {
			return self::no( __( 'Nexi does not say which operation to refund. Do it in its back office.', 'liberonda-forms' ) );
		}
		$out = $this->call( 'POST', '/operations/' . rawurlencode( $id ) . '/refunds', array(
			'json'    => array(
				'amount'   => (string) $units,
				'currency' => $payment['currency'],
			),
			'headers' => array( 'Idempotency-Key' => substr( $key, 0, 128 ) ),
		) );
		return is_wp_error( $out ) ? $out : array( 'ref' => (string) self::at( $out['data'], 'operationId' ) );
	}
}
