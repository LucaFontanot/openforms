<?php
/**
 * Square.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Payment links of Square. A subscription is a link with a plan; the plan is made once for each
 * amount and rhythm.
 *
 * @internal
 */
class Square extends Gateway {

	use Provider_Values;

	const ID      = 'square';
	const REPEATS = true;

	/** Written against this version of the API. */
	const VERSION = '2026-11-18';

	/** Invoices of a subscription that are looked at in one go. */
	const ROUND = 12;

	const CURRENCIES = array( 'USD', 'CAD', 'GBP', 'EUR', 'AUD', 'JPY' );

	/** The rhythms Square knows, by unit and number. */
	const CADENCES = array(
		'day 1'    => 'DAILY',
		'day 30'   => 'THIRTY_DAYS',
		'week 1'   => 'WEEKLY',
		'week 2'   => 'EVERY_TWO_WEEKS',
		'month 1'  => 'MONTHLY',
		'month 2'  => 'EVERY_TWO_MONTHS',
		'month 3'  => 'QUARTERLY',
		'month 4'  => 'EVERY_FOUR_MONTHS',
		'month 6'  => 'EVERY_SIX_MONTHS',
		'month 12' => 'ANNUAL',
		'year 1'   => 'ANNUAL',
	);

	const STATES = array(
		'COMPLETED' => 'paid',
		'APPROVED'  => 'processing',
		'PENDING'   => 'processing',
		'CANCELED'  => 'failed',
		'FAILED'    => 'failed',
	);

	const EVENTS = array( 'payment.created', 'payment.updated', 'refund.created', 'refund.updated', 'invoice.payment_made', 'subscription.updated' );

