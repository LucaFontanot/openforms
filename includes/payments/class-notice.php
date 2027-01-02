<?php
/**
 * Notices of the providers, and the check of a discount code.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Two public addresses. A notice only says which payment to look at: what it claims is believed
 * only when its provider cannot be asked, and then only with a valid signature.
 *
 * @internal
 */
class Notice {

	/** Notices with a wrong signature one network may send in an hour. */
	const FORGED = 300;

	/** Codes one network may try in an hour. */
	const CODES = 30;

	/** A notice is small. */
	const LONGEST = 1048576;

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		// Public: providers have no account here. Signatures are verified, or the provider is asked what happened.
		Rest::route( '/pay/hook/(?P<id>[a-z]{2,20})', 'GET, POST', array( self::class, 'receive' ), Rest::ANYONE );
		Rest::route( '/pay/code', 'POST', array( self::class, 'code' ), Rest::ANYONE );
	}

	/** GET or POST pay/hook/{id}. */
	public static function receive( \WP_REST_Request $request ) {
		$id      = (string) $request->get_url_params()['id'];
		$gateway = Gateways::get( $id );
		if ( ! $gateway || $gateway::OFFLINE ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
		}
		$net  = 'phf' . Counter::hash( Counter::network( Counter::client_ip() ) );
		$body = (string) $request->get_body();
		if ( strlen( $body ) > self::LONGEST || Counter::count( $net ) >= self::FORGED ) {
			return Rest::error( 'liberonda_forms_too_many', 'Too many notices.', 429 );
		}
		$headers = array();
		foreach ( $request->get_headers() as $name => $values ) {
			$headers[ str_replace( '_', '-', strtolower( $name ) ) ] = implode( ',', (array) $values );
		}
		$params = array_merge( $request->get_query_params(), $request->get_body_params() );
		$now    = $gateway->in_mode( '' )->mode();
		$found  = null;
		// Somebody can still pay with the keys of before after the owner changed the mode.
		foreach ( $gateway::MODES ? array( $now, 'live' === $now ? 'test' : 'live' ) : array( 'live' ) as $mode ) {
			$found = Gateways::with(
				array(
					'provider' => $id,
					'mode'     => $mode,
				),
				static function ( Gateway $one ) use ( $body, $headers, $params ) {
					return $one->event( $body, $headers, $params );
				}
			);
			if ( ! is_wp_error( $found ) || ! self::forged( $found ) ) {
				break;
			}
		}
		if ( is_wp_error( $found ) ) {
			if ( self::forged( $found ) ) {
				Counter::attempt( $net, self::FORGED );
				return Rest::error( 'liberonda_forms_pay_forged', 'The signature is not valid.', 401 );
			}
			// The provider sends it again later.
			return self::later();
		}
		return $found ? self::followed( $id, $mode, $found ) : array( 'ok' => true );
	}

	private static function forged( \WP_Error $error ) {
		return 'liberonda_forms_pay_forged' === $error->get_error_code();
	}

	private static function later() {
		return Rest::error( 'liberonda_forms_pay_later', 'Please send this again later.', 503 );
	}

	/** Look at the payment a notice is about. */
	private static function followed( $id, $mode, array $found ) {
		$name = static function ( $key ) use ( $found ) {
			return isset( $found[ $key ] ) && is_scalar( $found[ $key ] ) ? (string) $found[ $key ] : '';
		};
		$row  = Store::by( $id, 'subscription', $name( 'subscription' ) );
		$row  = $row ? $row : Store::by( $id, 'charge', $name( 'charge' ) );
		$row  = $row ? $row : Store::by( $id, 'ref', $name( 'ref' ) );
		$row  = $row ? $row : Store::find( $name( 'uid' ) );
		$row  = $row ? $row : Store::starting( $name( 'start' ) );
		if ( ! $row ) {
			// Of another site with the same account, or of a payment that was deleted.
			return array( 'ok' => true );
		}
		if ( $row['parent_id'] ) {
			$again = Flow::look_again( $row );
			$row   = Store::get( $row['parent_id'] );
			if ( is_wp_error( $again ) || ! $row ) {
				return $row ? self::later() : array( 'ok' => true );
			}
		}
		if ( '' !== $name( 'subscription' ) && '' !== $row['subscription'] && ! in_array( $row['state'], Flow::UNPAID, true ) ) {
			$done = Subscriptions::sync( $row );
		} else {
			$said = isset( $found['found'] ) && is_array( $found['found'] ) ? array(
				'provider' => $id,
				'mode'     => $mode,
			) + $found['found'] : array();
			$done = Flow::look( $row, $name( 'ref' ), $said );
		}
		return is_wp_error( $done ) ? self::later() : array( 'ok' => true );
	}

	/** POST pay/code: { form, code, lang }. What a code takes off, so that the page can show it. */
	public static function code( \WP_REST_Request $request ) {
		$typed = $request->get_param( 'code' );
		$id    = absint( is_scalar( $request->get_param( 'form' ) ) ? $request->get_param( 'form' ) : 0 );
		$doc   = $id ? Forms::published( $id ) : null;
		if ( ! $doc || ! Form_Settings::on( $doc ) || ! is_string( $typed ) ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
		}
		$lang = Languages::pick( $doc, is_string( $request->get_param( 'lang' ) ) ? $request->get_param( 'lang' ) : '' );
		return Languages::in(
			$lang,
			static function () use ( $doc, $typed, $id, $lang ) {
				if ( ! Counter::attempt( 'pcd' . Counter::hash( Counter::network( Counter::client_ip() ) ), self::CODES ) ) {
					return Rest::error( 'liberonda_forms_too_many', __( 'Too many codes were tried. Try again in an hour.', 'liberonda-forms' ), 429 );
				}
				$currency = Form_Settings::currency( $doc );
				$item     = Codes::find( Form_Settings::of( $doc ), $typed );
				// Whether the total is enough is for the page to say: it changes with every answer.
				$no = Codes::refusal( $item, $id, PHP_INT_MAX, $currency, $lang );
				if ( '' !== $no ) {
					return array(
						'ok'      => false,
						'message' => $no,
					);
				}
				$least = '' === $item['minimum'] ? 0 : (int) Units::of( $item['minimum'], $currency );
				return array(
					'ok'      => true,
					'code'    => $item['code'],
					'points'  => 'percent' === $item['kind'] ? Units::points( $item['value'] ) : 0,
					'units'   => 'percent' === $item['kind'] ? 0 : (int) Units::of( $item['value'], $currency ),
					'least'   => $least,
					/* translators: %s: amount. */
					'message' => $least ? sprintf( __( 'This discount code needs a total of at least %s.', 'liberonda-forms' ), Units::show( $least, $currency, $lang ) ) : '',
				);
			}
		);
	}
}
