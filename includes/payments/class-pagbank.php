<?php
/**
 * PagBank, once PagSeguro.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The checkout page of PagBank. Which charge paid a checkout is told by its notice, which is
 * signed; from then on the charge is asked about.
 *
 * @internal
 */
class Pagbank extends Gateway {

	use Provider_Values;

	const ID = 'pagbank';

	/** The address for notices goes with each payment. */
	const HOOK = false;

	const CURRENCIES = array( 'BRL' );

	/** Letters an address for notices may have. */
	const LONGEST = 100;

	/** The states of a charge, the one that says most last. */
	const STATES = array(
		'WAITING'     => 'processing',
		'DECLINED'    => 'failed',
		'CANCELED'    => 'failed',
		'IN_ANALYSIS' => 'processing',
		'AUTHORIZED'  => 'processing',
		'PAID'        => 'paid',
	);

	public function about(): array {
		return array(
			'name'     => 'PagBank',
			'category' => 'payment',
			'text'     => __( 'Pix, cards and boleto on the payment page of PagBank (PagSeguro). Brazilian real only, single payments.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In your PagBank account open Online sales, then Integrations, and create a token.', 'liberonda-forms' ),
				__( 'For tests use the token of the sandbox, on the developer portal of PagBank.', 'liberonda-forms' ),
				__( 'PagBank tells this site about a payment with a notice: the site must be reachable from the internet.', 'liberonda-forms' ),
			),
			'link'     => 'https://portaldev.pagbank.com.br/',
		);
	}

	public function label(): string {
		return __( 'Pix, card and boleto', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::secret( __( 'Token', 'liberonda-forms' ), 'secret' ),
		);
	}

	protected function base(): string {
		return $this->testing() ? 'https://sandbox.api.pagseguro.com' : 'https://api.pagseguro.com';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->own( 'secret' ) );
	}

	/** Ask about a checkout that does not exist: with a good token the answer is that there is none. */
	public function test() {
		if ( strlen( $this->hook_url() ) > self::LONGEST ) {
			return self::too_long();
		}
		$found = $this->get( '/checkouts/CHEC_00000000-0000-0000-0000-000000000000' );
		if ( is_wp_error( $found ) && ! in_array( self::refusal( $found ), array( 400, 404 ), true ) ) {
			return in_array( self::refusal( $found ), array( 401, 403 ), true ) ? self::no( __( 'PagBank did not accept the token. Check that it is for the mode you chose: the sandbox has a token of its own.', 'liberonda-forms' ) ) : $found;
		}
		return $this->testing() ? __( 'PagBank, sandbox', 'liberonda-forms' ) : __( 'PagBank, live', 'liberonda-forms' );
	}

	private static function too_long() {
		/* translators: %d: number of letters. */
		return self::no( sprintf( __( 'The address of this site is too long for the notices of PagBank, which takes %d letters.', 'liberonda-forms' ), self::LONGEST ) );
	}

	public function start( array $payment, array $order ) {
		if ( strlen( $order['hook'] ) > self::LONGEST ) {
			return self::too_long();
		}
		$ref  = self::named( $order );
		$data = array(
			'reference_id'              => $ref,
			'expiration_date'           => gmdate( 'Y-m-d\TH:i:s+00:00', max( $order['expires'], time() + 30 * MINUTE_IN_SECONDS ) ),
			'customer_modifiable'       => true,
			'items'                     => array(
				array(
					'reference_id' => $order['reference'],
					'name'         => self::cut( $order['title'], 100 ),
					'quantity'     => 1,
					'unit_amount'  => $payment['amount'],
				),
			),
			'payment_notification_urls' => array( $order['hook'] ),
		);
		// Longer ones are refused; PagBank then shows its own page at the end.
		if ( strlen( $order['back'] ) <= 255 ) {
			$data['redirect_url'] = $order['back'];
		}
		if ( strlen( $order['cancel'] ) <= 255 ) {
			$data['return_url'] = $order['cancel'];
		}
		$out = $this->call( 'POST', '/checkouts', array(
			'json'    => $data,
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$url = '';
		foreach ( (array) self::at( $out['data'], 'links' ) as $link ) {
			$url = 'PAY' === self::at( $link, 'rel' ) ? (string) self::at( $link, 'href' ) : $url;
		}
		return array(
			'ref' => $ref,
			'url' => $url,
		);
	}

	/** Only a charge can be asked about, and its name comes with the notice. */
	public function ask( array $payment ) {
		if ( '' === $payment['charge'] ) {
			return null;
		}
		$got = $this->get( '/charges/' . rawurlencode( $payment['charge'] ) );
		return is_wp_error( $got ) ? $got : self::told( $got, $payment['ref'] );
	}

	/** A charge as an answer. */
	private static function told( array $one, $ref ) {
		$now   = (string) self::at( $one, 'status' );
		$state = isset( self::STATES[ $now ] ) ? self::STATES[ $now ] : 'processing';
		$units = (int) self::at( $one, 'amount', 'value' );
		$back  = (int) self::at( $one, 'amount', 'summary', 'refunded' );
		if ( 'CANCELED' === $now && $back > 0 ) {
			// Paid once, then given back whole.
			$state = 'paid';
		}
		return self::answer( $state, array(
			'amount'   => $units,
			'currency' => (string) self::at( $one, 'amount', 'currency' ),
			'ref'      => $ref,
			'charge'   => (string) self::at( $one, 'id' ),
			'refunded' => min( $units, $back ),
			'method'   => strtolower( (string) self::at( $one, 'payment_method', 'type' ) ),
			'error'    => 'failed' === $state ? (string) self::at( $one, 'payment_response', 'message' ) : '',
		) );
	}

	public function event( $body, array $headers, array $params ) {
		$token = $this->own( 'secret' );
		$given = isset( $headers['x-authenticity-token'] ) ? strtolower( (string) $headers['x-authenticity-token'] ) : '';
		if ( '' === $token || ! hash_equals( hash( 'sha256', $token . '-' . $body ), $given ) ) {
			return self::forged();
		}
		$event = json_decode( $body, true );
		$ref   = (string) self::at( $event, 'reference_id' );
		if ( ! preg_match( '/^[0-9a-f]{20}$/D', $ref ) ) {
			return array();
		}
		$order = array_flip( array_keys( self::STATES ) );
		$best  = null;
		$high  = -1;
		foreach ( (array) self::at( $event, 'charges' ) as $one ) {
			$rank = (string) self::at( $one, 'status' );
			$rank = isset( $order[ $rank ] ) ? $order[ $rank ] : 0;
			if ( is_array( $one ) && $rank > $high ) {
				$best = $one;
				$high = $rank;
			}
		}
		return $best ? array(
			'ref'    => $ref,
			'start'  => substr( $ref, 0, 16 ),
			'charge' => (string) self::at( $best, 'id' ),
			'found'  => self::told( $best, $ref ),
		) : array();
	}

	public function refund( array $payment, $units, $key ) {
		if ( '' === $payment['charge'] ) {
			return self::no( __( 'PagBank does not say which charge to refund. Do it in your PagBank account.', 'liberonda-forms' ) );
		}
		$out = $this->call( 'POST', '/charges/' . rawurlencode( $payment['charge'] ) . '/cancel', array( 'json' => array( 'amount' => array( 'value' => (int) $units ) ) ) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return in_array( self::at( $out['data'], 'status' ), array( 'PAID', 'CANCELED' ), true ) ? array( 'ref' => (string) self::at( $out['data'], 'id' ) ) : self::no( __( 'PagBank could not make the refund.', 'liberonda-forms' ) );
	}
}
