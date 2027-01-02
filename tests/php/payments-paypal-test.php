<?php
/**
 * PayPal against an invented PayPal: orders, notices, refunds and subscriptions.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';
require __DIR__ . '/payments-kit.php';

use Liberonda\Forms\Integrations;
use Liberonda\Forms\Payments\Flow;
use Liberonda\Forms\Payments\Gateways;
use Liberonda\Forms\Payments\Store;

update_option( Integrations::OPTION . 'paypal', array( 'mode' => 'test', 'test_client' => 'client', 'test_secret' => 'shh', 'test_hook' => 'WH-1' ), false );

$pp = (object) array(
	'asked'  => array(),
	'orders' => array(),
	'signed' => 'SUCCESS',
	'tokens' => 0,
	'sales'  => array(),
	'sub'    => 'APPROVAL_PENDING',
);
add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) use ( $pp ) {
		if ( 'api-m.sandbox.paypal.com' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $done;
		}
		$path        = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ask         = $args['method'] . ' ' . $path;
		$pp->asked[] = $ask;
		$pp->head    = array_change_key_case( (array) $args['headers'] );
		$pp->raw     = is_string( $args['body'] ) ? $args['body'] : '';
		$pp->body    = (array) json_decode( $pp->raw, true );
		$part        = explode( '/', $path );
		$status      = 200;
		$out         = array();
		if ( '/v1/oauth2/token' === $path ) {
			++$pp->tokens;
			$out = array( 'access_token' => 'T' . $pp->tokens, 'expires_in' => 32400 );
		} elseif ( isset( $pp->old ) && 'Bearer ' . $pp->old === $pp->head['authorization'] ) {
			$status = 401;
		} elseif ( 'POST /v2/checkout/orders' === $ask ) {
			$id                = 'ORDER' . ( count( $pp->orders ) + 1 );
			$pp->orders[ $id ] = array( 'id' => $id, 'status' => 'PAYER_ACTION_REQUIRED', 'purchase_units' => $pp->body['purchase_units'] );
			$out               = $pp->orders[ $id ] + array( 'links' => array( array( 'rel' => 'self', 'href' => 'https://x.example/' ), array( 'rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=' . $id ) ) );
		} elseif ( 'orders' === $part[3] && isset( $pp->orders[ $part[4] ] ) ) {
			$order = &$pp->orders[ $part[4] ];
			if ( 'POST' === $args['method'] ) {
				$order['status']                        = 'COMPLETED';
				$order['purchase_units'][0]['payments'] = array( 'captures' => array( array( 'id' => 'CAP' . $part[4], 'status' => 'COMPLETED', 'amount' => $order['purchase_units'][0]['amount'] ) ) );
			}
			$out = $order;
		} elseif ( 'notifications' === $part[2] ) {
			$out = array( 'verification_status' => $pp->signed );
		} elseif ( 'captures' === $part[3] ) {
			$out = array( 'id' => 'REF1', 'status' => 'COMPLETED' );
		} elseif ( 'products' === $part[3] ) {
			$out = array( 'id' => 'PROD1' );
		} elseif ( 'plans' === $part[3] ) {
			$out = array( 'id' => 'P-1' );
		} elseif ( 'POST /v1/billing/subscriptions' === $ask ) {
			$pp->uid = $pp->body['custom_id'];
			$out     = array( 'id' => 'I-SUB1', 'links' => array( array( 'rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/sub' ) ) );
		} elseif ( isset( $part[5] ) && 'transactions' === $part[5] ) {
			$out = array( 'transactions' => $pp->sales );
		} elseif ( isset( $part[5] ) && 'cancel' === $part[5] ) {
			$pp->sub = 'CANCELLED';
			$status  = 204;
		} elseif ( 'subscriptions' === $part[3] ) {
			$out = array( 'id' => 'I-SUB1', 'status' => $pp->sub, 'custom_id' => $pp->uid );
		} else {
			$status = 404;
		}
		return array( 'response' => array( 'code' => $status, 'message' => '' ), 'headers' => array(), 'body' => wp_json_encode( $out ), 'cookies' => array(), 'filename' => null );
	},
	5,
	3
);
$notice = static function ( $type, array $about, $whole = true ) {
	$request = new WP_REST_Request( 'POST', '/liberonda-forms/v1/pay/hook/paypal' );
	$request->set_header( 'content-type', 'application/json' );
	foreach ( array( 'auth-algo' => 'SHA256withRSA', 'cert-url' => 'https://api.sandbox.paypal.com/c', 'transmission-id' => 't', 'transmission-sig' => $whole ? 's' : '', 'transmission-time' => 'now' ) as $name => $value ) {
		$request->set_header( 'paypal-' . $name, $value );
	}
	$request->set_body( '{"event_type": "' . $type . '",  "resource": ' . wp_json_encode( $about ) . '}' );
	return rest_do_request( $request )->get_status();
};
$by = array( 'pay' => array( 'provider' => 'paypal' ) );

/* One payment. */

