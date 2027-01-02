<?php
/**
 * Mollie.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Payments on the page of Mollie. A subscription starts with a first payment that gives a mandate;
 * the following ones are made by Mollie.
 *
 * @internal
 */
class Mollie extends Gateway {

	use Provider_Values;

	const ID      = 'mollie';

	/** Unknown ids that one network may send in an hour. */
	const UNKNOWN = 30;
	const REPEATS = true;

	/** The address for notices goes with each payment. */
	const HOOK = false;

	const CURRENCIES = array( 'EUR', 'AED', 'AUD', 'BRL', 'CAD', 'CHF', 'CZK', 'DKK', 'GBP', 'HKD', 'HUF', 'ILS', 'ISK', 'JPY', 'MXN', 'MYR', 'NOK', 'NZD', 'PHP', 'PLN', 'RON', 'RUB', 'SEK', 'SGD', 'THB', 'TWD', 'USD', 'ZAR' );

	const LANGUAGES = array( 'en_US', 'en_GB', 'en_BE', 'en_NL', 'ca_ES', 'cs_CZ', 'da_DK', 'de_DE', 'de_AT', 'de_CH', 'de_LU', 'el_GR', 'es_ES', 'fi_FI', 'fr_FR', 'fr_BE', 'fr_LU', 'hu_HU', 'is_IS', 'it_IT', 'lt_LT', 'lv_LV', 'nb_NO', 'nl_NL', 'nl_BE', 'pl_PL', 'pt_PT', 'sk_SK', 'sl_SI', 'sv_SE', 'tr_TR' );

	const STATES = array(
		'open'       => 'waiting',
		'pending'    => 'processing',
		'authorized' => 'processing',
		'paid'       => 'paid',
		'canceled'   => 'failed',
		'failed'     => 'failed',
		'expired'    => 'expired',
	);

