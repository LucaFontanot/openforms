<?php
/**
 * Panel routes for payments.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Reading needs the capability to read entries. Moving money needs its own.
 *
 * @internal
 */
class Rest_Payments {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		$read  = 'liberonda_forms_read_entries';
		$one   = '/admin/payments/(?P<id>\d+)';
		$money = static function () {
			return current_user_can( 'liberonda_forms_read_entries' ) && current_user_can( 'liberonda_forms_refund_payments' );
		};
		Rest::route( '/admin/payments', 'GET', array( self::class, 'index' ), $read );
		Rest::route( $one, 'GET', array( self::class, 'show' ), $read );
		Rest::route( $one . '/check', 'POST', array( self::class, 'check' ), $read );
		Rest::route( $one . '/refund', 'POST', array( self::class, 'refund' ), $money );
		Rest::route( $one . '/paid', 'POST', array( self::class, 'paid' ), $money );
		Rest::route( $one . '/cancel', 'POST', array( self::class, 'cancel' ), $money );
	}

	/** Do something with the payment of a request and show it as it is then. */
	private static function of( \WP_REST_Request $request, callable $work ) {
		$row = Store::get( (int) $request->get_url_params()['id'] );
		if ( ! $row ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
		}
		$done = $work( $row );
		if ( is_wp_error( $done ) ) {
			$data = $done->get_error_data();
			return is_array( $data ) && isset( $data['status'] ) ? $done : Rest::error( $done->get_error_code(), $done->get_error_message(), 502 );
		}
		return Listing::detail( Store::get( $row['id'] ) );
	}

	/** GET admin/payments. */
	public static function index( \WP_REST_Request $request ) {
		$args = array_intersect_key( $request->get_query_params(), array_flip( Listing::ARGS ) );
		$list = Listing::query( $args );
		return is_wp_error( $list ) ? $list : array(
			'items'  => array_map( array( Listing::class, 'item' ), array_values( $list['rows'] ) ),
			'total'  => $list['total'],
			'totals' => Listing::totals( $args ),
		);
	}

	/** GET admin/payments/{id}. */
	public static function show( \WP_REST_Request $request ) {
		return self::of( $request, '__return_true' );
	}

	/** POST admin/payments/{id}/check: asks the provider. */
	public static function check( \WP_REST_Request $request ) {
		return self::of(
			$request,
			static function ( array $row ) {
				if ( $row['parent_id'] ) {
					return Flow::look_again( $row );
				}
				$seen = Flow::look( $row );
				if ( is_wp_error( $seen ) || '' === $row['subscription'] ) {
					return $seen;
				}
				return Subscriptions::sync( Store::get( $row['id'] ) );
			}
		);
	}

	/** POST admin/payments/{id}/refund: { amount, before, manual }. */
	public static function refund( \WP_REST_Request $request ) {
		return self::of(
			$request,
			static function ( array $row ) use ( $request ) {
				$typed  = $request->get_param( 'amount' );
				$units  = Units::of( is_scalar( $typed ) ? str_replace( ',', '.', (string) $typed ) : null, $row['currency'] );
				$before = $request->get_param( 'before' );
				if ( null === $units || ! is_numeric( $before ) ) {
					return Rest::error( 'liberonda_forms_pay_amount', __( 'Write the amount as a number.', 'liberonda-forms' ) );
				}
				return Desk::refund( $row, $units, (int) $before, rest_sanitize_boolean( $request->get_param( 'manual' ) ) );
			}
		);
	}

	/** POST admin/payments/{id}/paid. */
	public static function paid( \WP_REST_Request $request ) {
		return self::of( $request, array( Desk::class, 'paid' ) );
	}

	/** POST admin/payments/{id}/cancel: ends a subscription. */
	public static function cancel( \WP_REST_Request $request ) {
		return self::of( $request, array( Subscriptions::class, 'cancel' ) );
	}
}
