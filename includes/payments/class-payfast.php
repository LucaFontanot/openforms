<?php
/**
 * PayFast.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Services\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The person is sent to PayFast with a signed form. There is no way to ask about a payment by its
 * name here, so its signed notice, confirmed by PayFast itself, is what counts.
 *
 * @internal
 */
class Payfast extends Gateway {

	use Provider_Values;

	const ID      = 'payfast';
	const REPEATS = true;

	/** The address for notices goes with each payment. */
	const HOOK = false;

	const CURRENCIES = array( 'ZAR' );

	/** The smallest amount of a subscription, in cents. */
	const LEAST_REPEATED = 500;

	/** The rhythms PayFast knows, by unit and number. */
	const FREQUENCIES = array(
		'day 1'    => 1,
		'week 1'   => 2,
		'month 1'  => 3,
		'month 3'  => 4,
		'month 6'  => 5,
		'month 12' => 6,
		'year 1'   => 6,
	);

	public function about(): array {
		return array(
			'name'     => 'PayFast',
			'category' => 'payment',
			'text'     => __( 'Cards, instant EFT and more on the payment page of PayFast. South African rand only. Subscriptions too.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In your PayFast account copy the merchant ID and the merchant key.', 'liberonda-forms' ),
				__( 'In the settings of the account set a security passphrase and enter the same one here. Without it PayFast allows neither subscriptions nor refunds.', 'liberonda-forms' ),
				__( 'For tests use the account of the PayFast sandbox: it has its own ID, key and passphrase.', 'liberonda-forms' ),
				__( 'PayFast tells this site about a payment with a notice only: the site must be reachable from the internet.', 'liberonda-forms' ),
			),
			'link'     => 'https://my.payfast.io/',
		);
	}

	public function label(): string {
		return __( 'Card, EFT and other methods', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::setting( 'merchant', __( 'Merchant ID', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Merchant key', 'liberonda-forms' ), 'secret', __( 'PayFast wants it in the form that leads people to its page.', 'liberonda-forms' ) ),
			self::secret( __( 'Passphrase', 'liberonda-forms' ), 'phrase' ),
		);
	}

	protected function base(): string {
		return 'https://api.payfast.co.za';
	}

	/** The site where people pay. */
	private function site() {
		return $this->testing() ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za';
	}

	public function takes( $units, $currency, $repeat = null ): bool {
		return parent::takes( $units, $currency, $repeat ) && ( ! $repeat || ( $units >= self::LEAST_REPEATED && self::frequency( $repeat ) ) );
	}

	private static function frequency( array $repeat ) {
		$name = $repeat['unit'] . ' ' . (int) $repeat['every'];
		return isset( self::FREQUENCIES[ $name ] ) ? self::FREQUENCIES[ $name ] : 0;
	}

	/** Names and values as PayFast signs them. */
	private static function line( array $fields ) {
		$out = array();
		foreach ( $fields as $name => $value ) {
			$out[] = $name . '=' . urlencode( trim( (string) $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- PayFast signs a space as +.
		}
		return implode( '&', $out );
	}

	/** A request to the API, where names are signed in the order of the alphabet. */
	private function send( $method, $path, array $form = array() ) {
		$head = array(
			'merchant-id' => $this->own( 'merchant' ),
			'version'     => 'v1',
			'timestamp'   => gmdate( 'Y-m-d\TH:i:sP' ),
		);
		$all  = $head + $form + array( 'passphrase' => $this->own( 'phrase' ) );
		ksort( $all );
		$head['signature'] = md5( self::line( array_filter( $all, 'strlen' ) ) );

		$args = array(
			'headers' => $head,
			'timeout' => self::PATIENCE,
		);
		if ( $form ) {
			$args['form'] = $form;
		}
		// The name "testing" is not signed.
		return $this->call( $method, $path . ( $this->testing() ? '?testing=true' : '' ), $args );
	}

	public function test() {
		if ( ! preg_match( '/^\d{5,12}$/D', $this->own( 'merchant' ) ) ) {
			return self::no( __( 'The merchant ID of PayFast has digits only.', 'liberonda-forms' ) );
		}
		// Only the real account has a history that can be read.
		$found = $this->send( 'GET', $this->testing() ? '/ping' : '/transactions/history/daily' );
		if ( is_wp_error( $found ) ) {
			return in_array( self::refusal( $found ), array( 400, 401, 403 ), true ) ? self::no( __( 'PayFast did not accept the merchant ID and the passphrase. Both are in the settings of your account, and the sandbox has its own.', 'liberonda-forms' ) ) : $found;
		}
		return $this->testing() ? __( 'PayFast, sandbox', 'liberonda-forms' ) : __( 'PayFast, live', 'liberonda-forms' );
	}

	public function start( array $payment, array $order ) {
		$ref    = self::named( $order );
		$amount = self::decimal( $payment['amount'], 'ZAR' );
		// In this order: it is part of the signature.
		$fields = array(
			'merchant_id'   => $this->own( 'merchant' ),
			'merchant_key'  => $this->own( 'secret' ),
			'return_url'    => $order['back'],
			'cancel_url'    => $order['cancel'],
			'notify_url'    => $order['hook'],
			'email_address' => strlen( $order['email'] ) <= 100 ? $order['email'] : '',
			'm_payment_id'  => $ref,
			'amount'        => $amount,
			'item_name'     => preg_replace( '/\s+/u', ' ', self::cut( $order['title'], 100 ) ),
			'custom_str1'   => $payment['uid'],
		);
		if ( $order['repeat'] ) {
			$fields += array(
				'subscription_type' => '1',
				'recurring_amount'  => $amount,
				'frequency'         => (string) self::frequency( $order['repeat'] ),
				'cycles'            => (string) (int) $order['repeat']['times'],
			);
		}
		$fields              = array_filter( array_map( 'trim', $fields ), 'strlen' );
		$fields['signature'] = md5( self::line( $fields + array( 'passphrase' => $this->own( 'phrase' ) ) ) );
		return array(
			'ref'  => $ref,
			'form' => array(
				'action' => $this->site() . '/eng/process',
				'fields' => $fields,
			),
		);
	}

	/** PayFast answers questions about card payments only, and not by the name this site gave. */
	public function ask( array $payment ) {
		return null;
	}

	public function event( $body, array $headers, array $params ) {
		$fields = array();
		foreach ( explode( '&', (string) $body ) as $piece ) {
			$pair = array_map( 'urldecode', explode( '=', $piece, 2 ) + array( '', '' ) );
			if ( 'signature' === $pair[0] ) {
				$fields['signature'] = $pair[1];
				break;
			}
			$fields[ $pair[0] ] = $pair[1];
		}
		$given = isset( $fields['signature'] ) ? $fields['signature'] : '';
		unset( $fields['signature'] );
		$line = self::line( $fields );
		if ( '' === $this->own( 'phrase' ) || self::at( $fields, 'merchant_id' ) !== $this->own( 'merchant' ) || ! hash_equals( md5( $line . '&' . self::line( array( 'passphrase' => $this->own( 'phrase' ) ) ) ), $given ) ) {
			return self::forged();
		}
		$said = Http::send( 'POST', $this->site() . '/eng/query/validate', array(
			'form'    => $line,
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $said ) ) {
			return $said;
		}
		if ( 'VALID' !== trim( (string) strtok( $said['body'], "\r\n" ) ) ) {
			return self::forged();
		}
		return $this->noticed( $fields );
	}

	/** What a notice that is real says. */
	private function noticed( array $fields ) {
		$ref    = (string) self::at( $fields, 'm_payment_id' );
		$charge = (string) self::at( $fields, 'pf_payment_id' );
		$token  = (string) self::at( $fields, 'token' );
		if ( ! preg_match( '/^[0-9a-f]{20}$/D', $ref ) ) {
			return array();
		}
		$paid = 'COMPLETE' === self::at( $fields, 'payment_status' );
		$row  = '' !== $token ? Store::by( self::ID, 'subscription', $token ) : null;
		$one  = self::answer( $paid ? 'paid' : 'failed', array(
			'amount'       => self::counted( self::at( $fields, 'amount_gross' ), 'ZAR' ),
			// PayFast knows one currency and does not name it.
			'currency'     => 'ZAR',
			'ref'          => $ref,
			'charge'       => $charge,
			'subscription' => $token,
			'uid'          => (string) self::at( $fields, 'custom_str1' ),
		) );
		if ( $row ) {
			if ( $paid && $charge !== $row['charge'] ) {
				$this->keep( $token, $one );
			}
			return array( 'subscription' => $token );
		}
		if ( '' !== $token && ! $paid ) {
			// A subscription that ended before it was known here.
			return array();
		}
		return array(
			'ref'    => $ref,
			'start'  => substr( $ref, 0, 16 ),
			'charge' => $charge,
			'found'  => $one,
		);
	}

	/** PayFast has no list of the payments of a subscription: what its notices say is kept until it is written down. */
	private function keep( $token, array $one ) {
		$all  = (array) $this->state( 'renewals' );
		$mine = isset( $all[ $token ] ) ? $all[ $token ] : array();
		unset( $all[ $token ] );
		$mine[ 'p' . $one['charge'] ] = array( $one['charge'], $one['amount'], time() );

		$all[ $token ] = array_slice( $mine, -6, null, true );
		$this->remember( array( 'renewals' => array_slice( $all, -200, null, true ) ) );
	}

	public function renewals( array $payment ) {
		$all = (array) $this->state( 'renewals' );
		$out = array();
		foreach ( isset( $all[ $payment['subscription'] ] ) ? $all[ $payment['subscription'] ] : array() as $one ) {
			$out[] = self::answer( 'paid', array(
				'amount'       => (int) $one[1],
				'currency'     => 'ZAR',
				'ref'          => (string) $one[0],
				'charge'       => (string) $one[0],
				'subscription' => $payment['subscription'],
				'at'           => (int) $one[2],
			) );
		}
		return $out;
	}

	public function subscription( array $payment ) {
		$got = $this->send( 'GET', '/subscriptions/' . rawurlencode( $payment['subscription'] ) . '/fetch' );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$now = strtoupper( (string) self::at( $got['data'], 'data', 'response', 'status_text' ) );
		if ( 0 === strpos( $now, 'CANCEL' ) || 0 === strpos( $now, 'COMPLETE' ) ) {
			return 'ended';
		}
		return 0 === strpos( $now, 'PAUSE' ) ? 'paused' : 'active';
	}

	public function cancel( array $payment ) {
		$out = $this->send( 'PUT', '/subscriptions/' . rawurlencode( $payment['subscription'] ) . '/cancel' );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return true === self::at( $out['data'], 'data', 'response' ) ? true : self::no( __( 'PayFast did not end the subscription.', 'liberonda-forms' ) );
	}

	public function refund( array $payment, $units, $key ) {
		$path  = rawurlencode( $payment['charge'] );
		$found = $this->send( 'GET', '/refunds/query/' . $path );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		// The answer is sometimes wrapped as those of the other questions are.
		$about = self::at( $found['data'], 'data', 'response' );
		$about = is_array( $about ) ? $about : $found['data'];
		if ( 'REFUNDABLE' !== self::at( $about, 'status' ) ) {
			return self::no( trim( __( 'PayFast cannot refund this payment.', 'liberonda-forms' ) . ' ' . implode( ' ', array_filter( (array) self::at( $about, 'errors' ), 'is_string' ) ) ) );
		}
		$whole = (int) $units === (int) self::at( $about, 'amount_original' );
		if ( 'PAYMENT_SOURCE' !== self::at( $about, $whole ? 'refund_full' : 'refund_partial', 'method' ) ) {
			return self::no( __( 'PayFast needs the bank account of the person for this refund. Make it in your PayFast account, then write it down here.', 'liberonda-forms' ) );
		}
		$out = $this->send( 'POST', '/refunds/' . $path, array(
			'amount'       => (string) (int) $units,
			'notify_buyer' => '1',
			'reason'       => 'Refund ' . Flow::reference( $payment ),
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return true === self::at( $out['data'], 'data', 'response' ) ? array( 'ref' => '' ) : self::no( trim( __( 'PayFast could not make the refund.', 'liberonda-forms' ) . ' ' . (string) self::at( $out['data'], 'data', 'message' ) ) );
	}
}