	public function about(): array {
		return array(
			'name'     => 'Mollie',
			'category' => 'payment',
			'text'     => __( 'iDEAL, Bancontact, cards, PayPal, SEPA and more, on the payment page of Mollie. Subscriptions too.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the Mollie dashboard open Developers, then API keys, and copy the key for tests and the live key.', 'liberonda-forms' ),
				__( 'Switch on the ways to pay you want in the settings of your Mollie profile. Subscriptions need cards or SEPA direct debit.', 'liberonda-forms' ),
			),
			'link'     => 'https://my.mollie.com/dashboard/developers/api-keys',
		);
	}

	public function label(): string {
		return __( 'Card, bank and other methods', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ), 'secret', __( 'Starts with test_ or live_.', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.mollie.com/v2';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->own( 'secret' ) );
	}

	public function test() {
		if ( 0 !== strpos( $this->own( 'secret' ), $this->testing() ? 'test_' : 'live_' ) ) {
			return self::no( $this->testing() ? __( 'This is not a key for tests: those start with test_.', 'liberonda-forms' ) : __( 'This is not a live key: those start with live_.', 'liberonda-forms' ) );
		}
		$found = $this->get( '/profiles/me' );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$name = (string) self::at( $found, 'name' );
		return '' !== $name ? $name : 'Mollie';
	}

	private static function money( $units, $currency ) {
		return array(
			'currency' => $currency,
			'value'    => self::decimal( $units, $currency ),
		);
	}

	private static function units( $money ) {
		return self::counted( self::at( $money, 'value' ), (string) self::at( $money, 'currency' ) );
	}

	/** Mollie refuses addresses it cannot reach, such as those of a site on the computer of its developer. */
	private static function notices( array $order ) {
		$host = strtolower( (string) wp_parse_url( $order['hook'], PHP_URL_HOST ) );
		return strpos( $host, '.' ) && ! preg_match( '/(^127\.|\.(test|local|localhost)$)/', $host ) ? array( 'webhookUrl' => $order['hook'] ) : array();
	}

	public function start( array $payment, array $order ) {
		$data = array(
			'amount'      => self::money( $payment['amount'], $payment['currency'] ),
			'description' => self::cut( $order['title'], 230 ) . ' ' . $order['reference'],
			'redirectUrl' => $order['back'],
			'cancelUrl'   => $order['cancel'],
			'metadata'    => array( 'uid' => $payment['uid'] ),
		) + self::notices( $order );
		$lang = self::locale( $order['lang'], self::LANGUAGES );
		if ( '' !== $lang ) {
			$data['locale'] = $lang;
		}
		$key = $order['reference'] . '-' . $order['fresh'];
		if ( $order['repeat'] ) {
			$person = $this->call( 'POST', '/customers', array(
				'json'    => array( 'metadata' => array( 'uid' => $payment['uid'] ) ) + array_filter( array( 'email' => $order['email'] ) ),
				'headers' => array( 'Idempotency-Key' => 'c-' . $key ),
				'timeout' => self::PATIENCE,
			) );
			if ( is_wp_error( $person ) ) {
				return $person;
			}
			$data['customerId']   = (string) self::at( $person['data'], 'id' );
			$data['sequenceType'] = 'first';
		}
		$out = $this->call( 'POST', '/payments', array(
			'json'    => $data,
			'headers' => array( 'Idempotency-Key' => $key ),
			'timeout' => self::PATIENCE,
		) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out['data'], 'id' ),
			'url' => (string) self::at( $out['data'], '_links', 'checkout', 'href' ),
		);
	}

	public function ask( array $payment ) {
		if ( 0 !== strpos( $payment['ref'], 'tr_' ) ) {
			return null;
		}
		$got = $this->get( '/payments/' . rawurlencode( $payment['ref'] ) );
		return is_wp_error( $got ) ? $got : self::told( $got );
	}

	/** A payment as an answer. */
	private static function told( array $one ) {
		$now   = (string) self::at( $one, 'status' );
		$units = self::units( self::at( $one, 'amount' ) );
		$id    = (string) self::at( $one, 'id' );
		$at    = self::at( $one, 'paidAt' );
		return self::answer(
			isset( self::STATES[ $now ] ) ? self::STATES[ $now ] : 'waiting',
			array(
				'amount'       => $units,
				'currency'     => (string) self::at( $one, 'amount', 'currency' ),
				'ref'          => $id,
				'charge'       => $id,
				'refunded'     => min( $units, self::units( self::at( $one, 'amountRefunded' ) ) + self::units( self::at( $one, 'amountChargedBack' ) ) ),
				'method'       => (string) self::at( $one, 'method' ),
				'subscription' => (string) self::at( $one, 'subscriptionId' ),
				'uid'          => (string) self::at( $one, 'metadata', 'uid' ),
				'at'           => (int) strtotime( (string) ( $at ? $at : self::at( $one, 'createdAt' ) ) ),
			)
		);
	}

	/** Notices are not signed and say only an id: what it is about is asked. */
	public function event( $body, array $headers, array $params ) {
		$id = isset( $params['id'] ) ? $params['id'] : '';
		if ( ! is_string( $id ) || ! preg_match( '/^tr_[A-Za-z0-9]{4,60}$/D', $id ) ) {
			return array();
		}
		if ( Store::by( self::ID, 'ref', $id ) ) {
			return array( 'ref' => $id );
		}
		// A payment Mollie made by itself, for a subscription. Anybody can send an id: after too many that
		// Mollie does not know, one network is not listened to for a while, and Mollie sends again later.
		$net = 'mnu' . Counter::hash( Counter::network( Counter::client_ip() ) );
		if ( Counter::count( $net ) >= self::UNKNOWN ) {
			return new \WP_Error( 'liberonda_forms_pay_later', 'Please send this again later.' );
		}
		$got = $this->get( '/payments/' . rawurlencode( $id ) );
		if ( is_wp_error( $got ) ) {
			if ( 404 !== self::refusal( $got ) ) {
				return $got;
			}
			Counter::add( $net );
			return array();
		}
		$subscription = (string) self::at( $got, 'subscriptionId' );
		return '' !== $subscription ? array( 'subscription' => $subscription ) : array_filter( array(
			'uid' => (string) self::at( $got, 'metadata', 'uid' ),
			'ref' => $id,
		) );
	}

	public function refund( array $payment, $units, $key ) {
		$out = $this->call( 'POST', '/payments/' . rawurlencode( $payment['charge'] ) . '/refunds', array(
			'json'    => array( 'amount' => self::money( $units, $payment['currency'] ) ),
			'headers' => array( 'Idempotency-Key' => $key ),
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return in_array( self::at( $out['data'], 'status' ), array( 'failed', 'canceled' ), true ) ? self::no( __( 'Mollie could not make the refund.', 'liberonda-forms' ) ) : array( 'ref' => (string) self::at( $out['data'], 'id' ) );
	}

	/** How often the form asked for the money; the first time was the payment itself. */
	private static function times( array $payment ) {
		return (int) self::at( $payment, 'details', 'bill', 'repeat', 'times' );
	}

	public function complete( array $payment ): bool {
		return 'subscription' !== $payment['kind'] || '' !== $payment['subscription'] || 1 === self::times( $payment );
	}

	/** The first payment gave the mandate: now Mollie is told to take the next ones. */
	public function settled( array $payment, array $order ) {
		if ( ! $order['repeat'] ) {
			return true;
		}
		$person = $this->person( $payment );
		if ( is_wp_error( $person ) ) {
			return $person;
		}
		$path = '/customers/' . rawurlencode( $person ) . '/subscriptions';
		$old  = $this->get( $path );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		// The customer was made for this payment alone, so a subscription it has is this one.
		$known = (string) self::at( $old, '_embedded', 'subscriptions', 0, 'id' );
		if ( '' !== $known ) {
			return array( 'subscription' => $known );
		}
		$repeat = $order['repeat'];
		$every  = (int) $repeat['every'];
		$paid   = (int) strtotime( ! empty( $payment['paid_at'] ) ? $payment['paid_at'] . ' UTC' : 'now' );
		$data   = array(
			'amount'      => self::money( $payment['amount'], $payment['currency'] ),
			'interval'    => 'year' === $repeat['unit'] ? 12 * $every . ' months' : $every . ' ' . $repeat['unit'] . 's',
			'startDate'   => self::next( $paid, $repeat['unit'], $every ),
			'description' => self::cut( $order['title'], 230 ) . ' ' . $order['reference'],
			'metadata'    => array( 'uid' => $payment['uid'] ),
		) + self::notices( $order );
		if ( $repeat['times'] ) {
			$data['times'] = (int) $repeat['times'] - 1;
		}
		$out = $this->call( 'POST', $path, array(
			'json'    => $data,
			'headers' => array( 'Idempotency-Key' => 's-' . $payment['uid'] ),
		) );
		return is_wp_error( $out ) ? $out : array( 'subscription' => (string) self::at( $out['data'], 'id' ) );
	}

	/** A date one period later; a month without that day ends before it. */
	private static function next( $from, $unit, $every ) {
		if ( 'day' === $unit || 'week' === $unit ) {
			return gmdate( 'Y-m-d', $from + $every * ( 'week' === $unit ? WEEK_IN_SECONDS : DAY_IN_SECONDS ) );
		}
		$month = (int) gmdate( 'n', $from ) - 1 + $every * ( 'year' === $unit ? 12 : 1 );
		$first = gmmktime( 0, 0, 0, $month % 12 + 1, 1, (int) gmdate( 'Y', $from ) + intdiv( $month, 12 ) );
		return gmdate( 'Y-m-', $first ) . sprintf( '%02d', min( (int) gmdate( 'j', $from ), (int) gmdate( 't', $first ) ) );
	}

	/** The customer of a payment. */
	private function person( array $payment ) {
		$got = $this->get( '/payments/' . rawurlencode( $payment['charge'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$id = (string) self::at( $got, 'customerId' );
		return '' !== $id ? $id : self::no( __( 'Mollie knows no customer for this payment.', 'liberonda-forms' ) );
	}

	/** Address of the subscription of a payment. */
	private function path( array $payment ) {
		$person = $this->person( $payment );
		return is_wp_error( $person ) ? $person : '/customers/' . rawurlencode( $person ) . '/subscriptions/' . rawurlencode( $payment['subscription'] );
	}

	/** The payments Mollie made by itself; the first one is not on its list. */
	public function renewals( array $payment ) {
		$path = $this->path( $payment );
		$got  = is_wp_error( $path ) ? $path : $this->get( $path . '/payments', array( 'limit' => 250 ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$out = array_map( array( self::class, 'told' ), array_filter( (array) self::at( $got, '_embedded', 'payments' ), 'is_array' ) );
		usort( $out, static function ( $a, $b ) {
			return $a['at'] <=> $b['at'];
		} );
		return $out;
	}

	public function subscription( array $payment ) {
		$path = $this->path( $payment );
		$got  = is_wp_error( $path ) ? $path : $this->get( $path );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$now = (string) self::at( $got, 'status' );
		return in_array( $now, array( 'canceled', 'completed' ), true ) ? 'ended' : ( 'suspended' === $now ? 'paused' : 'active' );
	}

	public function cancel( array $payment ) {
		$path = $this->path( $payment );
		$out  = is_wp_error( $path ) ? $path : $this->call( 'DELETE', $path );
		return is_wp_error( $out ) ? $out : true;
	}
}
