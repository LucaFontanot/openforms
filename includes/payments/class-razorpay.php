<?php
/**
 * Razorpay.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Services\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Payment links, and the hosted page of a subscription.
 *
 * @internal
 */
class Razorpay extends Gateway {

	use Provider_Values;

	const ID      = 'razorpay';
	const REPEATS = true;

	const LEAST = array( 'INR' => 100 );

	/** Counted here in another way than at Razorpay. */
	const OTHER = array( 'BHD', 'IQD', 'JOD', 'KWD', 'OMR', 'TND', 'BIF', 'DJF', 'GNF', 'KMF', 'RWF', 'VUV' );

	/** Years a subscription without an end lasts: Razorpay wants a number of payments, for a hundred years at most. */
	const YEARS = 30;

	const PERIODS = array(
		'day'   => 'daily',
		'week'  => 'weekly',
		'month' => 'monthly',
		'year'  => 'yearly',
	);

	const EVENTS = array( 'payment_link.paid', 'payment_link.expired', 'payment_link.cancelled', 'refund.processed', 'subscription.charged', 'subscription.pending', 'subscription.halted', 'subscription.cancelled', 'subscription.completed' );

	public function about(): array {
		return array(
			'name'     => 'Razorpay',
			'category' => 'payment',
			'text'     => __( 'UPI, cards, netbanking and wallets on the payment page of Razorpay. Subscriptions too.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the Razorpay dashboard open Account & Settings, then API keys, and create a key. Test mode and live mode have one each.', 'liberonda-forms' ),
				/* translators: %s: names of events. */
				sprintf( __( 'Under Webhooks add the address below with a secret of your choice, for these events: %s.', 'liberonda-forms' ), implode( ', ', self::EVENTS ) ),
				__( 'Enter the same secret here.', 'liberonda-forms' ),
				__( 'After a first payment for a subscription people stay on the page of Razorpay: it does not lead back to the site.', 'liberonda-forms' ),
			),
			'link'     => 'https://dashboard.razorpay.com/app/website-app-settings/api-keys',
		);
	}

	public function label(): string {
		return __( 'UPI, card and other methods', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::setting( 'client', __( 'Key ID', 'liberonda-forms' ), array( 'required' => true, 'help' => __( 'Starts with rzp_test_ or rzp_live_.', 'liberonda-forms' ) ) ),
			self::secret( __( 'Key secret', 'liberonda-forms' ), 'secret' ),
			self::secret( __( 'Webhook secret', 'liberonda-forms' ), 'hook' ),
		);
	}

	protected function base(): string {
		return 'https://api.razorpay.com/v1';
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( $this->own( 'client' ), $this->own( 'secret' ) ) );
	}

	public function takes( $units, $currency, $repeat = null ): bool {
		if ( in_array( $currency, self::OTHER, true ) || ( $repeat && 'day' === $repeat['unit'] && $repeat['every'] < 7 ) ) {
			return false;
		}
		return parent::takes( $units, $currency, $repeat ) && ( ! $repeat || $units >= 100 );
	}

	public function test() {
		if ( 0 === strpos( $this->own( 'client' ), $this->testing() ? 'rzp_live_' : 'rzp_test_' ) ) {
			return self::no( $this->testing() ? __( 'This is a live key: for tests use one that starts with rzp_test_.', 'liberonda-forms' ) : __( 'This is a key for tests: real payments need one that starts with rzp_live_.', 'liberonda-forms' ) );
		}
		$found = $this->get( '/payments', array( 'count' => 1 ) );
		return is_wp_error( $found ) ? $found : ( $this->testing() ? __( 'Razorpay, test mode', 'liberonda-forms' ) : __( 'Razorpay, live mode', 'liberonda-forms' ) );
	}

	public function start( array $payment, array $order ) {
		if ( $order['repeat'] ) {
			return $this->subscribe( $payment, $order );
		}
		$data = array(
			'amount'          => $payment['amount'],
			'currency'        => $payment['currency'],
			'accept_partial'  => false,
			'description'     => self::cut( $order['title'], 250 ),
			'reference_id'    => self::named( $order ),
			'notify'          => array(
				'sms'   => false,
				'email' => false,
			),
			'reminder_enable' => false,
			'notes'           => array( 'uid' => $payment['uid'] ),
			'callback_url'    => $order['back'],
			'callback_method' => 'get',
			// A quarter of an hour at least, half a year at most.
			'expire_by'       => time() + min( 180 * DAY_IN_SECONDS, max( 20 * MINUTE_IN_SECONDS, $order['expires'] - time() ) ),
		);
		if ( '' !== $order['email'] ) {
			$data['customer'] = array( 'email' => $order['email'] );
		}
		$out = $this->call( 'POST', '/payment_links/', array(
			'json'    => $data,
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out['data'], 'id' ),
			'url' => (string) self::at( $out['data'], 'short_url' ),
		);
	}

	private function subscribe( array $payment, array $order ) {
		$plan = $this->plan( $payment, $order );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$repeat = $order['repeat'];
		$year   = array( 'day' => 365, 'week' => 52, 'month' => 12, 'year' => 1 );
		$out    = $this->call( 'POST', '/subscriptions', array(
			'json'    => array(
				'plan_id'         => $plan,
				'total_count'     => $repeat['times'] ? (int) $repeat['times'] : max( 1, intdiv( self::YEARS * $year[ $repeat['unit'] ], (int) $repeat['every'] ) ),
				'customer_notify' => false,
				'notes'           => array( 'uid' => $payment['uid'] ),
			),
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out['data'], 'id' ),
			'url' => (string) self::at( $out['data'], 'short_url' ),
		);
	}

	/** The plan for an amount and a rhythm. The same one serves everybody who pays the same. */
	private function plan( array $payment, array $order ) {
		$name   = self::cut( $order['title'], 200 );
		$repeat = $order['repeat'];
		$mark   = md5( wp_json_encode( array( $this->own( 'client' ), $name, $payment['amount'], $payment['currency'], $repeat['unit'], $repeat['every'] ) ) );
		$plans  = (array) $this->state( 'plans' );
		if ( ! empty( $plans[ $mark ] ) ) {
			return $plans[ $mark ];
		}
		$out = $this->call( 'POST', '/plans', array(
			'json'    => array(
				'period'   => self::PERIODS[ $repeat['unit'] ],
				'interval' => (int) $repeat['every'],
				'item'     => array(
					'name'     => $name,
					'amount'   => $payment['amount'],
					'currency' => $payment['currency'],
				),
			),
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$id = (string) self::at( $out['data'], 'id' );
		if ( '' === $id ) {
			return self::no( __( 'Razorpay did not make the plan of the subscription.', 'liberonda-forms' ) );
		}
		$plans[ $mark ] = $id;
		$this->remember( array( 'plans' => array_slice( $plans, -100, null, true ) ) );
		return $id;
	}

	public function ask( array $payment ) {
		if ( 0 === strpos( $payment['ref'], 'sub_' ) ) {
			return $this->first( $payment );
		}
		if ( 0 !== strpos( $payment['ref'], 'plink_' ) ) {
			return null;
		}
		$got = $this->get( '/payment_links/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$now  = (string) self::at( $got, 'status' );
		$more = array(
			'ref'      => $payment['ref'],
			'amount'   => (int) self::at( $got, 'amount_paid' ),
			'currency' => (string) self::at( $got, 'currency' ),
			'uid'      => (string) self::at( $got, 'notes', 'uid' ),
		);
		if ( 'paid' !== $now ) {
			$states = array( 'expired' => 'expired', 'cancelled' => 'expired', 'partially_paid' => 'processing' );
			return self::answer( isset( $states[ $now ] ) ? $states[ $now ] : 'waiting', $more );
		}
		foreach ( (array) self::at( $got, 'payments' ) as $one ) {
			if ( 'captured' === self::at( $one, 'status' ) ) {
				$more['charge'] = (string) self::at( $one, 'payment_id' );
				$more['method'] = (string) self::at( $one, 'method' );
			}
		}
		if ( ! empty( $more['charge'] ) ) {
			$more['refunded'] = $this->given( $more['charge'], (int) $payment['refunded'] );
		}
		return self::answer( 'paid', $more );
	}

	/** What was given back of a payment; what was known when Razorpay does not answer. */
	private function given( $id, $known ) {
		$one = $this->get( '/payments/' . rawurlencode( $id ) );
		return is_wp_error( $one ) ? $known : max( $known, (int) self::at( $one, 'amount_refunded' ) );
	}

	/** Where a subscription stands before its first payment is known. */
	private function first( array $payment ) {
		$found = $this->get( '/subscriptions/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$now  = (string) self::at( $found, 'status' );
		$more = array(
			'ref' => $payment['ref'],
			'uid' => (string) self::at( $found, 'notes', 'uid' ),
		);
		if ( 'created' === $now || 'expired' === $now ) {
			return self::answer( 'created' === $now ? 'waiting' : 'expired', $more );
		}
		$more['subscription'] = $payment['ref'];

		$all = $this->renewals( array( 'subscription' => $payment['ref'] ) + $payment );
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		if ( $all ) {
			$more['refunded'] = $this->given( $all[0]['charge'], (int) $payment['refunded'] );
			return $more + $all[0];
		}
		return self::answer( 'cancelled' === $now ? 'expired' : 'processing', $more );
	}

	public function renewals( array $payment ) {
		$found = $this->get( '/invoices', array(
			'subscription_id' => $payment['subscription'],
			'count'           => 100,
		) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$out = array();
		foreach ( (array) self::at( $found, 'items' ) as $one ) {
			if ( 'paid' === self::at( $one, 'status' ) && self::at( $one, 'payment_id' ) ) {
				$out[] = self::answer( 'paid', array(
					'amount'       => (int) self::at( $one, 'amount_paid' ),
					'currency'     => (string) self::at( $one, 'currency' ),
					'ref'          => (string) self::at( $one, 'id' ),
					'charge'       => (string) self::at( $one, 'payment_id' ),
					'subscription' => $payment['subscription'],
					'at'           => (int) self::at( $one, 'paid_at' ),
				) );
			}
		}
		usort( $out, static function ( $a, $b ) {
			return $a['at'] <=> $b['at'];
		} );
		return $out;
	}

	public function event( $body, array $headers, array $params ) {
		$secret = $this->own( 'hook' );
		$given  = isset( $headers['x-razorpay-signature'] ) ? (string) $headers['x-razorpay-signature'] : '';
		if ( '' === $secret || ! hash_equals( hash_hmac( 'sha256', $body, $secret ), $given ) ) {
			return self::forged();
		}
		$event = json_decode( $body, true );
		$type  = (string) self::at( $event, 'event' );
		$about = self::at( $event, 'payload' );
		if ( 0 === strpos( $type, 'payment_link.' ) ) {
			return array_filter( array(
				'uid' => self::at( $about, 'payment_link', 'entity', 'notes', 'uid' ),
				'ref' => self::at( $about, 'payment_link', 'entity', 'id' ),
			) );
		}
		if ( 0 === strpos( $type, 'subscription.' ) ) {
			return array_filter( array(
				'uid'          => self::at( $about, 'subscription', 'entity', 'notes', 'uid' ),
				'subscription' => self::at( $about, 'subscription', 'entity', 'id' ),
			) );
		}
		return 0 === strpos( $type, 'refund.' ) ? array_filter( array( 'charge' => self::at( $about, 'refund', 'entity', 'payment_id' ) ) ) : array();
	}

	public function refund( array $payment, $units, $key ) {
		if ( '' === $payment['charge'] ) {
			return self::no( __( 'Razorpay does not say which payment to refund. Do it in its dashboard.', 'liberonda-forms' ) );
		}
		$out = $this->call( 'POST', '/payments/' . rawurlencode( $payment['charge'] ) . '/refund', array(
			'json'    => array(
				'amount' => (int) $units,
				'speed'  => 'normal',
			),
			'headers' => array( 'X-Refund-Idempotency' => 'refund-' . md5( $key ) ),
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return 'failed' === self::at( $out['data'], 'status' ) ? self::no( __( 'Razorpay could not make the refund.', 'liberonda-forms' ) ) : array( 'ref' => (string) self::at( $out['data'], 'id' ) );
	}

	public function subscription( array $payment ) {
		$found = $this->get( '/subscriptions/' . rawurlencode( $payment['subscription'] ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$now = (string) self::at( $found, 'status' );
		if ( in_array( $now, array( 'cancelled', 'completed', 'expired' ), true ) ) {
			return 'ended';
		}
		return in_array( $now, array( 'pending', 'halted', 'paused' ), true ) ? 'paused' : 'active';
	}

	public function cancel( array $payment ) {
		$out = $this->call( 'POST', '/subscriptions/' . rawurlencode( $payment['subscription'] ) . '/cancel', array( 'json' => array( 'cancel_at_cycle_end' => false ) ) );
		return is_wp_error( $out ) ? $out : true;
	}
}
