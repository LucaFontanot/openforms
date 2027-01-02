<?php
/**
 * Stripe.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;


defined( 'ABSPATH' ) || exit;

/**
 * Stripe Checkout: cards, wallets, SEPA debit, Klarna and whatever else is switched on in the account.
 *
 * @internal
 */
class Stripe extends Gateway {

	const ID      = 'stripe';
	const REPEATS = true;

	/** Written against this version of the API. */
	const VERSION = '2026-09-30.endive';

	/** Seconds a notice may be old. */
	const TOLERANCE = 300;

	const LEAST = array( 'EUR' => 50, 'USD' => 50, 'GBP' => 30, 'CHF' => 50, 'JPY' => 50, 'AUD' => 50, 'CAD' => 50, 'BRL' => 50, 'INR' => 50, 'NZD' => 50, 'SGD' => 50, 'DKK' => 250, 'NOK' => 300, 'SEK' => 300, 'PLN' => 200, 'CZK' => 1500, 'HUF' => 17500, 'RON' => 200, 'BGN' => 100, 'AED' => 200, 'HKD' => 400, 'MXN' => 1000, 'MYR' => 200, 'THB' => 1000 );

	/** Counted without cents in this plugin and in hundredths at Stripe, always with two zeros. */
	const HUNDREDTHS = array( 'ISK', 'UGX' );

	const LANGUAGES = array( 'bg', 'cs', 'da', 'de', 'el', 'en', 'en-GB', 'es', 'es-419', 'et', 'fi', 'fil', 'fr', 'fr-CA', 'hr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'mt', 'nb', 'nl', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh', 'zh-HK', 'zh-TW' );

	const EVENTS = array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired', 'charge.refunded', 'invoice.paid', 'invoice.payment_failed', 'customer.subscription.updated', 'customer.subscription.deleted' );

