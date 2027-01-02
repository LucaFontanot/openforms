<?php
/**
 * The ways to pay this plugin knows.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing of a provider is loaded before somebody asks for it, and no request is made before a
 * person wants to pay.
 *
 * @internal
 */
class Gateways {

	const CLASSES = array(
		'stripe'       => 'Stripe',
		'paypal'       => 'Paypal',
		'mollie'       => 'Mollie',
		'satispay'     => 'Satispay',
		'nexi'         => 'Nexi',
		'sumup'        => 'Sumup',
		'square'       => 'Square',
		'authorizenet' => 'Authorizenet',
		'razorpay'     => 'Razorpay',
		'pagbank'      => 'Pagbank',
		'payfast'      => 'Payfast',
		'bank'         => 'Bank',
		'cash'         => 'Cash',
	);

	/** @var Gateway[] */
	private static $made = array();

	/** One, or null. */
	public static function get( $id ) {
		if ( ! is_string( $id ) || ! isset( self::CLASSES[ $id ] ) ) {
			return null;
		}
		if ( ! isset( self::$made[ $id ] ) ) {
			$class = __NAMESPACE__ . '\\' . self::CLASSES[ $id ];
			if ( ! class_exists( $class ) ) {
				return null;
			}
			self::$made[ $id ] = new $class();
		}
		return self::$made[ $id ];
	}

	/** @return Gateway[] By id. */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::CLASSES ) as $id ) {
			$out[ $id ] = self::get( $id );
		}
		return array_filter( $out );
	}

	/**
	 * Work with a way to pay and the keys a payment was made with. There is one object for each
	 * way, so the mode is always given back.
	 *
	 * @param array    $payment Row.
	 * @param callable $work    Gets the gateway.
	 * @return mixed What it returns, or an error.
	 */
	public static function with( array $payment, callable $work ) {
		$gateway = self::get( $payment['provider'] );
		if ( ! $gateway ) {
			return new \WP_Error( 'liberonda_forms_pay_gone', __( 'This way to pay is not available any more.', 'liberonda-forms' ), array( 'status' => 409 ) );
		}
		$gateway->in_mode( $payment['mode'] );
		try {
			return $work( $gateway );
		} catch ( \Throwable $e ) {
			\Liberonda\Forms\Submission::log( $e );
			return new \WP_Error( 'liberonda_forms_exception', $e->getMessage(), array( 'status' => 500 ) );
		} finally {
			$gateway->in_mode( '' );
		}
	}

	/** Name of a way to pay, also of one that is not there any more. */
	public static function name( $id ) {
		if ( 'free' === $id ) {
			return __( 'Nothing to pay', 'liberonda-forms' );
		}
		if ( 'manual' === $id ) {
			return __( 'Marked as paid by hand', 'liberonda-forms' );
		}
		$gateway = self::get( $id );
		return $gateway ? $gateway->name() : (string) $id;
	}

	/**
	 * The ways to pay a person can choose from.
	 *
	 * @param array      $set      Group of the form.
	 * @param int|null   $units    Amount; null when it is not known yet.
	 * @param string     $currency Currency.
	 * @param array|null $repeat   How often.
	 * @return Gateway[] By id, as the owner put them in order.
	 */
	public static function offered( array $set, $units, $currency, $repeat = null ) {
		$out = array();
		foreach ( isset( $set['providers'] ) ? $set['providers'] : array() as $id ) {
			$gateway = self::get( $id );
			if ( $gateway && $gateway->in_mode( '' )->configured() && $gateway->takes( null === $units ? PHP_INT_MAX : $units, $currency, $repeat ) ) {
				$out[ $id ] = $gateway;
			}
		}
		return $out;
	}
}
