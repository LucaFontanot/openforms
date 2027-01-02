<?php
/**
 * Base of every way to pay.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Integrations;
use Liberonda\Forms\Services\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * The person pays on a page of the provider, so nothing of a card ever touches this site. What the
 * provider sends afterwards only says which payment to look at: where it stands is always asked.
 *
 * What a provider answers about a payment is an array with
 *   state         waiting, processing, paid, failed or expired
 *   amount        units that were paid
 *   currency      of that amount
 *   ref           its name for the attempt
 *   charge        its name for the money, needed for a refund
 *   refunded      units given back so far
 *   method        card, sepa_debit, paypal ... as the provider calls it
 *   subscription  its name for the subscription
 *   error         why it failed
 *
 * @internal
 */
abstract class Gateway extends Connection {

	const KIND = 'payment';

	/** Seconds the visitor may wait for an answer. */
	const PATIENCE = 12;

	/** Whether it can take the same amount again and again. */
	const REPEATS = false;

	/** Whether refunds can be made from the panel. */
	const REFUNDS = true;

	/** Whether the money comes some other way: a bank transfer, cash. */
	const OFFLINE = false;

	/** Whether the owner enters an address for notices in the account of the provider. */
	const HOOK = true;

	/** Currencies it takes; empty when it depends on the account. */
	const CURRENCIES = array();

	/** Smallest amounts, by currency, in units. */
	const LEAST = array();

	/** Whether there are keys for trying without money. */
	const MODES = true;

	/**
	 * What the person sees on the button, when it is not the name of the provider.
	 */
	public function label(): string {
		return $this->name();
	}

	/** The keys of one mode, without the mode in their names. */
	abstract protected function pair(): array;

	/** Settings that are the same in both modes. */
	protected function common(): array {
		return array();
	}

	/**
	 * Start a payment.
	 *
	 * @param array $payment Row of the table.
	 * @param array $order   { reference, title, email, lang, back, cancel, hook, expires, repeat, fresh }.
	 * @return array|\WP_Error { ref, url } or { ref, form: { action, fields } }.
	 */
	abstract public function start( array $payment, array $order );

	/**
	 * Where an attempt stands.
	 *
	 * @param array $payment Row, with the ref, charge and subscription of the attempt.
	 * @return array|\WP_Error|null Null when the provider cannot be asked: only its notices tell.
	 */
	abstract public function ask( array $payment );

	/**
	 * Read a notice of the provider.
	 *
	 * @param string $body    Exact bytes.
	 * @param array  $headers Lowercase names.
	 * @param array  $params  Fields of the query and of a posted form.
	 * @return array|\WP_Error { uid, start, ref, charge, subscription, found }: names to look for, and what the
	 *                         signed notice itself says for providers that cannot be asked. Empty when the
	 *                         notice is about something else. An error when it is not from the provider.
	 */
	public function event( $body, array $headers, array $params ) {
		return array();
	}

	/**
	 * Give money back.
	 *
	 * @param array  $payment Row.
	 * @param int    $units   How much.
	 * @param string $key     The same for the same refund, however often it is asked for.
	 * @return array|\WP_Error { ref }.
	 */
	public function refund( array $payment, $units, $key ) {
		return self::no( __( 'This provider gives money back from its own site only.', 'liberonda-forms' ) );
	}

	/** End a subscription. */
	public function cancel( array $payment ) {
		return self::no( __( 'This provider has no subscriptions.', 'liberonda-forms' ) );
	}

	/**
	 * The payments of a subscription so far, the first included.
	 *
	 * @return array[]|\WP_Error Answers as of ask().
	 */
	public function renewals( array $payment ) {
		return array();
	}

	/**
	 * How a subscription stands: active, paused or ended.
	 *
	 * @return string|\WP_Error
	 */
	public function subscription( array $payment ) {
		return 'ended';
	}

	/** Something that is left to do once the first payment arrived. */
	public function settled( array $payment, array $order ) {
		return true;
	}

	/** Whether nothing is left to do after the first payment. */
	public function complete( array $payment ): bool {
		return true;
	}

	/** test or live, as it is set now. */
	public function mode(): string {
		if ( ! static::MODES ) {
			return 'live';
		}
		// Read as it is stored: which keys are required depends on it.
		$stored = (array) get_option( Integrations::OPTION . static::ID, array() );
		return isset( $stored['mode'] ) && 'live' === $stored['mode'] ? 'live' : 'test';
	}

	/** Mode of the payment at hand; that of the settings when there is none. */
	private $at = '';

	/** Work with the keys a payment was made with, whatever the settings say now. */
	public function in_mode( $mode ) {
		$this->at = 'live' === $mode || 'test' === $mode ? $mode : '';
		return $this;
	}