	public function about(): array {
		return array(
			'name'     => 'Stripe',
			'category' => 'payment',
			'text'     => __( 'Cards, Apple Pay, Google Pay, SEPA debit, Klarna and more, on the payment page of Stripe. Subscriptions too.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the Stripe dashboard open Developers, then API keys, and copy the secret key. A restricted key works too, with the right to write Checkout Sessions, Refunds and Subscriptions and to read Payment Intents and Invoices.', 'liberonda-forms' ),
				/* translators: %s: names of events. */
				sprintf( __( 'Open Webhooks and add an endpoint with the address below, for these events: %s.', 'liberonda-forms' ), implode( ', ', self::EVENTS ) ),
				__( 'Copy the signing secret of that endpoint, which starts with whsec_.', 'liberonda-forms' ),
				__( 'Choose which ways to pay people see under Settings, Payment methods, in Stripe.', 'liberonda-forms' ),
			),
			'link'     => 'https://dashboard.stripe.com/apikeys',
		);
	}

	public function label(): string {
		return __( 'Card and other methods', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'Secret key', 'liberonda-forms' ), 'secret', __( 'Starts with sk_ or rk_.', 'liberonda-forms' ) ),
			self::secret( __( 'Webhook signing secret', 'liberonda-forms' ), 'hook', __( 'Starts with whsec_.', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.stripe.com/v1';
	}

	protected function auth(): array {
		return array(
			'Authorization'  => 'Bearer ' . $this->own( 'secret' ),
			'Stripe-Version' => self::VERSION,
		);
	}

	public function test() {
		$key = $this->own( 'secret' );
		if ( ! preg_match( $this->testing() ? '/^(sk|rk)_test_/' : '/^(sk|rk)_live_/', $key ) ) {
			return self::no( $this->testing() ? __( 'This is not a key for tests: those start with sk_test_ or rk_test_.', 'liberonda-forms' ) : __( 'This is not a live key: those start with sk_live_ or rk_live_.', 'liberonda-forms' ) );
		}
		$found = $this->get( '/checkout/sessions', array( 'limit' => 1 ) );
		return is_wp_error( $found ) ? $found : ( $this->testing() ? __( 'Stripe, test mode', 'liberonda-forms' ) : __( 'Stripe, live mode', 'liberonda-forms' ) );
	}

	/** Units as Stripe counts them, and back. */
	private static function count( $units, $currency, $back = false ) {
		$by = in_array( strtoupper( $currency ), self::HUNDREDTHS, true ) ? 100 : 1;
		return $back ? intdiv( (int) $units, $by ) : $units * $by;
	}

	public function start( array $payment, array $order ) {
		$line = 'line_items[0]';
		$data = array(
			'mode'                                            => $order['repeat'] ? 'subscription' : 'payment',
			$line . '[quantity]'                              => 1,
			$line . '[price_data][currency]'                  => strtolower( $payment['currency'] ),
			$line . '[price_data][unit_amount]'               => self::count( $payment['amount'], $payment['currency'] ),
			$line . '[price_data][product_data][name]'        => self::cut( $order['title'], 200 ),
			'client_reference_id'                             => $order['reference'],
			'metadata[uid]'                                   => $payment['uid'],
			'success_url'                                     => $order['back'],
			'cancel_url'                                      => $order['cancel'],
			'locale'                                          => self::locale( $order['lang'], self::LANGUAGES, 'auto' ),
			// Between half an hour and a day.
			'expires_at'                                      => time() + min( DAY_IN_SECONDS - 300, max( 2100, $order['expires'] - time() ) ),
		);
		if ( '' !== $order['email'] ) {
			$data['customer_email'] = $order['email'];
		}
		if ( $order['repeat'] ) {
			$data[ $line . '[price_data][recurring][interval]' ]       = $order['repeat']['unit'];
			$data[ $line . '[price_data][recurring][interval_count]' ] = $order['repeat']['every'];
			$data['subscription_data[metadata][uid]']                  = $payment['uid'];
		} else {
			$data['payment_intent_data[metadata][uid]'] = $payment['uid'];
			$data['payment_intent_data[description]']   = self::cut( $order['title'], 500 );
		}
		$out = $this->call( 'POST', '/checkout/sessions', array(
			'form'    => $data,
			// The same key with other values is refused, and the hour it ends is never the same.
			'headers' => array( 'Idempotency-Key' => $order['reference'] . '-' . $order['fresh'] . '-' . substr( md5( wp_json_encode( $data ) ), 0, 8 ) ),
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out['data'], 'id' ),
			'url' => (string) self::at( $out['data'], 'url' ),
		);
	}

	public function ask( array $payment ) {
		if ( 0 !== strpos( $payment['ref'], 'cs_' ) ) {
			return 0 === strpos( $payment['ref'], 'in_' ) ? $this->invoice( $payment ) : null;
		}
		$got = $this->get( '/checkout/sessions/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$paid  = 'paid' === self::at( $got, 'payment_status' );
		$state = $paid ? 'paid' : array( 'complete' => 'processing', 'expired' => 'expired', 'open' => 'waiting' );
		$code  = strtoupper( (string) self::at( $got, 'currency' ) );
		$out   = array(
			'amount'       => self::count( self::at( $got, 'amount_total' ), $code, true ),
			'currency'     => $code,
			'ref'          => (string) self::at( $got, 'id' ),
			'charge'       => (string) ( self::at( $got, 'payment_intent' ) ? self::at( $got, 'payment_intent' ) : self::at( $got, 'invoice' ) ),
			'subscription' => (string) self::at( $got, 'subscription' ),
			'uid'          => (string) self::at( $got, 'metadata', 'uid' ),
		);
		if ( ! $paid ) {
			$now   = (string) self::at( $got, 'status' );
			$state = isset( $state[ $now ] ) ? $state[ $now ] : 'waiting';
		}
		$intent = 0 === strpos( $out['charge'], 'pi_' ) && ( $paid || 'processing' === $state ) ? $this->get( '/payment_intents/' . rawurlencode( $out['charge'] ), array( 'expand[0]' => 'latest_charge' ) ) : null;
		if ( is_array( $intent ) ) {
			$out['refunded'] = self::count( (int) self::at( $intent, 'latest_charge', 'amount_refunded' ), $code, true );
			$out['method']   = (string) self::at( $intent, 'latest_charge', 'payment_method_details', 'type' );
			if ( ! $paid && 'requires_payment_method' === self::at( $intent, 'status' ) ) {
				// A debit that came back after the page was closed.
				$state        = 'failed';
				$out['error'] = (string) self::at( $intent, 'last_payment_error', 'message' );
			}
		}
		return self::answer( $state, $out );
	}

	/** A payment of a subscription. */
	private function invoice( array $payment ) {
		$got = $this->get( '/invoices/' . rawurlencode( $payment['ref'] ) );
		return is_wp_error( $got ) ? $got : self::billed( $got );
	}

	private static function billed( array $invoice ) {
		$states = array( 'paid' => 'paid', 'void' => 'expired', 'uncollectible' => 'failed' );
		$now    = (string) self::at( $invoice, 'status' );
		$code   = strtoupper( (string) self::at( $invoice, 'currency' ) );
		return self::answer(
			isset( $states[ $now ] ) ? $states[ $now ] : 'processing',
			array(
				'amount'       => self::count( (int) self::at( $invoice, 'amount_paid' ), $code, true ),
				'currency'     => $code,
				'ref'          => (string) self::at( $invoice, 'id' ),
				'charge'       => (string) self::at( $invoice, 'id' ),
				'subscription' => (string) self::at( $invoice, 'parent', 'subscription_details', 'subscription' ),
				'first'        => 'subscription_create' === self::at( $invoice, 'billing_reason' ),
				'at'           => (int) self::at( $invoice, 'created' ),
			)
		);
	}

	public function renewals( array $payment ) {
		$got = $this->get( '/invoices', array(
			'subscription' => $payment['subscription'],
			'limit'        => 100,
		) );
		return is_wp_error( $got ) ? $got : array_reverse( array_map( array( self::class, 'billed' ), array_filter( (array) self::at( $got, 'data' ), 'is_array' ) ) );
	}

	public function event( $body, array $headers, array $params ) {
		$parts = array( 't' => '', 'v1' => array() );
		foreach ( explode( ',', isset( $headers['stripe-signature'] ) ? $headers['stripe-signature'] : '' ) as $piece ) {
			$pair = explode( '=', trim( $piece ), 2 );
			if ( isset( $pair[1] ) && 't' === $pair[0] ) {
				$parts['t'] = $pair[1];
			} elseif ( isset( $pair[1] ) && 'v1' === $pair[0] ) {
				$parts['v1'][] = $pair[1];
			}
		}
		$secret = $this->own( 'hook' );
		$real   = hash_hmac( 'sha256', $parts['t'] . '.' . $body, $secret );
		$good   = false;
		foreach ( $parts['v1'] as $given ) {
			$good = hash_equals( $real, $given ) || $good;
		}
		if ( '' === $secret || ! $good || abs( time() - (int) $parts['t'] ) > self::TOLERANCE ) {
			return self::forged();
		}
		$event = json_decode( $body, true );
		$type  = (string) self::at( $event, 'type' );
		$about = self::at( $event, 'data', 'object' );
		if ( ! in_array( $type, self::EVENTS, true ) || ! is_array( $about ) ) {
			return array();
		}
		if ( 0 === strpos( $type, 'checkout.' ) ) {
			return array(
				'uid' => self::at( $about, 'metadata', 'uid' ),
				'ref' => self::at( $about, 'id' ),
			);
		}
		if ( 'charge.refunded' === $type ) {
			return array(
				'charge' => self::at( $about, 'payment_intent' ),
				'uid'    => self::at( $about, 'metadata', 'uid' ),
			);
		}
		return array( 'subscription' => 0 === strpos( $type, 'invoice.' ) ? self::at( $about, 'parent', 'subscription_details', 'subscription' ) : self::at( $about, 'id' ) );
	}

	public function refund( array $payment, $units, $key ) {
		$intent = $payment['charge'];
		if ( 0 === strpos( $intent, 'in_' ) ) {
			// An invoice says which payment paid it on a list of its own.
			$list = $this->get( '/invoice_payments', array(
				'invoice' => $intent,
				'status'  => 'paid',
				'limit'   => 1,
			) );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			$intent = self::at( $list, 'data', 0, 'payment', 'payment_intent' );
		}
		if ( ! is_string( $intent ) || '' === $intent ) {
			return self::no( __( 'Stripe does not say which charge to refund. Do it in its dashboard.', 'liberonda-forms' ) );
		}
		$out = $this->call( 'POST', '/refunds', array(
			'form'    => array(
				'payment_intent' => $intent,
				'amount'         => self::count( $units, $payment['currency'] ),
			),
			'headers' => array( 'Idempotency-Key' => $key ),
		) );
		if ( ! is_wp_error( $out ) && in_array( self::at( $out['data'], 'status' ), array( 'failed', 'canceled' ), true ) ) {
			return self::no( __( 'Stripe could not make the refund.', 'liberonda-forms' ) );
		}
		return is_wp_error( $out ) ? $out : array( 'ref' => (string) self::at( $out['data'], 'id' ) );
	}

	public function cancel( array $payment ) {
		$out = $this->call( 'DELETE', '/subscriptions/' . rawurlencode( $payment['subscription'] ) );
		return is_wp_error( $out ) ? $out : true;
	}

	/** How a subscription stands: active, paused, ended. */
	public function subscription( array $payment ) {
		$got = $this->get( '/subscriptions/' . rawurlencode( $payment['subscription'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$now = (string) self::at( $got, 'status' );
		return in_array( $now, array( 'canceled', 'incomplete_expired' ), true ) ? 'ended' : ( in_array( $now, array( 'past_due', 'unpaid', 'paused' ), true ) ? 'paused' : 'active' );
	}
}
