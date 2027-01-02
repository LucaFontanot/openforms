<?php
/**
 * PayPal.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Orders for single payments, plans and subscriptions for repeated ones. The person approves on
 * PayPal; the money is taken when the site asks how the approved order stands.
 *
 * @internal
 */
class Paypal extends Gateway {

	const ID      = 'paypal';
	const REPEATS = true;

	const CURRENCIES = array( 'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'NOK', 'NZD', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD' );

	const EVENTS = array( 'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.REVERSED', 'PAYMENT.SALE.COMPLETED', 'BILLING.SUBSCRIPTION.ACTIVATED', 'BILLING.SUBSCRIPTION.CANCELLED', 'BILLING.SUBSCRIPTION.EXPIRED', 'BILLING.SUBSCRIPTION.SUSPENDED', 'BILLING.SUBSCRIPTION.PAYMENT.FAILED' );

	public function about(): array {
		return array(
			'name'     => 'PayPal',
			'category' => 'payment',
			'text'     => __( 'With a PayPal account, or with a card on the page of PayPal. Subscriptions too.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the PayPal developer dashboard open Apps & Credentials, create an app and copy its client ID and secret. Sandbox and live have an app each.', 'liberonda-forms' ),
				/* translators: %s: names of events. */
				sprintf( __( 'In the same app add a webhook with the address below, for these events: %s.', 'liberonda-forms' ), implode( ', ', self::EVENTS ) ),
				__( 'Copy the ID of that webhook: it proves that notices come from PayPal.', 'liberonda-forms' ),
			),
			'link'     => 'https://developer.paypal.com/dashboard/applications',
		);
	}

	protected function pair(): array {
		return array(
			self::setting( 'client', __( 'Client ID', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Client secret', 'liberonda-forms' ), 'secret' ),
			self::setting( 'hook', __( 'Webhook ID', 'liberonda-forms' ), array( 'required' => true ) ),
		);
	}

	protected function base(): string {
		return $this->testing() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
	}

	/** Forints have cents in this plugin and none at PayPal. */
	public function takes( $units, $currency, $repeat = null ): bool {
		return parent::takes( $units, $currency, $repeat ) && ( 'HUF' !== $currency || PHP_INT_MAX === $units || 0 === $units % 100 );
	}

	private static function money( $units, $currency ) {
		return array(
			'currency_code' => $currency,
			'value'         => 'HUF' === $currency ? (string) intdiv( $units, 100 ) : self::decimal( $units, $currency ),
		);
	}

	private static function units( $money ) {
		return (int) Units::of( self::at( $money, 'value' ), (string) self::at( $money, 'currency_code' ) );
	}

	/** The token PayPal gives for the keys, kept until shortly before it ends. */
	private function token( $fresh = false ) {
		$name  = 'liberonda_forms_paypal_' . md5( $this->own( 'client' ) . $this->own( 'secret' ) );
		$token = $fresh ? '' : Vault::open( (string) get_transient( $name ) );
		if ( $token ) {
			return $token;
		}
		$out = Http::send( 'POST', $this->base() . '/v1/oauth2/token', array(
			'headers' => array( 'Authorization' => Http::basic( $this->own( 'client' ), $this->own( 'secret' ) ) ),
			'form'    => array( 'grant_type' => 'client_credentials' ),
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$token = (string) self::at( $out['data'], 'access_token' );
		if ( '' === $token ) {
			return self::no( __( 'PayPal gave no access.', 'liberonda-forms' ) );
		}
		set_transient( $name, Vault::seal( $token ), max( 60, (int) self::at( $out['data'], 'expires_in' ) - 120 ) );
		return $token;
	}

	/** A request, again with a new token when the old one is refused. */
	private function send( $method, $path, array $args = array() ) {
		foreach ( array( false, true ) as $fresh ) {
			$token = $this->token( $fresh );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$sent             = $args + array( 'timeout' => self::PATIENCE );
			$sent['headers']  = ( isset( $args['headers'] ) ? $args['headers'] : array() ) + array( 'Authorization' => 'Bearer ' . $token );
			$out              = $this->call( $method, $path, $sent );
			if ( ! is_wp_error( $out ) || 401 !== self::status( $out ) ) {
				break;
			}
		}
		return is_wp_error( $out ) ? $out : $out['data'];
	}

	private static function status( \WP_Error $error ) {
		return (int) self::at( (array) $error->get_error_data(), 'http' );
	}

	public function test() {
		$token = $this->token( true );
		return is_wp_error( $token ) ? $token : ( $this->testing() ? __( 'PayPal, sandbox', 'liberonda-forms' ) : __( 'PayPal, live', 'liberonda-forms' ) );
	}

	/** The link of an answer with a name. */
	private static function link( array $data, array $names ) {
		foreach ( (array) self::at( $data, 'links' ) as $link ) {
			if ( in_array( self::at( $link, 'rel' ), $names, true ) ) {
				return (string) self::at( $link, 'href' );
			}
		}
		return '';
	}

	/** Five letters, language and country, or nothing. */
	private static function language( $lang ) {
		$tag = str_replace( '_', '-', (string) $lang );
		return preg_match( '/^[a-z]{2}-[A-Z]{2}/', $tag, $m ) ? $m[0] : '';
	}

	public function start( array $payment, array $order ) {
		$screen = array_filter( array(
			'brand_name'          => self::cut( wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ), 127 ),
			'locale'              => self::language( $order['lang'] ),
			'shipping_preference' => 'NO_SHIPPING',
			'return_url'          => $order['back'],
			'cancel_url'          => $order['cancel'],
		) );
		if ( $order['repeat'] ) {
			return $this->subscribe( $payment, $order, $screen );
		}
		$out = $this->send( 'POST', '/v2/checkout/orders', array(
			'headers' => array( 'PayPal-Request-Id' => $order['reference'] . '-' . $order['fresh'] ),
			'json'    => array(
				'intent'         => 'CAPTURE',
				'purchase_units' => array(
					array(
						'amount'      => self::money( $payment['amount'], $payment['currency'] ),
						'custom_id'   => $payment['uid'],
						'description' => self::cut( $order['title'], 127 ),
					),
				),
				'payment_source' => array( 'paypal' => array( 'experience_context' => $screen + array( 'user_action' => 'PAY_NOW' ) ) ),
			),
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out, 'id' ),
			'url' => self::link( $out, array( 'payer-action', 'approve' ) ),
		);
	}

	private function subscribe( array $payment, array $order, array $screen ) {
		$plan = $this->plan( $payment, $order );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$out = $this->send( 'POST', '/v1/billing/subscriptions', array(
			'headers' => array( 'PayPal-Request-Id' => $order['reference'] . '-' . $order['fresh'] ),
			'json'    => array(
				'plan_id'             => $plan,
				'custom_id'           => $payment['uid'],
				'application_context' => $screen + array( 'user_action' => 'SUBSCRIBE_NOW' ),
			),
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out, 'id' ),
			'url' => self::link( $out, array( 'approve' ) ),
		);
	}

	/** The plan for an amount and a rhythm. The same one serves everybody who pays the same. */
	private function plan( array $payment, array $order ) {
		$name  = self::cut( $order['title'], 127 );
		$repeat = $order['repeat'];
		$mark  = md5( wp_json_encode( array( $this->testing(), $this->own( 'client' ), $name, $payment['amount'], $payment['currency'], $repeat ) ) );
		$plans = (array) $this->state( 'plans' );
		if ( ! empty( $plans[ $mark ] ) ) {
			return $plans[ $mark ];
		}
		$product = $this->send( 'POST', '/v1/catalogs/products', array(
			'json'    => array( 'name' => $name, 'type' => 'SERVICE' ),
			'headers' => array( 'PayPal-Request-Id' => 'p' . $mark ),
		) );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$plan = $this->send( 'POST', '/v1/billing/plans', array(
			'headers' => array( 'PayPal-Request-Id' => 'l' . $mark ),
			'json'    => array(
				'product_id'          => (string) self::at( $product, 'id' ),
				'name'                => $name,
				'billing_cycles'      => array(
					array(
						'frequency'      => array(
							'interval_unit'  => strtoupper( $repeat['unit'] ),
							'interval_count' => (int) $repeat['every'],
						),
						'tenure_type'    => 'REGULAR',
						'sequence'       => 1,
						'total_cycles'   => (int) $repeat['times'],
						'pricing_scheme' => array( 'fixed_price' => self::money( $payment['amount'], $payment['currency'] ) ),
					),
				),
				'payment_preferences' => array( 'payment_failure_threshold' => 2 ),
			),
		) );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$plans[ $mark ] = (string) self::at( $plan, 'id' );
		$this->remember( array( 'plans' => array_slice( $plans, -100, null, true ) ) );
		return $plans[ $mark ];
	}

	public function ask( array $payment ) {
		if ( 0 === strpos( $payment['ref'], 'I-' ) ) {
			return $this->first( $payment );
		}
		if ( '' === $payment['ref'] || $payment['parent_id'] ) {
			return null;
		}
		$path  = '/v2/checkout/orders/' . rawurlencode( $payment['ref'] );
		$order = $this->send( 'GET', $path );
		if ( is_wp_error( $order ) ) {
			// An order nobody approved is forgotten after some hours.
			return 404 === self::status( $order ) ? self::answer( 'expired', array( 'ref' => $payment['ref'] ) ) : $order;
		}
		$price = self::at( $order, 'purchase_units', 0, 'amount' );
		if ( 'APPROVED' === self::at( $order, 'status' ) ) {
			if ( self::units( $price ) !== $payment['amount'] || self::at( $price, 'currency_code' ) !== $payment['currency'] ) {
				return self::answer( 'failed', array( 'ref' => $payment['ref'], 'error' => __( 'The order at PayPal is for another amount.', 'liberonda-forms' ) ) );
			}
			$done = $this->send( 'POST', $path . '/capture', array(
				'headers' => array(
					'PayPal-Request-Id' => 'c' . $payment['ref'],
					'Prefer'            => 'return=representation',
				),
				'json'    => '{}',
			) );
			if ( is_wp_error( $done ) ) {
				// Refused by the card or the account: the person may choose another one there.
				return 422 === self::status( $done ) ? self::answer( 'waiting', array( 'ref' => $payment['ref'], 'error' => $done->get_error_message() ) ) : $done;
			}
			$order = $done;
		}
		$paid = self::at( $order, 'purchase_units', 0, 'payments' );
		$one  = self::at( $paid, 'captures', 0 );
		if ( ! is_array( $one ) ) {
			return self::answer( 'VOIDED' === self::at( $order, 'status' ) ? 'expired' : 'waiting', array( 'ref' => $payment['ref'] ) );
		}
		$back = 0;
		foreach ( (array) self::at( $paid, 'refunds' ) as $refund ) {
			$back += is_array( $refund ) && 'COMPLETED' === self::at( $refund, 'status' ) ? self::units( self::at( $refund, 'amount' ) ) : 0;
		}
		return self::captured( $one, array(
			'ref'      => $payment['ref'],
			'refunded' => $back,
			'uid'      => (string) self::at( $order, 'purchase_units', 0, 'custom_id' ),
		) );
	}

	/** One capture as an answer. */
	private static function captured( array $one, array $more ) {
		$states = array( 'COMPLETED' => 'paid', 'PARTIALLY_REFUNDED' => 'paid', 'REFUNDED' => 'paid', 'PENDING' => 'processing', 'DECLINED' => 'failed', 'FAILED' => 'failed' );
		$now    = (string) self::at( $one, 'status' );
		$amount = self::at( $one, 'amount' );
		if ( ! is_array( $amount ) ) {
			$amount = self::at( $one, 'amount_with_breakdown', 'gross_amount' );
		}
		$units = self::units( $amount );
		if ( 'REFUNDED' === $now ) {
			$more['refunded'] = $units;
		}
		return self::answer( isset( $states[ $now ] ) ? $states[ $now ] : 'processing', $more + array(
			'amount'   => $units,
			'currency' => (string) self::at( $amount, 'currency_code' ),
			'charge'   => (string) self::at( $one, 'id' ),
			'method'   => 'paypal',
		) );
	}

	/** Where a subscription stands before its first payment is known. */
	private function first( array $payment ) {
		$found = $this->send( 'GET', '/v1/billing/subscriptions/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$now = (string) self::at( $found, 'status' );
		if ( 'APPROVAL_PENDING' === $now ) {
			return self::answer( 'waiting', array( 'ref' => $payment['ref'] ) );
		}
		$all = $this->renewals( array( 'subscription' => $payment['ref'] ) + $payment );
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		$more = array(
			'ref'          => $payment['ref'],
			'subscription' => $payment['ref'],
			'uid'          => (string) self::at( $found, 'custom_id' ),
		);
		if ( $all ) {
			return $more + $all[0];
		}
		return self::answer( in_array( $now, array( 'CANCELLED', 'EXPIRED' ), true ) ? 'expired' : 'processing', $more );
	}

	public function renewals( array $payment ) {
		$found = $this->send( 'GET', '/v1/billing/subscriptions/' . rawurlencode( $payment['subscription'] ) . '/transactions', array(
			'query' => array(
				'start_time' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $payment['created_at'] . ' UTC' ) - DAY_IN_SECONDS ),
				'end_time'   => gmdate( 'Y-m-d\TH:i:s\Z', time() + DAY_IN_SECONDS ),
			),
		) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$out = array();
		foreach ( (array) self::at( $found, 'transactions' ) as $one ) {
			if ( is_array( $one ) ) {
				$out[] = self::captured( $one, array(
					'ref'          => (string) self::at( $one, 'id' ),
					'subscription' => $payment['subscription'],
					'at'           => (int) strtotime( (string) self::at( $one, 'time' ) ),
				) );
			}
		}
		usort( $out, static function ( $a, $b ) {
			return $a['at'] <=> $b['at'];
		} );
		return $out;
	}

	public function subscription( array $payment ) {
		$found = $this->send( 'GET', '/v1/billing/subscriptions/' . rawurlencode( $payment['subscription'] ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$now = (string) self::at( $found, 'status' );
		return in_array( $now, array( 'CANCELLED', 'EXPIRED' ), true ) ? 'ended' : ( 'SUSPENDED' === $now ? 'paused' : 'active' );
	}

	public function event( $body, array $headers, array $params ) {
		$json = array();
		foreach ( array( 'auth-algo' => 'auth_algo', 'cert-url' => 'cert_url', 'transmission-id' => 'transmission_id', 'transmission-sig' => 'transmission_sig', 'transmission-time' => 'transmission_time' ) as $header => $name ) {
			$json[ $name ] = isset( $headers[ 'paypal-' . $header ] ) ? $headers[ 'paypal-' . $header ] : '';
		}
		$event = json_decode( $body, true );
		if ( ! is_array( $event ) || in_array( '', $json, true ) || '' === $this->own( 'hook' ) ) {
			return self::forged();
		}
		$json['webhook_id'] = $this->own( 'hook' );
		// The event as it came, byte for byte: written again it would have another signature.
		$answer = $this->send( 'POST', '/v1/notifications/verify-webhook-signature', array( 'json' => substr( wp_json_encode( $json ), 0, -1 ) . ',"webhook_event":' . $body . '}' ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 'SUCCESS' !== self::at( $answer, 'verification_status' ) ) {
			return self::forged();
		}
		$type  = (string) self::at( $event, 'event_type' );
		$about = self::at( $event, 'resource' );
		if ( ! in_array( $type, self::EVENTS, true ) ) {
			return array();
		}
		if ( 0 === strpos( $type, 'BILLING.' ) ) {
			return array(
				'uid'          => self::at( $about, 'custom_id' ),
				'subscription' => self::at( $about, 'id' ),
			);
		}
		if ( 0 === strpos( $type, 'PAYMENT.SALE.' ) ) {
			return array( 'subscription' => self::at( $about, 'billing_agreement_id' ) );
		}
		$order = 0 === strpos( $type, 'CHECKOUT.' );
		return array(
			'uid' => $order ? self::at( $about, 'purchase_units', 0, 'custom_id' ) : self::at( $about, 'custom_id' ),
			'ref' => $order ? self::at( $about, 'id' ) : self::at( $about, 'supplementary_data', 'related_ids', 'order_id' ),
		);
	}

	public function refund( array $payment, $units, $key ) {
		if ( '' !== $payment['subscription'] ) {
			return self::no( __( 'Payments of a subscription are refunded in your PayPal account. Write the refund down here afterwards.', 'liberonda-forms' ) );
		}
		$out = $this->send( 'POST', '/v2/payments/captures/' . rawurlencode( $payment['charge'] ) . '/refund', array(
			'headers' => array( 'PayPal-Request-Id' => $key ),
			'json'    => array( 'amount' => self::money( $units, $payment['currency'] ) ),
		) );
		if ( ! is_wp_error( $out ) && in_array( self::at( $out, 'status' ), array( 'FAILED', 'CANCELLED' ), true ) ) {
			return self::no( __( 'PayPal could not make the refund.', 'liberonda-forms' ) );
		}
		return is_wp_error( $out ) ? $out : array( 'ref' => (string) self::at( $out, 'id' ) );
	}

	public function cancel( array $payment ) {
		$out = $this->send( 'POST', '/v1/billing/subscriptions/' . rawurlencode( $payment['subscription'] ) . '/cancel', array( 'json' => array( 'reason' => 'Cancelled by the merchant' ) ) );
		return is_wp_error( $out ) ? $out : true;
	}
}