	/** Whether the keys at hand are for tries. */
	protected function testing(): bool {
		return 'test' === ( '' !== $this->at ? $this->at : $this->mode() );
	}

	/** A key of the mode at hand. */
	protected function own( $name ): string {
		$prefix = static::MODES ? ( $this->testing() ? 'test_' : 'live_' ) : '';
		return trim( (string) $this->key( $prefix . $name ) );
	}

	public function keys(): array {
		$pair = $this->pair();
		$out  = array();
		if ( ! static::MODES ) {
			$out = $pair;
		} else {
			$mode  = $this->mode();
			$out[] = self::setting(
				'mode',
				__( 'Mode', 'liberonda-forms' ),
				array(
					'type'    => 'select',
					'choices' => array(
						'test' => __( 'Test: no money moves', 'liberonda-forms' ),
						'live' => __( 'Live: real payments', 'liberonda-forms' ),
					),
					'default' => 'test',
				)
			);
			foreach ( array( 'test', 'live' ) as $one ) {
				foreach ( $pair as $item ) {
					$item['required'] = ! empty( $item['required'] ) && $one === $mode;
					$item['key']      = $one . '_' . $item['key'];
					$item['show_if']  = array( 'mode' => $one );
					$out[]            = $item;
				}
			}
		}
		return array_merge( $out, $this->common() );
	}

	/** Address where the provider tells what happened. */
	public function hook_url(): string {
		return rest_url( 'liberonda-forms/v1/pay/hook/' . static::ID );
	}

	/** Whether an amount can be paid here. */
	public function takes( $units, $currency, $repeat = null ): bool {
		if ( $repeat && ! static::REPEATS ) {
			return false;
		}
		if ( static::CURRENCIES && ! in_array( $currency, static::CURRENCIES, true ) ) {
			return false;
		}
		return $units >= ( isset( static::LEAST[ $currency ] ) ? static::LEAST[ $currency ] : 1 );
	}

	/** An answer about a payment, with every key. */
	protected static function answer( $state, array $more = array() ) {
		return $more + array(
			'state'        => $state,
			'amount'       => 0,
			'currency'     => '',
			'ref'          => '',
			'charge'       => '',
			'refunded'     => 0,
			'method'       => '',
			'subscription' => '',
			'error'        => '',
		);
	}

	/** One value inside an answer, or ''. */
	protected static function at( $data, ...$path ) {
		foreach ( $path as $name ) {
			if ( ! is_array( $data ) || ! isset( $data[ $name ] ) ) {
				return '';
			}
			$data = $data[ $name ];
		}
		return $data;
	}

	/** A text no longer than a provider takes. */
	protected static function cut( $text, $length ) {
		return \Liberonda\Forms\Entries::cut( trim( wp_strip_all_tags( (string) $text ) ), $length );
	}

	/** Not from the provider. */
	protected static function forged() {
		return new \WP_Error( 'liberonda_forms_pay_forged', 'The signature is not valid.', array( 'status' => 401 ) );
	}

	/** "it-IT" of a language, or the first of a list that fits. */
	protected static function locale( $lang, array $known, $none = '' ) {
		$tag = str_replace( '_', '-', (string) $lang );
		foreach ( array( $tag, strtok( $tag, '-' ) ) as $try ) {
			foreach ( $known as $one ) {
				if ( 0 === strcasecmp( str_replace( '_', '-', $one ), $try ) ) {
					return $one;
				}
			}
		}
		foreach ( $known as $one ) {
			if ( 0 === strcasecmp( strtok( str_replace( '_', '-', $one ), '-' ), (string) strtok( $tag, '-' ) ) ) {
				return $one;
			}
		}
		return $none;
	}

	/** Units as the decimal most providers want: "19.90", "1990" for yen. */
	protected static function decimal( $units, $currency ) {
		return Units::decimal( $units, $currency );
	}

	/** What the panel shows about the way to pay. */
	public function capabilities(): array {
		return array(
			'id'         => static::ID,
			'name'       => $this->name(),
			'ready'      => $this->configured(),
			'mode'       => $this->mode(),
			'offline'    => static::OFFLINE,
			'repeats'    => static::REPEATS,
			'refunds'    => static::REFUNDS,
			'currencies' => array_values( static::CURRENCIES ),
		);
	}

	/** The address for notices, when the owner has to enter it. */
	public function copies(): array {
		return static::HOOK ? array(
			array(
				'label' => __( 'Webhook address to enter in your account', 'liberonda-forms' ),
				'text'  => $this->hook_url(),
			),
		) : array();
	}
}
