<?php
/**
 * Authorize.net.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Accept Hosted. The page is opened with a token that is posted to it; a payment is found again by
 * the invoice number this site gave it.
 *
 * @internal
 */
class Authorizenet extends Gateway {

	use Provider_Values;

	const ID = 'authorizenet';

	/** Batches of settled payments that are searched for one payment. */
	const BATCHES = 8;

	/** Transactions on one page of a list. */
	const PAGE = 1000;

	/** Currencies an account may have. */
	const CURRENCIES = array( 'USD', 'CAD', 'GBP', 'EUR', 'AUD', 'NZD', 'DKK', 'NOK', 'PLN', 'SEK' );

	const STATES = array(
		'capturedPendingSettlement'   => 'paid',
		'settledSuccessfully'         => 'paid',
		'authorizedPendingCapture'    => 'processing',
		'FDSPendingReview'            => 'processing',
		'FDSAuthorizedPendingReview'  => 'processing',
		'underReview'                 => 'processing',
		'approvedReview'              => 'processing',
		'pendingFinalSettlement'      => 'processing',
		'pendingSettlement'           => 'processing',
		'updatingSettlement'          => 'processing',
		'declined'                    => 'failed',
		'expired'                     => 'failed',
		'voided'                      => 'failed',
		'generalError'                => 'failed',
		'communicationError'          => 'failed',
		'settlementError'             => 'failed',
		'failedReview'                => 'failed',
		'returnedItem'                => 'failed',
	);

	const EVENTS = array( 'net.authorize.payment.authcapture.created', 'net.authorize.payment.capture.created', 'net.authorize.payment.priorAuthCapture.created', 'net.authorize.payment.fraud.approved', 'net.authorize.payment.fraud.declined' );

	public function about(): array {
		return array(
			'name'     => 'Authorize.net',
			'category' => 'payment',
			'text'     => __( 'Cards on the payment page of Authorize.net, in the currency of your account. Single payments.', 'liberonda-forms' ),
			'steps'    => array(
				__( 'In the merchant interface open Account, Settings, Security Settings, API Credentials & Keys. Copy the API login ID and create a transaction key and a signature key.', 'liberonda-forms' ),
				/* translators: %s: names of events. */
				sprintf( __( 'Under Account, Settings, Webhooks add an endpoint with the address below, for these events: %s.', 'liberonda-forms' ), implode( ', ', self::EVENTS ) ),
				__( 'Under Account, Settings, Transaction Details API switch that API on, so that the site can ask how a payment stands.', 'liberonda-forms' ),
				__( 'For tests create a sandbox account: it has keys of its own.', 'liberonda-forms' ),
			),
			'link'     => 'https://account.authorize.net/',
		);
	}

	public function label(): string {
		return __( 'Card', 'liberonda-forms' );
	}

