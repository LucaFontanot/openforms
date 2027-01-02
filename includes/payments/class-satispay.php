<?php
/**
 * Satispay.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * The owner enters the activation code of the shop. This site makes a pair of keys for it, gives
 * Satispay the public one and signs every request with the other, which never leaves it.
 *
 * @internal
 */
class Satispay extends Gateway {

	use Provider_Values;

	const ID = 'satispay';

	/** The address for notices goes with each payment. */
	const HOOK = false;

	const CURRENCIES = array( 'EUR' );

	public function about(): array {
		return array(
			'name'     => 'Satispay',
			'category' => 'payment',
			'text'     => __( 'Payment in the Satispay app, by phone number or QR code. Euro only, single payments.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the Satispay dashboard for businesses open your shop of the type online and create an activation code.', 'liberonda-forms' ),
				__( 'Enter the code here and test the connection. A code works once, for one site: for another site, or after entering the key again, create a new one.', 'liberonda-forms' ),
				__( 'Codes for tests are given by Satispay for its staging environment.', 'liberonda-forms' ),
			),
			'link'     => 'https://business.satispay.com/',
		);
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'Activation code', 'liberonda-forms' ), 'code', __( 'Works once. The site makes its own keys with it.', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return $this->testing() ? 'https://staging.authservices.satispay.com/g_business/v1' : 'https://authservices.satispay.com/g_business/v1';
	}

	/** The key made with the code at hand: { id, pem }. */
	private function key_pair() {
		$code = $this->own( 'code' );
		if ( '' === $code ) {
			return self::no( __( 'The activation code is missing.', 'liberonda-forms' ) );
		}
		$mode = $this->testing() ? 'test' : 'live';
		$mark = hash( 'sha256', $code );
		$all  = (array) $this->state( 'pairs' );
		if ( isset( $all[ $mode ]['mark'] ) && $all[ $mode ]['mark'] === $mark ) {
			$pem = (string) Vault::open( $all[ $mode ]['pem'] );
			if ( '' !== $pem ) {
				return array(
					'id'  => $all[ $mode ]['id'],
					'pem' => $pem,
				);
			}
			return self::no( __( 'The key of Satispay can no longer be read. Create a new activation code and enter it.', 'liberonda-forms' ) );
		}
		$made = self::generate();
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$out = Http::send( 'POST', $this->base() . '/authentication_keys', array(
			'json'    => array(
				'public_key' => $made['public'],
				'token'      => $code,
			),
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $out ) ) {
			$told = (string) self::at( (array) $out->get_error_data(), 'answer', 'code' );
			if ( '45' === $told ) {
				return self::no( __( 'This activation code was used already. Create a new one in the Satispay dashboard.', 'liberonda-forms' ) );
			}
			if ( '41' === $told ) {
				return self::no( __( 'Satispay does not know this activation code. Check that it is for the mode you chose: tests and real payments have codes of their own.', 'liberonda-forms' ) );
			}
			return $out;
		}
		$id = (string) self::at( $out['data'], 'key_id' );
		if ( '' === $id ) {
			return self::no( __( 'Satispay gave no key for this activation code.', 'liberonda-forms' ) );
		}
		$all[ $mode ] = array(
			'mark' => $mark,
			'id'   => $id,
			'pem'  => Vault::seal( $made['private'] ),
		);
		$this->remember( array( 'pairs' => $all ) );
		return array(
			'id'  => $id,
			'pem' => $made['private'],
		);
	}

	/** A new pair of keys: { public, private }. */
	private static function generate() {
		if ( function_exists( 'openssl_pkey_new' ) ) {
			$key = openssl_pkey_new( array(
				'private_key_bits' => 4096,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			) );
			$pem = '';
			if ( $key && openssl_pkey_export( $key, $pem ) ) {
				$about = openssl_pkey_get_details( $key );
				if ( isset( $about['key'] ) ) {
					Vault::hide( $pem );
					return array(
						'public'  => $about['key'],
						'private' => $pem,
					);
				}
			}
		}
		return self::no( __( 'This server cannot make the keys Satispay asks for. The PHP extension OpenSSL is missing or not set up.', 'liberonda-forms' ) );
	}

	/** A signed request. */
	private function send( $method, $path, array $json = array(), $key = '' ) {
		$pair = $this->key_pair();
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		$url    = (array) wp_parse_url( $this->base() . $path );
		$body   = $json ? wp_json_encode( $json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
		$digest = 'SHA-256=' . base64_encode( hash( 'sha256', $body, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$date   = gmdate( 'D, d M Y H:i:s O' );
		$text   = implode( "\n", array(
			'(request-target): ' . strtolower( $method ) . ' ' . $url['path'] . ( isset( $url['query'] ) ? '?' . $url['query'] : '' ),
			'host: ' . $url['host'],
			'date: ' . $date,
			'digest: ' . $digest,
		) );
		$sign   = '';
		if ( ! openssl_sign( $text, $sign, $pair['pem'], OPENSSL_ALGO_SHA256 ) ) {
			return self::no( __( 'The request to Satispay could not be signed.', 'liberonda-forms' ) );
		}
		$args = array(
			'headers' => array(
				'Date'          => $date,
				'Digest'        => $digest,
				'Authorization' => 'Signature keyId="' . $pair['id'] . '", algorithm="rsa-sha256", headers="(request-target) host date digest", signature="' . base64_encode( $sign ) . '"', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			) + ( '' !== $key ? array( 'Idempotency-Key' => $key ) : array() ),
			'timeout' => self::PATIENCE,
		);
		if ( $json ) {
			$args['json'] = $body;
		}
		$out = $this->call( $method, $path, $args );
		return is_wp_error( $out ) ? $out : $out['data'];
	}

	public function test() {
		$found = $this->send( 'GET', '/payments?limit=1' );
		return is_wp_error( $found ) ? $found : ( $this->testing() ? __( 'Satispay, staging', 'liberonda-forms' ) : __( 'Satispay, live', 'liberonda-forms' ) );
	}

	public function start( array $payment, array $order ) {
		$ends = time() + min( 2 * HOUR_IN_SECONDS, max( 30 * MINUTE_IN_SECONDS, $order['expires'] - time() ) );
		$out  = $this->send( 'POST', '/payments', array(
			'flow'            => 'MATCH_CODE',
			'amount_unit'     => $payment['amount'],
			'currency'        => 'EUR',
			'expiration_date' => gmdate( 'Y-m-d\TH:i:s.000\Z', $ends ),
			'external_code'   => $order['reference'],
			// Satispay puts the name of the payment in place of {uuid}.
			'callback_url'    => $order['hook'] . ( strpos( $order['hook'], '?' ) ? '&' : '?' ) . 'payment_id={uuid}',
			'redirect_url'    => $order['back'],
			'metadata'        => array( 'uid' => $payment['uid'] ),
		), self::named( $order ) );
		return is_wp_error( $out ) ? $out : array(
			'ref' => (string) self::at( $out, 'id' ),
			'url' => (string) self::at( $out, 'redirect_url' ),
		);
	}

	public function ask( array $payment ) {
		if ( '' === $payment['ref'] ) {
			return null;
		}
		$got = $this->send( 'GET', '/payments/' . rawurlencode( $payment['ref'] ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$now   = (string) self::at( $got, 'status' );
		$state = array(
			'ACCEPTED' => 'paid',
			'CANCELED' => self::at( $got, 'expired' ) ? 'expired' : 'failed',
		);
		$id    = (string) self::at( $got, 'id' );
		return self::answer( isset( $state[ $now ] ) ? $state[ $now ] : 'waiting', array(
			'amount'   => (int) self::at( $got, 'amount_unit' ),
			'currency' => (string) self::at( $got, 'currency' ),
			'ref'      => $id,
			'charge'   => $id,
			'method'   => 'satispay',
			'uid'      => (string) self::at( $got, 'metadata', 'uid' ),
			// The payment does not tell what was given back: what this site knows stays true.
			'refunded' => (int) $payment['refunded'],
		) );
	}

	/** Notices are not signed: they only say which payment to ask about. */
	public function event( $body, array $headers, array $params ) {
		$id = isset( $params['payment_id'] ) ? $params['payment_id'] : '';
		return is_string( $id ) && preg_match( '/^[A-Za-z0-9-]{8,80}$/D', $id ) ? array( 'ref' => $id ) : array();
	}

	public function refund( array $payment, $units, $key ) {
		$out = $this->send( 'POST', '/payments', array(
			'flow'               => 'REFUND',
			'amount_unit'        => (int) $units,
			'currency'           => 'EUR',
			'parent_payment_uid' => $payment['charge'],
			'external_code'      => substr( $payment['uid'], 0, 16 ),
		), $key );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return 'CANCELED' === self::at( $out, 'status' ) ? self::no( __( 'Satispay could not make the refund.', 'liberonda-forms' ) ) : array( 'ref' => (string) self::at( $out, 'id' ) );
	}
}