	public function about(): array {
		return array(
			'name'     => 'Square',
			'category' => 'payment',
			'text'     => __( 'Cards and wallets on the payment page of Square, in the currency of your location. Subscriptions too.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the Square developer dashboard open your application and copy the access token. Sandbox and production have one each.', 'liberonda-forms' ),
				__( 'Under Locations copy the ID of the location that receives the money.', 'liberonda-forms' ),
				/* translators: %s: names of events. */
				sprintf( __( 'Under Webhooks add a subscription with the address below, for these events: %s.', 'liberonda-forms' ), implode( ', ', self::EVENTS ) ),
				__( 'Copy the signature key of that webhook subscription.', 'liberonda-forms' ),
			),
			'link'     => 'https://developer.squareup.com/apps',
		);
	}

	public function label(): string {
		return __( 'Card', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'Access token', 'liberonda-forms' ), 'secret' ),
			self::setting( 'location', __( 'Location ID', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Webhook signature key', 'liberonda-forms' ), 'hook' ),
		);
	}

	protected function base(): string {
		return $this->testing() ? 'https://connect.squareupsandbox.com' : 'https://connect.squareup.com';
	}

	protected function auth(): array {
		return array(
			'Authorization'  => 'Bearer ' . $this->own( 'secret' ),
			'Square-Version' => self::VERSION,
		);
	}

	public function takes( $units, $currency, $repeat = null ): bool {
		$all = (array) $this->state( 'currencies' );
		$own = isset( $all[ $this->own( 'location' ) ] ) ? $all[ $this->own( 'location' ) ] : '';
		return parent::takes( $units, $currency, $repeat ) && ( '' === $own || $own === $currency ) && ( ! $repeat || '' !== self::cadence( $repeat ) );
	}

	private static function cadence( array $repeat ) {
		$name = $repeat['unit'] . ' ' . (int) $repeat['every'];
		return isset( self::CADENCES[ $name ] ) ? self::CADENCES[ $name ] : '';
	}

	public function test() {
		$found = $this->get( '/v2/locations/' . rawurlencode( $this->own( 'location' ) ) );
		if ( is_wp_error( $found ) ) {
			return 404 === self::refusal( $found ) ? self::no( __( 'Square does not know this location.', 'liberonda-forms' ) ) : $found;
		}
		$code = (string) self::at( $found, 'location', 'currency' );
		if ( 'ACTIVE' !== self::at( $found, 'location', 'status' ) ) {
			return self::no( __( 'This location is not active at Square.', 'liberonda-forms' ) );
		}
		$all                             = (array) $this->state( 'currencies' );
		$all[ $this->own( 'location' ) ] = $code;
		$this->remember( array( 'currencies' => array_slice( $all, -4, null, true ) ) );
		return trim( (string) self::at( $found, 'location', 'name' ) . ' ' . $code );
	}

	private static function money( $units, $currency ) {
		return array(
			'amount'   => (int) $units,
			'currency' => $currency,
		);
	}

	public function start( array $payment, array $order ) {
		$place = $this->own( 'location' );
		$name  = self::cut( $order['title'], 200 );
		$price = self::money( $payment['amount'], $payment['currency'] );
		$data  = array(
			'idempotency_key'  => self::named( $order ),
			'checkout_options' => array(
				'redirect_url'             => $order['back'],
				'allow_tipping'            => false,
				'ask_for_shipping_address' => false,
				'enable_coupon'            => false,
			),
			'payment_note'     => $name . ' ' . $order['reference'],
		);
		if ( $order['repeat'] ) {
			$plan = $this->plan( $payment, $order );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			$data['quick_pay'] = array(
				'name'        => $name,
				'price_money' => $price,
				'location_id' => $place,
			);

			$data['checkout_options']['subscription_plan_id'] = $plan;
		} else {
			$data['order'] = array(
				'location_id'  => $place,
				'reference_id' => $order['reference'],
				'metadata'     => array( 'uid' => $payment['uid'] ),
				'line_items'   => array(
					array(
						'name'             => $name,
						'quantity'         => '1',
						'base_price_money' => $price,
					),
				),
			);
		}
		if ( '' !== $order['email'] ) {
			$data['pre_populated_data'] = array( 'buyer_email' => $order['email'] );
		}
		$out = $this->call( 'POST', '/v2/online-checkout/payment-links', array(
			'json'    => $data,
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out['data'], 'payment_link', 'order_id' ),
			'url' => (string) self::at( $out['data'], 'payment_link', 'url' ),
		);
	}

	/** Name under which a plan is kept. */
	private function plan_mark( array $payment, array $order ) {
		return md5( wp_json_encode( array( $this->testing(), $this->own( 'location' ), self::cut( $order['title'], 200 ), $payment['amount'], $payment['currency'], $order['repeat'] ) ) );
	}

	/** The plan for an amount and a rhythm. The same one serves everybody who pays the same. */
	private function plan( array $payment, array $order ) {
		$mark  = $this->plan_mark( $payment, $order );
		$plans = (array) $this->state( 'plans' );
		if ( ! empty( $plans[ $mark ] ) ) {
			return $plans[ $mark ];
		}
		$name = self::cut( $order['title'], 200 );
		$plan = $this->thing( 'p' . $mark, array(
			'type'                   => 'SUBSCRIPTION_PLAN',
			'id'                     => '#plan',
			'subscription_plan_data' => array(
				'name'      => $name,
				'all_items' => true,
			),
		) );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$phase = array(
			'cadence' => self::cadence( $order['repeat'] ),
			'ordinal' => 0,
			'pricing' => array(
				'type'  => 'STATIC',
				'price' => self::money( $payment['amount'], $payment['currency'] ),
			),
		);
		if ( $order['repeat']['times'] ) {
			$phase['periods'] = (int) $order['repeat']['times'];
		}
		$kind = $this->thing( 'v' . $mark, array(
			'type'                             => 'SUBSCRIPTION_PLAN_VARIATION',
			'id'                               => '#variation',
			'subscription_plan_variation_data' => array(
				'name'                 => $name,
				'subscription_plan_id' => $plan,
				'phases'               => array( $phase ),
			),
		) );
		if ( is_wp_error( $kind ) ) {
			return $kind;
		}
		$plans[ $mark ] = $kind;
		$this->remember( array( 'plans' => array_slice( $plans, -100, null, true ) ) );
		return $kind;
	}

	/** Put something in the catalogue of the shop and tell its name. */
	private function thing( $key, array $object ) {
		$out = $this->call( 'POST', '/v2/catalog/object', array(
			'json'    => array(
				'idempotency_key' => $key,
				'object'          => $object,
			),
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$id = (string) self::at( $out['data'], 'catalog_object', 'id' );
		return '' !== $id ? $id : self::no( __( 'Square did not make the plan of the subscription.', 'liberonda-forms' ) );
	}

	public function ask( array $payment ) {
		if ( '' === $payment['ref'] || ! empty( $payment['parent_id'] ) && 'double' !== $payment['kind'] ) {
			return null;
		}
		$got = $this->get( '/v2/orders/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$order = self::at( $got, 'order' );
		$more  = array(
			'ref' => $payment['ref'],
			'uid' => (string) self::at( $order, 'metadata', 'uid' ),
		);
		$id    = self::tender( $order );
		if ( '' === $id ) {
			return self::answer( 'CANCELED' === self::at( $order, 'state' ) ? 'expired' : 'waiting', $more );
		}
		$paid = $this->get( '/v2/payments/' . rawurlencode( $id ) );
		return is_wp_error( $paid ) ? $paid : self::told( (array) self::at( $paid, 'payment' ), $more );
	}

	/** Name of the payment that paid an order. */
	private static function tender( $order ) {
		$one = self::at( $order, 'tenders', 0 );
		return (string) ( self::at( $one, 'payment_id' ) ? self::at( $one, 'payment_id' ) : self::at( $one, 'id' ) );
	}

	/** A payment as an answer. */
	private static function told( array $one, array $more ) {
		$now = (string) self::at( $one, 'status' );
		return self::answer( isset( self::STATES[ $now ] ) ? self::STATES[ $now ] : 'processing', $more + array(
			'amount'   => (int) self::at( $one, 'amount_money', 'amount' ),
			'currency' => (string) self::at( $one, 'amount_money', 'currency' ),
			'charge'   => (string) self::at( $one, 'id' ),
			'refunded' => (int) self::at( $one, 'refunded_money', 'amount' ),
			'method'   => strtolower( (string) self::at( $one, 'source_type' ) ),
		) );
	}

	public function event( $body, array $headers, array $params ) {
		$secret = $this->own( 'hook' );
		$given  = isset( $headers['x-square-hmacsha256-signature'] ) ? (string) $headers['x-square-hmacsha256-signature'] : '';
		$real   = base64_encode( hash_hmac( 'sha256', $this->hook_url() . $body, $secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( '' === $secret || ! hash_equals( $real, $given ) ) {
			return self::forged();
		}
		$event = json_decode( $body, true );
		$type  = (string) self::at( $event, 'type' );
		$about = self::at( $event, 'data', 'object' );
		if ( 0 === strpos( $type, 'payment.' ) ) {
			return array_filter( array(
				'ref'    => self::at( $about, 'payment', 'order_id' ),
				'charge' => self::at( $about, 'payment', 'id' ),
			) );
		}
		if ( 0 === strpos( $type, 'refund.' ) ) {
			return array_filter( array( 'charge' => self::at( $about, 'refund', 'payment_id' ) ) );
		}
		if ( 0 === strpos( $type, 'invoice.' ) ) {
			return array_filter( array( 'subscription' => self::at( $about, 'invoice', 'subscription_id' ) ) );
		}
		return 0 === strpos( $type, 'subscription.' ) ? array_filter( array( 'subscription' => self::at( $about, 'subscription', 'id' ) ) ) : array();
	}

	public function refund( array $payment, $units, $key ) {
		$out = $this->call( 'POST', '/v2/refunds', array(
			'json' => array(
				'idempotency_key' => strlen( $key ) > 45 ? md5( $key ) : $key,
				'payment_id'      => $payment['charge'],
				'amount_money'    => self::money( $units, $payment['currency'] ),
			),
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return in_array( self::at( $out['data'], 'refund', 'status' ), array( 'REJECTED', 'FAILED' ), true ) ? self::no( __( 'Square could not make the refund.', 'liberonda-forms' ) ) : array( 'ref' => (string) self::at( $out['data'], 'refund', 'id' ) );
	}

	public function complete( array $payment ): bool {
		return 'subscription' !== $payment['kind'] || '' !== $payment['subscription'];
	}

	/** Square makes the subscription by itself once the link was paid: find out its name. */
	public function settled( array $payment, array $order ) {
		if ( ! $order['repeat'] ) {
			return true;
		}
		$paid = $this->get( '/v2/payments/' . rawurlencode( $payment['charge'] ) );
		if ( is_wp_error( $paid ) ) {
			return $paid;
		}
		$person = (string) self::at( $paid, 'payment', 'customer_id' );
		$plans  = (array) $this->state( 'plans' );
		$mark   = $this->plan_mark( $payment, $order );
		$plan   = isset( $plans[ $mark ] ) ? $plans[ $mark ] : '';
		$found  = '' === $person ? array() : $this->call( 'POST', '/v2/subscriptions/search', array(
			'json' => array(
				'query' => array(
					'filter' => array(
						'customer_ids' => array( $person ),
						'location_ids' => array( $this->own( 'location' ) ),
					),
				),
			),
		) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$best = array();
		foreach ( (array) self::at( $found, 'data', 'subscriptions' ) as $one ) {
			$fits = '' === $plan || self::at( $one, 'plan_variation_id' ) === $plan;
			// The same person may have bought the same thing before.
			if ( $fits && ! Store::by( self::ID, 'subscription', self::at( $one, 'id' ) ) && ( ! $best || strcmp( (string) self::at( $one, 'created_at' ), (string) self::at( $best, 'created_at' ) ) > 0 ) ) {
				$best = $one;
			}
		}
		$id = (string) self::at( $best, 'id' );
		return '' !== $id ? array( 'subscription' => $id ) : self::no( __( 'The subscription is not at Square yet.', 'liberonda-forms' ) );
	}

	/** The subscription of a payment as Square has it. */
	private function agreement( array $payment ) {
		$got = $this->get( '/v2/subscriptions/' . rawurlencode( $payment['subscription'] ) );
		return is_wp_error( $got ) ? $got : (array) self::at( $got, 'subscription' );
	}

	public function renewals( array $payment ) {
		$found = $this->agreement( $payment );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$out   = array();
		$start = ! empty( $payment['paid_at'] ) ? (int) strtotime( $payment['paid_at'] . ' UTC' ) : 0;
		// Newest first, back to one that is written down already.
		foreach ( array_slice( (array) self::at( $found, 'invoice_ids' ), 0, self::ROUND ) as $name ) {
			$got = $this->get( '/v2/invoices/' . rawurlencode( (string) $name ) );
			if ( is_wp_error( $got ) ) {
				return $got;
			}
			$bill = self::at( $got, 'invoice' );
			if ( 'PAID' !== self::at( $bill, 'status' ) ) {
				continue;
			}
			$order = $this->get( '/v2/orders/' . rawurlencode( (string) self::at( $bill, 'order_id' ) ) );
			$id    = is_wp_error( $order ) ? '' : self::tender( self::at( $order, 'order' ) );
			$paid  = '' === $id ? $order : $this->get( '/v2/payments/' . rawurlencode( $id ) );
			if ( is_wp_error( $paid ) ) {
				return $paid;
			}
			if ( '' === $id ) {
				continue;
			}
			$at    = (int) strtotime( (string) self::at( $bill, 'created_at' ) );
			$first = $id === $payment['charge'] || self::at( $bill, 'order_id' ) === $payment['ref'] || ( $start && $at < $start + 12 * HOUR_IN_SECONDS );
			$out[] = self::told( (array) self::at( $paid, 'payment' ), array(
				'ref'          => (string) $name,
				'subscription' => $payment['subscription'],
				'first'        => $first,
				'at'           => $at,
			) );
			if ( $first || Store::by( self::ID, 'charge', $id ) ) {
				break;
			}
		}
		return array_reverse( $out );
	}

	public function subscription( array $payment ) {
		$found = $this->agreement( $payment );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$now = (string) self::at( $found, 'status' );
		// With a date for its end it runs out the time that was paid, and takes nothing more.
		if ( in_array( $now, array( 'CANCELED', 'COMPLETED', 'DEACTIVATED' ), true ) || self::at( $found, 'canceled_date' ) ) {
			return 'ended';
		}
		return 'PAUSED' === $now ? 'paused' : 'active';
	}

	public function cancel( array $payment ) {
		$out = $this->call( 'POST', '/v2/subscriptions/' . rawurlencode( $payment['subscription'] ) . '/cancel', array( 'json' => '{}' ) );
		return is_wp_error( $out ) ? $out : true;
	}
}