$id                    = $form( array( 'providers' => array( 'paypal' ) ) );
list( , $entry, $pay ) = $send( $id, $by );
$go                    = Flow::begin( $pay, 'paypal' );
$pay                   = Store::get( $pay['id'] );
liberonda_forms_eq( array( 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1', 'ORDER1' ), array( $go['url'], $pay['ref'] ), 'the page of PayPal' );
liberonda_forms_eq( array( array( 'currency_code' => 'EUR', 'value' => '49.00' ), $pay['uid'] ), array( $pp->body['purchase_units'][0]['amount'], $pp->body['purchase_units'][0]['custom_id'] ), 'the amount is the one written down' );
liberonda_forms_ok( ! empty( $pp->head['paypal-request-id'] ), 'the request can be repeated' );
liberonda_forms_eq( 'waiting', Flow::look( $pay )['state'], 'not approved is not paid' );
liberonda_forms_eq( array(), $left( $entry ), 'and nothing leaves' );

$pp->orders['ORDER1']['status'] = 'APPROVED';
$about                          = array( 'id' => 'ORDER1', 'purchase_units' => array( array( 'custom_id' => $pay['uid'] ) ) );
$pp->signed                     = 'FAILURE';
liberonda_forms_eq( 401, $notice( 'CHECKOUT.ORDER.APPROVED', $about ), 'a notice PayPal does not know' );
liberonda_forms_eq( 401, $notice( 'CHECKOUT.ORDER.APPROVED', $about, false ), 'a notice without a signature' );
liberonda_forms_eq( 'waiting', Store::get( $pay['id'] )['state'], 'change nothing' );
$pp->signed = 'SUCCESS';
liberonda_forms_eq( 200, $notice( 'CHECKOUT.ORDER.APPROVED', $about ), 'a good notice' );
$now = Store::get( $pay['id'] );
liberonda_forms_eq( array( 'paid', 'CAPORDER1' ), array( $now['state'], $now['charge'] ), 'takes the money of an approved order' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'and the e-mails leave' );
$notice( 'PAYMENT.CAPTURE.COMPLETED', array( 'custom_id' => $pay['uid'], 'supplementary_data' => array( 'related_ids' => array( 'order_id' => 'ORDER1' ) ) ) );
liberonda_forms_eq( 1, count( array_keys( $pp->asked, 'POST /v2/checkout/orders/ORDER1/capture', true ) ), 'the money is taken once' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'the e-mails leave once' );

$paypal = Gateways::get( 'paypal' );
$back   = $paypal->refund( $now, 1050, 'key' );
liberonda_forms_eq( array( array( 'ref' => 'REF1' ), array( 'currency_code' => 'EUR', 'value' => '10.50' ), 'key' ), array( $back, $pp->body['amount'], $pp->head['paypal-request-id'] ), 'a part is given back' );

/* An order for another amount is never taken. */

list( , , $pay ) = $send( $id, $by );
Flow::begin( $pay, 'paypal' );
$pp->orders['ORDER2']['status']                               = 'APPROVED';
$pp->orders['ORDER2']['purchase_units'][0]['amount']['value'] = '0.49';
Flow::look( Store::get( $pay['id'] ) );
liberonda_forms_ok( 'paid' !== Store::get( $pay['id'] )['state'] && ! in_array( 'POST /v2/checkout/orders/ORDER2/capture', $pp->asked, true ), 'another amount is not taken' );

/* A token that is refused is asked again, once. */

$pp->old = 'T' . $pp->tokens;
$before  = $pp->tokens;
list( , , $pay ) = $send( $id, $by );
liberonda_forms_ok( ! is_wp_error( Flow::begin( $pay, 'paypal' ) ), 'the payment starts with a new token' );
liberonda_forms_eq( $before + 1, $pp->tokens, 'asked once' );

/* A subscription. */

$sub = array( 'amount' => array( 'currency_code' => 'EUR', 'value' => '49.00' ) );
$row = array_merge( Store::get( $pay['id'] ), array( 'uid' => 'u1', 'ref' => '', 'parent_id' => 0, 'subscription' => '' ) );
$out = $paypal->start( $row, array( 'title' => 'Club', 'lang' => 'it_IT', 'back' => 'https://a.example/', 'cancel' => 'https://a.example/', 'reference' => 'r', 'fresh' => 1, 'repeat' => array( 'unit' => 'month', 'every' => 1, 'times' => 0 ) ) );
liberonda_forms_eq( array( 'I-SUB1', 'https://www.sandbox.paypal.com/sub', 'it-IT' ), array( $out['ref'], $out['url'], $pp->body['application_context']['locale'] ), 'a subscription begins' );
$row['ref'] = 'I-SUB1';
liberonda_forms_eq( 'waiting', $paypal->ask( $row )['state'], 'not approved yet' );
$pp->sub   = 'ACTIVE';
liberonda_forms_eq( 'processing', $paypal->ask( $row )['state'], 'approved, the money is on its way' );
$pp->sales = array( array( 'id' => 'S2', 'status' => 'COMPLETED', 'time' => '2027-02-01T10:00:00Z', 'amount_with_breakdown' => array( 'gross_amount' => $sub['amount'] ) ), array( 'id' => 'S1', 'status' => 'COMPLETED', 'time' => '2027-01-01T10:00:00Z', 'amount_with_breakdown' => array( 'gross_amount' => $sub['amount'] ) ) );
$first     = $paypal->ask( $row );
liberonda_forms_eq( array( 'paid', 4900, 'S1', 'I-SUB1', 'u1' ), array( $first['state'], $first['amount'], $first['charge'], $first['subscription'], $first['uid'] ), 'the first payment is the oldest' );
$row['subscription'] = 'I-SUB1';
liberonda_forms_eq( array( 'S1', 'S2' ), array_column( $paypal->renewals( $row ), 'charge' ), 'the renewals, in order' );
liberonda_forms_ok( is_wp_error( $paypal->refund( $row, 100, 'k' ) ), 'a payment of a subscription is refunded at PayPal' );
liberonda_forms_eq( array( 'active', true, 'ended' ), array( $paypal->subscription( $row ), $paypal->cancel( $row ), $paypal->subscription( $row ) ), 'ended by the owner' );

/* Currencies. */

liberonda_forms_eq( array( true, false, false ), array( $paypal->takes( 100000, 'HUF' ), $paypal->takes( 100050, 'HUF' ), $paypal->takes( 100, 'XOF' ) ), 'whole forints, and only known currencies' );

$clean();
liberonda_forms_done();
