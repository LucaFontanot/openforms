<?php
/**
 * SumUp.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The hosted checkout of SumUp.
 *
 * @internal
 */
class Sumup extends Gateway {

	use Provider_Values;

	const ID = 'sumup';

	/** The address for notices goes with each payment. */
	const HOOK = false;

	const CURRENCIES = array( 'EUR', 'BRL', 'CHF', 'CLP', 'COP', 'CZK', 'DKK', 'GBP', 'HUF', 'NOK', 'PLN', 'RON', 'SEK', 'USD' );

	const STATES = array(
		'PAID'    => 'paid',
		'FAILED'  => 'failed',
		'EXPIRED' => 'expired',
	);

	public function about(): array {
		return array(
			'name'     => 'SumUp',
			'category' => 'payment',
			'text'     => __( 'Cards, Apple Pay and Google Pay on the payment page of SumUp. Single payments, in the currency of your account.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In your SumUp account open the settings for developers and create a secret API key.', 'liberonda-forms' ),
				__( 'Copy the merchant code, which is in the profile of your business.', 'liberonda-forms' ),
				__( 'For tests create a sandbox account in the same place: it has its own key and merchant code.', 'liberonda-forms' ),
			),
			'link'     => 'https://me.sumup.com/settings/api-keys',
		);
	}

	public function label(): string {
		return __( 'Card', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ), 'secret' ),
			self::setting( 'merchant', __( 'Merchant code', 'liberonda-forms' ), array( 'required' => true ) ),
		);
	}

	protected function base(): string {
		return 'https://api.sumup.com';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->own( 'secret' ) );
	}

	/** The currency of the account, as it was when the keys were tested; '' when they were not. */
	private function currency() {
		$all  = (array) $this->state( 'currencies' );
		$name = $this->own( 'merchant' );
		return isset( $all[ $name ] ) ? (string) $all[ $name ] : '';
	}

	public function takes( $units, $currency, $repeat = null ): bool {
		$own = $this->currency();
		return parent::takes( $units, $currency, $repeat ) && ( '' === $own || $own === $currency );
	}

	public function test() {
		$found = $this->get( '/v1/merchants/' . rawurlencode( $this->own( 'merchant' ) ) );
		if ( is_wp_error( $found ) ) {
			return 404 === self::refusal( $found ) ? self::no( __( 'SumUp does not know this merchant code.', 'liberonda-forms' ) ) : $found;
		}
		if ( ! empty( $found['sandbox'] ) !== $this->testing() ) {
			return self::no( $this->testing() ? __( 'This is a real account: for tests use a sandbox account of SumUp.', 'liberonda-forms' ) : __( 'This is a sandbox account: real payments need the key of your own account.', 'liberonda-forms' ) );
		}
		$all                               = (array) $this->state( 'currencies' );
		$all[ $this->own( 'merchant' ) ] = (string) self::at( $found, 'default_currency' );
		$this->remember( array( 'currencies' => array_slice( $all, -4, null, true ) ) );
		$name = (string) self::at( $found, 'company', 'name' );
		return trim( ( '' !== $name ? $name : 'SumUp' ) . ' ' . (string) self::at( $found, 'default_currency' ) );
	}

	public function start( array $payment, array $order ) {
		$value = self::decimal( $payment['amount'], $payment['currency'] );
		$json  = wp_json_encode( array(
			'checkout_reference' => self::named( $order ),
			'amount'             => $value,
			'currency'           => $payment['currency'],
			'merchant_code'      => $this->own( 'merchant' ),
			'description'        => self::cut( $order['title'], 200 ),
			'return_url'         => $order['hook'],
			'redirect_url'       => $order['back'],
			'hosted_checkout'    => array( 'enabled' => true ),
		) );
		// A number with a point, written as it is: computed, 19.9 may become 19.899999.
		$json = str_replace( '"amount":"' . $value . '"', '"amount":' . $value, $json );
		$out  = $this->call( 'POST', '/v0.1/checkouts', array(
			'json'    => $json,
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out['data'], 'id' ),
			'url' => (string) self::at( $out['data'], 'hosted_checkout_url' ),
		);
	}

	public function ask( array $payment ) {
		if ( '' === $payment['ref'] ) {
			return null;
		}
		$got = $this->get( '/v0.1/checkouts/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$now  = (string) self::at( $got, 'status' );
		$code = (string) self::at( $got, 'currency' );
		$more = array(
			'ref'      => $payment['ref'],
			'currency' => $code,
			'amount'   => self::counted( self::at( $got, 'amount' ), $code ),
		);
		foreach ( (array) self::at( $got, 'transactions' ) as $one ) {
			if ( in_array( self::at( $one, 'status' ), array( 'SUCCESSFUL', 'REFUNDED' ), true ) ) {
				$more['charge']   = (string) self::at( $one, 'id' );
				$more['method']   = strtolower( (string) self::at( $one, 'payment_type' ) );
				$more['currency'] = (string) self::at( $one, 'currency' );
				$more['amount']   = self::counted( self::at( $one, 'amount' ), $more['currency'] );
				$more['refunded'] = $this->given( $more['charge'], $more['amount'], $more['currency'], (int) $payment['refunded'] );
				$now              = 'PAID';
				break;
			}
		}
		return self::answer( isset( self::STATES[ $now ] ) ? self::STATES[ $now ] : 'waiting', $more );
	}

	/** What was given back of a transaction; what was known when SumUp does not say. */
	private function given( $id, $amount, $currency, $known ) {
		if ( '' === $id ) {
			return $known;
		}
		$got = $this->get( '/v2.1/merchants/' . rawurlencode( $this->own( 'merchant' ) ) . '/transactions', array( 'id' => $id ) );
		if ( is_wp_error( $got ) ) {
			return $known;
		}
		$back = 0;
		foreach ( (array) self::at( $got, 'events' ) as $event ) {
			if ( 'REFUND' === self::at( $event, 'type' ) && in_array( self::at( $event, 'status' ), array( 'REFUNDED', 'SUCCESSFUL' ), true ) ) {
				$back += abs( self::counted( self::at( $event, 'amount' ), $currency ) );
			}
		}
		return max( $known, min( $amount, $back ) );
	}

	/** Notices are not signed: they only say which checkout to ask about. */
	public function event( $body, array $headers, array $params ) {
		$event = json_decode( $body, true );
		$id    = self::at( $event, 'id' );
		return 'CHECKOUT_STATUS_CHANGED' === self::at( $event, 'event_type' ) && is_string( $id ) && preg_match( '/^[A-Za-z0-9-]{8,80}$/D', $id ) ? array( 'ref' => $id ) : array();
	}

	public function refund( array $payment, $units, $key ) {
		if ( '' === $payment['charge'] ) {
			return self::no( __( 'SumUp does not say which transaction to refund. Do it in its dashboard.', 'liberonda-forms' ) );
		}
		$out = $this->call( 'POST', '/v1.0/merchants/' . rawurlencode( $this->own( 'merchant' ) ) . '/payments/' . rawurlencode( $payment['charge'] ) . '/refunds', array( 'json' => array( 'amount' => (int) $units ) ) );
		return is_wp_error( $out ) ? $out : array( 'ref' => (string) self::at( $out['data'], 'id' ) );
	}
}