	protected function pair(): array {
		return array(
			self::setting( 'login', __( 'API login ID', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Transaction key', 'liberonda-forms' ), 'secret' ),
			self::secret( __( 'Signature key', 'liberonda-forms' ), 'hook', __( 'Proves that notices come from Authorize.net.', 'liberonda-forms' ) ),
			self::setting(
				'currency',
				__( 'Currency of the account', 'liberonda-forms' ),
				array(
					'type'    => 'select',
					'choices' => array_combine( self::CURRENCIES, self::CURRENCIES ),
					'default' => 'USD',
				)
			),
		);
	}

	private function currency() {
		$code = $this->own( 'currency' );
		return in_array( $code, self::CURRENCIES, true ) ? $code : 'USD';
	}

	/** An account has one currency, and its page does not say which. */
	public function takes( $units, $currency, $repeat = null ): bool {
		return parent::takes( $units, $currency, $repeat ) && $this->currency() === $currency;
	}

	protected function base(): string {
		return $this->testing() ? 'https://apitest.authorize.net' : 'https://api.authorize.net';
	}

	/** One request. The order of the names matters to Authorize.net. */
	private function send( $name, array $data = array() ) {
		$json = array(
			$name => array(
				'merchantAuthentication' => array(
					'name'           => $this->own( 'login' ),
					'transactionKey' => $this->own( 'secret' ),
				),
			) + $data,
		);
		$out  = $this->call( 'POST', '/xml/v1/request.api', array(
			'json'    => $json,
			'timeout' => self::PATIENCE,
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		// The answer starts with a byte order mark, which is no JSON.
		$data = json_decode( preg_replace( '/^\xEF\xBB\xBF/', '', $out['body'] ), true );
		if ( ! is_array( $data ) ) {
			return self::no( __( 'The answer of Authorize.net cannot be read.', 'liberonda-forms' ) );
		}
		if ( 'Ok' === self::at( $data, 'messages', 'resultCode' ) ) {
			return $data;
		}
		$code = (string) self::at( $data, 'messages', 'message', 0, 'code' );
		if ( 'E00007' === $code ) {
			return self::no( __( 'Authorize.net did not accept the API login ID and the transaction key. Check that they are for the mode you chose: the sandbox has keys of its own.', 'liberonda-forms' ) );
		}
		$told  = (string) self::at( $data, 'transactionResponse', 'errors', 0, 'errorText' );
		$error = self::no( trim( ( '' !== $told ? $told : (string) self::at( $data, 'messages', 'message', 0, 'text' ) ) . ' (' . $code . ')' ) );
		$error->add_data( array( 'retry' => false, 'answer' => array( 'code' => $code ) ) );
		return $error;
	}

	public function test() {
		$found = $this->send( 'getMerchantDetailsRequest' );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$codes = array_filter( (array) self::at( $found, 'currencies' ), 'is_string' );
		if ( $codes && ! in_array( $this->currency(), $codes, true ) ) {
			/* translators: %s: currency codes. */
			return self::no( sprintf( __( 'The currency of this account is another one: %s.', 'liberonda-forms' ), implode( ', ', $codes ) ) );
		}
		$name = (string) self::at( $found, 'merchantName' );
		return '' !== $name ? $name : 'Authorize.net';
	}

	public function start( array $payment, array $order ) {
		$ref     = self::named( $order );
		$request = array(
			'transactionType' => 'authCaptureTransaction',
			'amount'          => self::decimal( $payment['amount'], $payment['currency'] ),
			'order'           => array(
				'invoiceNumber' => $ref,
				'description'   => self::cut( $order['title'], 255 ),
			),
		);
		if ( '' !== $order['email'] ) {
			$request['customer'] = array( 'email' => $order['email'] );
		}
		$settings = array(
			'hostedPaymentReturnOptions' => array(
				'showReceipt'   => true,
				'url'           => $order['back'],
				'urlText'       => __( 'Back to the site', 'liberonda-forms' ),
				'cancelUrl'     => $order['cancel'],
				'cancelUrlText' => __( 'Cancel', 'liberonda-forms' ),
			),
			'hostedPaymentOrderOptions'  => array( 'show' => true ),
		);
		$list     = array();
		foreach ( $settings as $name => $value ) {
			$list[] = array(
				'settingName'  => $name,
				'settingValue' => wp_json_encode( $value, JSON_UNESCAPED_SLASHES ),
			);
		}
		$out = $this->send( 'getHostedPaymentPageRequest', array(
			'refId'                 => $ref,
			'transactionRequest'    => $request,
			'hostedPaymentSettings' => array( 'setting' => $list ),
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$token = (string) self::at( $out, 'token' );
		return '' === $token ? self::no( __( 'Authorize.net gave no page for the payment.', 'liberonda-forms' ) ) : array(
			'ref'  => $ref,
			'form' => array(
				'action' => $this->testing() ? 'https://test.authorize.net/payment/payment' : 'https://accept.authorize.net/payment/payment',
				'fields' => array( 'token' => $token ),
			),
		);
	}

	/** Everything about one transaction. */
	private function details( $id ) {
		$got = $this->send( 'getTransactionDetailsRequest', array( 'transId' => (string) $id ) );
		return is_wp_error( $got ) ? $got : (array) self::at( $got, 'transaction' );
	}

	/** Name under which a notice leaves the number of a transaction for the question that follows. */
	private function shelf( $ref ) {
		return md5( $this->own( 'login' ) . $ref );
	}

	public function ask( array $payment ) {
		if ( '' === $payment['ref'] ) {
			return null;
		}
		$id = '' !== $payment['charge'] ? $payment['charge'] : (string) get_transient( 'liberonda_forms_anet_' . $this->shelf( $payment['ref'] ) );
		if ( '' !== $id ) {
			$one = $this->details( $id );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			// A card that was refused before another one paid has the same invoice number.
			$told = self::at( $one, 'order', 'invoiceNumber' ) === $payment['ref'] ? $this->told( $one, $payment ) : null;
			if ( $told && ( '' !== $payment['charge'] || 'failed' !== $told['state'] ) ) {
				return $told;
			}
		}
		$id = $this->search( $payment );
		if ( is_wp_error( $id ) || '' === $id ) {
			return '' === $id ? self::answer( 'waiting', array( 'ref' => $payment['ref'] ) ) : $id;
		}
		$one = $this->details( $id );
		return is_wp_error( $one ) ? $one : $this->told( $one, $payment );
	}

	/** A transaction as an answer. */
	private function told( array $one, array $payment ) {
		$now   = (string) self::at( $one, 'transactionStatus' );
		$state = isset( self::STATES[ $now ] ) ? self::STATES[ $now ] : 'processing';
		$code  = $this->currency();
		$units = self::counted( self::at( $one, 'authAmount' ), $code );
		$back  = (int) $payment['refunded'];
		if ( 'voided' === $now && in_array( $payment['state'], Store::DONE, true ) ) {
			// It was paid, and taken back before the bank had it.
			$state = 'paid';
			$back  = $units;
		}
		$kind = (string) self::at( $one, 'payment', 'creditCard', 'cardType' );
		return self::answer( $state, array(
			'amount'   => $units,
			'currency' => $code,
			'ref'      => $payment['ref'],
			'charge'   => (string) self::at( $one, 'transId' ),
			'refunded' => $back,
			'method'   => strtolower( $kind ),
			'error'    => 'failed' === $state ? (string) self::at( $one, 'responseReasonDescription' ) : '',
		) );
	}

	/** The transaction with the invoice number of a payment, the best one when there are several. */
	private function search( array $payment ) {
		$page  = array(
			'sorting' => array(
				'orderBy'         => 'submitTimeUTC',
				'orderDescending' => true,
			),
			'paging'  => array(
				'limit'  => self::PAGE,
				'offset' => 1,
			),
		);
		$found = $this->send( 'getUnsettledTransactionListRequest', $page );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$best = self::best( $found, $payment['ref'] );
		if ( '' !== $best ) {
			return $best;
		}
		$from    = (int) strtotime( $payment['created_at'] . ' UTC' );
		$batches = $this->send( 'getSettledBatchListRequest', array(
			'firstSettlementDate' => gmdate( 'Y-m-d\TH:i:s\Z', $from ),
			'lastSettlementDate'  => gmdate( 'Y-m-d\TH:i:s\Z', min( time(), $from + 30 * DAY_IN_SECONDS ) ),
		) );
		if ( is_wp_error( $batches ) ) {
			return $batches;
		}
		foreach ( array_slice( array_reverse( (array) self::at( $batches, 'batchList' ) ), 0, self::BATCHES ) as $batch ) {
			$id = (string) self::at( $batch, 'batchId' );
			if ( '' === $id ) {
				continue;
			}
			$found = $this->send( 'getTransactionListRequest', array( 'batchId' => $id ) + $page );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$best = self::best( $found, $payment['ref'] );
			if ( '' !== $best ) {
				return $best;
			}
		}
		return '';
	}

	/** Number of the transaction that says most about an invoice. */
	private static function best( array $list, $ref ) {
		$rank  = array( 'failed' => 1, 'processing' => 2, 'paid' => 3 );
		$found = '';
		$high  = 0;
		foreach ( (array) self::at( $list, 'transactions' ) as $one ) {
			$now = (string) self::at( $one, 'transactionStatus' );
			if ( self::at( $one, 'invoiceNumber' ) === $ref && isset( self::STATES[ $now ] ) && $rank[ self::STATES[ $now ] ] > $high ) {
				$high  = $rank[ self::STATES[ $now ] ];
				$found = (string) self::at( $one, 'transId' );
			}
		}
		return $found;
	}

	public function event( $body, array $headers, array $params ) {
		$secret = $this->own( 'hook' );
		$given  = isset( $headers['x-anet-signature'] ) ? strtolower( preg_replace( '/^sha512=/i', '', trim( (string) $headers['x-anet-signature'] ) ) ) : '';
		if ( '' === $secret || ! hash_equals( hash_hmac( 'sha512', $body, $secret ), $given ) ) {
			return self::forged();
		}
		$event = json_decode( $body, true );
		$id    = (string) self::at( $event, 'payload', 'id' );
		if ( ! in_array( self::at( $event, 'eventType' ), self::EVENTS, true ) || ! preg_match( '/^\d{1,20}$/D', $id ) ) {
			return array();
		}
		// The notice has the number of the transaction; which payment it is for is in its details.
		$one = $this->details( $id );
		if ( is_wp_error( $one ) ) {
			return $one;
		}
		$ref = (string) self::at( $one, 'order', 'invoiceNumber' );
		if ( ! preg_match( '/^[0-9a-f]{20}$/D', $ref ) ) {
			return array();
		}
		set_transient( 'liberonda_forms_anet_' . $this->shelf( $ref ), $id, DAY_IN_SECONDS );
		return array(
			'ref'   => $ref,
			'start' => substr( $ref, 0, 16 ),
		);
	}

	public function refund( array $payment, $units, $key ) {
		$one = $this->details( $payment['charge'] );
		if ( is_wp_error( $one ) ) {
			return $one;
		}
		$now = (string) self::at( $one, 'transactionStatus' );
		if ( 'capturedPendingSettlement' === $now ) {
			if ( (int) $units !== $payment['amount'] ) {
				return self::no( __( 'Authorize.net has not settled this payment yet: until then, usually for a day, only the whole amount can be given back.', 'liberonda-forms' ) );
			}
			$request = array(
				'transactionType' => 'voidTransaction',
				'refTransId'      => $payment['charge'],
			);
		} else {
			$card = substr( (string) self::at( $one, 'payment', 'creditCard', 'cardNumber' ), -4 );
			if ( 4 !== strlen( $card ) ) {
				return self::no( __( 'This was not paid with a card. Give the money back in the merchant interface of Authorize.net, then write it down here.', 'liberonda-forms' ) );
			}
			$request = array(
				'transactionType' => 'refundTransaction',
				'amount'          => self::decimal( $units, $payment['currency'] ),
				'payment'         => array(
					'creditCard' => array(
						'cardNumber'     => $card,
						'expirationDate' => 'XXXX',
					),
				),
				'refTransId'      => $payment['charge'],
			);
		}
		$out = $this->send( 'createTransactionRequest', array(
			'refId'              => substr( md5( $key ), 0, 20 ),
			'transactionRequest' => $request,
		) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		if ( '1' !== (string) self::at( $out, 'transactionResponse', 'responseCode' ) ) {
			return self::no( trim( __( 'Authorize.net could not make the refund.', 'liberonda-forms' ) . ' ' . (string) self::at( $out, 'transactionResponse', 'errors', 0, 'errorText' ) ) );
		}
		return array( 'ref' => (string) self::at( $out, 'transactionResponse', 'transId' ) );
	}
}
