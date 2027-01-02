<?php
/**
 * The ways to pay besides Stripe and PayPal, with an invented internet: what is asked, what an
 * answer means, which notices are believed.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Integrations;
use Liberonda\Forms\Payments\Gateways;

wp_set_current_user( 1 );
$ids    = array( 'mollie', 'satispay', 'nexi', 'sumup', 'square', 'authorizenet', 'razorpay', 'pagbank', 'payfast', 'bank', 'cash' );
$before = array();
foreach ( $ids as $one ) {
	$before[ $one ] = array( get_option( Integrations::OPTION . $one ), get_option( Integrations::OPTION . '@' . $one ) );
	delete_option( Integrations::OPTION . $one );
	delete_option( Integrations::OPTION . '@' . $one );
}

// The invented internet: the first rule whose method and piece of the address fit answers.
$net = (object) array(
	'asked' => array(),
	'rules' => array(),
);
add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) use ( $net ) {
		$body         = is_string( $args['body'] ) ? $args['body'] : '';
		$net->asked[] = array( $args['method'], $url, $body, (array) $args['headers'] );
		$status       = 404;
		$answer       = '{}';
		foreach ( $net->rules as $rule ) {
			if ( $rule[0] === $args['method'] && false !== strpos( $url . ' ' . $body, $rule[1] ) ) {
				$answer = is_string( $rule[2] ) ? $rule[2] : wp_json_encode( $rule[2] );
				$status = isset( $rule[3] ) ? $rule[3] : 200;
				break;
			}
		}
		return array(
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => $answer,
			'cookies'  => array(),
			'filename' => null,
		);
	},
	1,
	3
);
$allow = static function () {
	return true;
};
add_filter( 'http_request_host_is_external', $allow );

/** Answer like this from now on, and forget what was asked. */
$answers = static function ( array ...$rules ) use ( $net ) {
	$net->rules = $rules;
	$net->asked = array();
};
/** The last request with its JSON read. */
$last = static function () use ( $net ) {
	$one = end( $net->asked );
	return array(
		'method' => $one[0],
		'url'    => $one[1],
		'body'   => $one[2],
		'json'   => json_decode( $one[2], true ),
		'head'   => array_change_key_case( $one[3] ),
	);
};
$uid = '0123456789abcdef01234567';
$row = static function ( $id, array $more = array() ) use ( $uid ) {
	return $more + array(
		'id'           => 0,
		'uid'          => $uid,
		'entry_id'     => 0,
		'form_id'      => 0,
		'parent_id'    => 0,
		'kind'         => 'once',
		'provider'     => $id,
		'mode'         => 'test',
		'state'        => 'waiting',
		'currency'     => 'EUR',
		'amount'       => 1990,
		'refunded'     => 0,
		'ref'          => '',
		'charge'       => '',
		'subscription' => '',
		'details'      => array(),
		'paid_at'      => null,
		'created_at'   => gmdate( 'Y-m-d H:i:s', time() - 60 ),
	);
};
$order = static function ( $id, array $more = array() ) use ( $uid ) {
	return $more + array(
		'reference' => substr( $uid, 0, 16 ),
		'title'     => 'Course & "lunch"',
		'email'     => 'anna@example.test',
		'lang'      => 'it_IT',
		'back'      => 'https://shop.example.org/?pay=done',
		'cancel'    => 'https://shop.example.org/?pay=stop',
		'hook'      => 'https://shop.example.org/wp-json/liberonda-forms/v1/pay/hook/' . $id,
		'expires'   => time() + HOUR_IN_SECONDS,
		'repeat'    => null,
		'fresh'     => 1,
	);
};
$keys  = static function ( $id, array $values ) {
	$schema = Liberonda\Forms\Integration_Settings::schema( Liberonda\Forms\Services\Library::find( $id ), 'site_settings' );
	update_option( Integrations::OPTION . $id, Liberonda\Forms\Integration_Settings::sealed( $schema, $values ), false );
};
$do    = static function ( array $payment, callable $work ) {
	return Gateways::with( $payment, $work );
};
$start = static function ( array $payment, array $order ) use ( $do ) {
	return $do( $payment, static function ( $one ) use ( $payment, $order ) {
		return $one->start( $payment, $order );
	} );
};
$ask   = static function ( array $payment ) use ( $do ) {
	return $do( $payment, static function ( $one ) use ( $payment ) {
		return $one->ask( $payment );
	} );
};
$event = static function ( $id, $body, array $headers = array(), array $params = array(), $mode = 'test' ) use ( $do ) {
	return $do( array( 'provider' => $id, 'mode' => $mode ), static function ( $one ) use ( $body, $headers, $params ) {
		return $one->event( $body, $headers, $params );
	} );
};
$back  = static function ( array $payment, $units = 500 ) use ( $do ) {
	return $do( $payment, static function ( $one ) use ( $payment, $units ) {
		return $one->refund( $payment, $units, 'refund-1' );
	} );
};
$test  = static function ( $id ) {
	return Gateways::get( $id )->in_mode( '' )->test();
};
$wrong = static function ( $got, $code, $text ) {
	liberonda_forms_ok( is_wp_error( $got ) && ( '' === $code || $got->get_error_code() === $code ), $text );
};
$month = array( 'unit' => 'month', 'every' => 1, 'times' => 0 );

/* All of them. */

foreach ( $ids as $id ) {
	$one = Gateways::get( $id );
	liberonda_forms_ok( $one && $one->id() === $id, "$id is there" );
	liberonda_forms_ok( ! $one->configured(), "$id is not set up without keys" );
	liberonda_forms_ok( '' !== $one->name() && '' !== $one->label() && $one->about()['steps'], "$id says what it is and what to do" );
	liberonda_forms_eq( 'payment', $one->about()['category'], "$id is a way to pay" );
}

/* Mollie. */

$keys( 'mollie', array( 'mode' => 'test', 'test_secret' => 'live_abcdefgh12345678' ) );
$answers();
$wrong( $test( 'mollie' ), '', 'mollie: a live key is no key for tests' );
liberonda_forms_eq( 0, count( $net->asked ), 'mollie: and nobody is asked' );
$keys( 'mollie', array( 'mode' => 'test', 'test_secret' => 'test_abcdefgh12345678' ) );
$answers( array( 'GET', '/profiles/me', array( 'name' => 'Shop' ) ) );
liberonda_forms_eq( 'Shop', $test( 'mollie' ), 'mollie: the key works' );
$answers( array( 'GET', '/profiles/me', array( 'status' => 401, 'detail' => 'Missing authentication' ), 401 ) );
$wrong( $test( 'mollie' ), 'liberonda_forms_service_auth', 'mollie: a wrong key is told' );

$answers( array( 'POST', '/v2/payments', array( 'id' => 'tr_abcd1234', '_links' => array( 'checkout' => array( 'href' => 'https://www.mollie.com/pay' ) ) ), 201 ) );
$got = $start( $row( 'mollie' ), $order( 'mollie' ) );
liberonda_forms_eq( array( 'ref' => 'tr_abcd1234', 'url' => 'https://www.mollie.com/pay' ), $got, 'mollie: start' );
liberonda_forms_eq( array( 'currency' => 'EUR', 'value' => '19.90' ), $last()['json']['amount'], 'mollie: amount as a decimal' );
liberonda_forms_eq( 'it_IT', $last()['json']['locale'], 'mollie: language' );
liberonda_forms_eq( 'Bearer test_abcdefgh12345678', $last()['head']['authorization'], 'mollie: key of the mode' );
liberonda_forms_ok( isset( $last()['json']['webhookUrl'] ), 'mollie: address for notices' );
$start( $row( 'mollie' ), $order( 'mollie', array( 'hook' => 'http://localhost:8150/hook' ) ) );
liberonda_forms_ok( ! isset( $last()['json']['webhookUrl'] ), 'mollie: no address it cannot reach' );

$paid = array(
	'id'             => 'tr_abcd1234',
	'status'         => 'paid',
	'amount'         => array( 'currency' => 'EUR', 'value' => '19.90' ),
	'amountRefunded' => array( 'currency' => 'EUR', 'value' => '5.00' ),
	'method'         => 'ideal',
	'customerId'     => 'cst_1',
	'metadata'       => array( 'uid' => $uid ),
);
$mine = $row( 'mollie', array( 'ref' => 'tr_abcd1234', 'charge' => 'tr_abcd1234' ) );
$answers( array( 'GET', '/payments/tr_abcd1234', $paid ) );
$got = $ask( $mine );
liberonda_forms_eq( array( 'paid', 1990, 'EUR', 'tr_abcd1234', 500, $uid ), array( $got['state'], $got['amount'], $got['currency'], $got['charge'], $got['refunded'], $got['uid'] ), 'mollie: paid, part of it given back' );
$answers( array( 'GET', '/payments/tr_abcd1234', array( 'amount' => array( 'currency' => 'EUR', 'value' => '1.00' ) ) + $paid ) );
liberonda_forms_eq( 100, $ask( $mine )['amount'], 'mollie: another amount is told as it is' );
foreach ( array( 'open' => 'waiting', 'pending' => 'processing', 'failed' => 'failed', 'expired' => 'expired' ) as $told => $state ) {
	$answers( array( 'GET', '/payments/', array( 'status' => $told ) + $paid ) );
	liberonda_forms_eq( $state, $ask( $mine )['state'], "mollie: $told" );
}
liberonda_forms_eq( array(), $event( 'mollie', '', array(), array( 'id' => '../customers' ) ), 'mollie: a notice with a strange id is ignored' );
$answers( array( 'GET', '/payments/tr_next1234', array( 'id' => 'tr_next1234', 'subscriptionId' => 'sub_1' ) + $paid ) );
liberonda_forms_eq( array( 'subscription' => 'sub_1' ), $event( 'mollie', '', array(), array( 'id' => 'tr_next1234' ) ), 'mollie: notice of a renewal' );
$answers( array( 'POST', '/payments/tr_abcd1234/refunds', array( 'id' => 're_1', 'status' => 'pending' ), 201 ) );
liberonda_forms_eq( array( 'ref' => 're_1' ), $back( $mine ), 'mollie: refund' );
liberonda_forms_eq( '5.00', $last()['json']['amount']['value'], 'mollie: amount of the refund' );

$answers(
	array( 'GET', '/payments/tr_abcd1234', $paid ),
	array( 'GET', '/customers/cst_1/subscriptions', array( '_embedded' => array( 'subscriptions' => array() ) ) ),
	array( 'POST', '/customers/cst_1/subscriptions', array( 'id' => 'sub_9' ), 201 )
);
$sub = array( 'kind' => 'subscription', 'paid_at' => '2027-01-31 10:00:00' ) + $mine;
liberonda_forms_ok( ! Gateways::get( 'mollie' )->complete( $sub ), 'mollie: the subscription is still to be made' );
$got = $do( $sub, static function ( $one ) use ( $sub, $order ) {
	return $one->settled( $sub, $order( 'mollie', array( 'repeat' => array( 'unit' => 'month', 'every' => 1, 'times' => 12 ) ) ) );
} );
liberonda_forms_eq( array( 'subscription' => 'sub_9' ), $got, 'mollie: subscription made' );
liberonda_forms_eq( array( '2027-02-28', '1 months', 11 ), array( $last()['json']['startDate'], $last()['json']['interval'], $last()['json']['times'] ), 'mollie: from the next month, one time less' );

/* Satispay. */

if ( function_exists( 'openssl_pkey_new' ) ) {
	$keys( 'satispay', array( 'mode' => 'test', 'test_code' => 'ABC123' ) );
	$answers( array( 'POST', '/authentication_keys', array( 'code' => 45, 'message' => 'used' ), 403 ) );
	$wrong( $test( 'satispay' ), 'liberonda_forms_service_refused', 'satispay: a used code is told' );
	$answers( array( 'POST', '/authentication_keys', array( 'key_id' => 'key-1' ) ), array( 'GET', '/payments?limit=1', array( 'data' => array() ) ) );
	liberonda_forms_ok( is_string( $test( 'satispay' ) ), 'satispay: the code becomes a key' );
	liberonda_forms_ok( false === strpos( wp_json_encode( get_option( Integrations::OPTION . '@satispay' ) ), 'PRIVATE KEY' ), 'satispay: the key is not stored in clear' );
	$head = $last()['head'];
	liberonda_forms_eq( 'SHA-256=47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=', $head['digest'], 'satispay: digest of an empty body' );
	liberonda_forms_ok( false !== strpos( $head['authorization'], 'keyId="key-1"' ), 'satispay: signed with the key' );
	$answers( array( 'POST', '/v1/payments', array( 'id' => '0a1b2c3d-1111', 'redirect_url' => 'https://online.satispay.com/pay/1' ) ) );
	$got = $start( $row( 'satispay' ), $order( 'satispay' ) );
	liberonda_forms_eq( array( 'ref' => '0a1b2c3d-1111', 'url' => 'https://online.satispay.com/pay/1' ), $got, 'satispay: start' );
	liberonda_forms_eq( 1, count( $net->asked ), 'satispay: the code is used once' );
	liberonda_forms_ok( false !== strpos( $last()['json']['callback_url'], 'payment_id={uuid}' ), 'satispay: address for notices' );
	liberonda_forms_eq( 'SHA-256=' . base64_encode( hash( 'sha256', $last()['body'], true ) ), $last()['head']['digest'], 'satispay: digest of what was sent' );
	$mine = $row( 'satispay', array( 'ref' => '0a1b2c3d-1111', 'charge' => '0a1b2c3d-1111' ) );
	$paid = array( 'id' => '0a1b2c3d-1111', 'status' => 'ACCEPTED', 'amount_unit' => 1990, 'currency' => 'EUR', 'metadata' => array( 'uid' => $uid ) );
	$answers( array( 'GET', '/payments/0a1b2c3d-1111', $paid ) );
	liberonda_forms_eq( array( 'paid', 1990 ), array( $ask( $mine )['state'], $ask( $mine )['amount'] ), 'satispay: paid' );
	$answers( array( 'GET', '/payments/', array( 'amount_unit' => 10 ) + $paid ) );
	liberonda_forms_eq( 10, $ask( $mine )['amount'], 'satispay: another amount is told as it is' );
	$answers( array( 'GET', '/payments/', array( 'status' => 'CANCELED', 'expired' => false ) + $paid ) );
	liberonda_forms_eq( 'failed', $ask( $mine )['state'], 'satispay: cancelled' );
	$answers( array( 'GET', '/payments/', array( 'status' => 'CANCELED', 'expired' => true ) + $paid ) );
	liberonda_forms_eq( 'expired', $ask( $mine )['state'], 'satispay: too late' );
	liberonda_forms_eq( array( 'ref' => '0a1b2c3d-1111' ), $event( 'satispay', '', array(), array( 'payment_id' => '0a1b2c3d-1111' ) ), 'satispay: notice' );
	liberonda_forms_eq( array(), $event( 'satispay', '', array(), array( 'payment_id' => 'a/../b' ) ), 'satispay: a notice with a strange name' );
	$answers( array( 'POST', '/v1/payments', array( 'id' => 'back-0001', 'status' => 'ACCEPTED' ) ) );
	liberonda_forms_eq( array( 'ref' => 'back-0001' ), $back( $mine ), 'satispay: refund' );
	liberonda_forms_eq( array( 'REFUND', 500 ), array( $last()['json']['flow'], $last()['json']['amount_unit'] ), 'satispay: what a refund says' );
}

/* Nexi. */

$keys( 'nexi', array( 'mode' => 'test', 'test_secret' => 'nexi-key-123456' ) );
$answers( array( 'GET', '/orders?maxRecords=1', array(), 401 ) );
$wrong( $test( 'nexi' ), 'liberonda_forms_service_refused', 'nexi: a wrong key is told' );
$answers( array( 'POST', '/orders/hpp', array( 'hostedPage' => 'https://xpaysandbox.nexigroup.com/page' ) ) );
$got = $start( $row( 'nexi' ), $order( 'nexi' ) );
liberonda_forms_eq( 'https://xpaysandbox.nexigroup.com/page', $got['url'], 'nexi: start' );
liberonda_forms_ok( 0 === strpos( $got['ref'], substr( $uid, 0, 16 ) ) && strlen( $got['ref'] ) <= 27, 'nexi: a name the order may have' );
liberonda_forms_eq( array( '1990', 'ita' ), array( $last()['json']['order']['amount'], $last()['json']['paymentSession']['language'] ), 'nexi: amount and language' );
liberonda_forms_eq( 'nexi-key-123456', $last()['head']['x-api-key'], 'nexi: key' );
$ref  = $got['ref'];
$mine = $row( 'nexi', array( 'ref' => $ref, 'charge' => $ref ) );
$take = array( 'operationId' => 'op1', 'operationType' => 'AUTHORIZATION', 'operationResult' => 'EXECUTED', 'operationAmount' => '1990', 'operationCurrency' => 'EUR', 'operationTime' => '2027-01-01 10:00:00' );
$give = array( 'operationId' => 'op2', 'operationType' => 'REFUND', 'operationAmount' => '500', 'operationTime' => '2027-01-02 10:00:00' ) + $take;
$answers( array( 'GET', '/orders/' . $ref, array( 'operations' => array( $give, $take ) ) ) );
$got = $ask( $mine );
liberonda_forms_eq( array( 'paid', 1990, 'EUR', $ref, 500 ), array( $got['state'], $got['amount'], $got['currency'], $got['charge'], $got['refunded'] ), 'nexi: paid, part of it given back' );
$answers( array( 'GET', '/orders/', array( 'operations' => array( array( 'operationAmount' => '100' ) + $take ) ) ) );
liberonda_forms_eq( 100, $ask( $mine )['amount'], 'nexi: another amount is told as it is' );
$answers( array( 'GET', '/orders/', array( 'operations' => array( array( 'operationResult' => 'DECLINED' ) + $take ) ) ) );
liberonda_forms_eq( 'failed', $ask( $mine )['state'], 'nexi: refused' );
$answers();
liberonda_forms_eq( 'waiting', $ask( $mine )['state'], 'nexi: nobody has tried yet' );
liberonda_forms_eq( array( 'ref' => $ref, 'start' => substr( $uid, 0, 16 ) ), $event( 'nexi', wp_json_encode( array( 'operation' => array( 'orderId' => $ref ) ) ) ), 'nexi: notice' );
liberonda_forms_eq( array(), $event( 'nexi', '{"operation":{"orderId":"1/../2"}}' ), 'nexi: a notice about something else' );
$answers( array( 'GET', '/orders/', array( 'operations' => array( $take ) ) ), array( 'POST', '/operations/op1/refunds', array( 'operationId' => 'op3' ) ) );
liberonda_forms_eq( array( 'ref' => 'op3' ), $back( $mine ), 'nexi: refund' );

/* SumUp. */

$keys( 'sumup', array( 'mode' => 'test', 'test_secret' => 'sup_sk_123456', 'test_merchant' => 'MC123' ) );
$answers( array( 'GET', '/v1/merchants/MC123', array( 'sandbox' => false, 'default_currency' => 'EUR' ) ) );
$wrong( $test( 'sumup' ), '', 'sumup: a real account is not for tests' );
$answers( array( 'GET', '/v1/merchants/MC123', array( 'sandbox' => true, 'default_currency' => 'EUR', 'company' => array( 'name' => 'Shop' ) ) ) );
liberonda_forms_eq( 'Shop EUR', $test( 'sumup' ), 'sumup: the keys work' );
liberonda_forms_ok( ! Gateways::get( 'sumup' )->takes( 1990, 'USD' ) && Gateways::get( 'sumup' )->takes( 1990, 'EUR' ), 'sumup: the currency of the account only' );
$answers( array( 'POST', '/v0.1/checkouts', array( 'id' => 'chk-00001', 'hosted_checkout_url' => 'https://checkout.sumup.com/pay/1' ), 201 ) );
liberonda_forms_eq( array( 'ref' => 'chk-00001', 'url' => 'https://checkout.sumup.com/pay/1' ), $start( $row( 'sumup' ), $order( 'sumup' ) ), 'sumup: start' );
liberonda_forms_ok( false !== strpos( $last()['body'], '"amount":19.90,' ), 'sumup: amount as a number, exactly' );
liberonda_forms_eq( 'Course & "lunch"', $last()['json']['description'], 'sumup: the title is whole' );
$mine = $row( 'sumup', array( 'ref' => 'chk-00001', 'charge' => 'tx-1' ) );
$paid = '{"id":"chk-00001","status":"PAID","amount":19.9,"currency":"EUR","transactions":[{"id":"tx-1","status":"SUCCESSFUL","amount":19.9,"currency":"EUR","payment_type":"ECOM"}]}';
$answers( array( 'GET', '/v0.1/checkouts/chk-00001', $paid ), array( 'GET', '/transactions?id=tx-1', '{"events":[{"type":"REFUND","status":"REFUNDED","amount":5.0}]}' ) );
$got = $ask( $mine );
liberonda_forms_eq( array( 'paid', 1990, 'tx-1', 500 ), array( $got['state'], $got['amount'], $got['charge'], $got['refunded'] ), 'sumup: paid, part of it given back' );
$answers( array( 'GET', '/v0.1/checkouts/', str_replace( '19.9', '1.0', $paid ) ) );
liberonda_forms_eq( 100, $ask( $mine )['amount'], 'sumup: another amount is told as it is' );
$answers( array( 'GET', '/v0.1/checkouts/', array( 'status' => 'FAILED', 'amount' => 19.9, 'currency' => 'EUR' ) ) );
liberonda_forms_eq( 'failed', $ask( $mine )['state'], 'sumup: failed' );
liberonda_forms_eq( array( 'ref' => 'chk-00001' ), $event( 'sumup', '{"event_type":"CHECKOUT_STATUS_CHANGED","id":"chk-00001"}' ), 'sumup: notice' );
liberonda_forms_eq( array(), $event( 'sumup', '{"event_type":"OTHER","id":"chk-00001"}' ), 'sumup: a notice about something else' );
$answers( array( 'POST', '/v1.0/merchants/MC123/payments/tx-1/refunds', '{}', 201 ) );
liberonda_forms_eq( array( 'ref' => '' ), $back( $mine ), 'sumup: refund' );
liberonda_forms_eq( 500, $last()['json']['amount'], 'sumup: a refund in cents' );

/* Square. */

$keys( 'square', array( 'mode' => 'test', 'test_secret' => 'EAAA-123456', 'test_location' => 'L1', 'test_hook' => 'square-sign-key' ) );
$answers( array( 'GET', '/v2/locations/L1', array( 'location' => array( 'name' => 'Main', 'currency' => 'EUR', 'status' => 'ACTIVE' ) ) ) );
liberonda_forms_eq( 'Main EUR', $test( 'square' ), 'square: the keys work' );
liberonda_forms_ok( ! Gateways::get( 'square' )->takes( 1990, 'USD' ), 'square: the currency of the location only' );
liberonda_forms_ok( ! Gateways::get( 'square' )->takes( 1990, 'EUR', array( 'unit' => 'month', 'every' => 5, 'times' => 0 ) ), 'square: not every five months' );
$answers( array( 'POST', '/payment-links', array( 'payment_link' => array( 'order_id' => 'ord1', 'url' => 'https://square.link/1' ) ) ) );
liberonda_forms_eq( array( 'ref' => 'ord1', 'url' => 'https://square.link/1' ), $start( $row( 'square' ), $order( 'square' ) ), 'square: start' );
liberonda_forms_eq( array( $uid, 1990 ), array( $last()['json']['order']['metadata']['uid'], $last()['json']['order']['line_items'][0]['base_price_money']['amount'] ), 'square: what the order says' );
$mine  = $row( 'square', array( 'ref' => 'ord1', 'charge' => 'pay1' ) );
$bill  = array( 'GET', '/v2/orders/ord1', array( 'order' => array( 'state' => 'COMPLETED', 'metadata' => array( 'uid' => $uid ), 'tenders' => array( array( 'id' => 'pay1', 'payment_id' => 'pay1' ) ) ) ) );
$money = array( 'id' => 'pay1', 'status' => 'COMPLETED', 'amount_money' => array( 'amount' => 1990, 'currency' => 'EUR' ), 'refunded_money' => array( 'amount' => 500 ), 'source_type' => 'CARD', 'customer_id' => 'cus1' );
$answers( $bill, array( 'GET', '/v2/payments/pay1', array( 'payment' => $money ) ) );
$got = $ask( $mine );
liberonda_forms_eq( array( 'paid', 1990, 'pay1', 500, $uid ), array( $got['state'], $got['amount'], $got['charge'], $got['refunded'], $got['uid'] ), 'square: paid, part of it given back' );
$answers( $bill, array( 'GET', '/v2/payments/', array( 'payment' => array( 'amount_money' => array( 'amount' => 1, 'currency' => 'EUR' ) ) + $money ) ) );
liberonda_forms_eq( 1, $ask( $mine )['amount'], 'square: another amount is told as it is' );
$answers( $bill, array( 'GET', '/v2/payments/', array( 'payment' => array( 'status' => 'FAILED' ) + $money ) ) );
liberonda_forms_eq( 'failed', $ask( $mine )['state'], 'square: failed' );
$body = '{"type":"payment.updated","data":{"object":{"payment":{"id":"pay1","order_id":"ord1"}}}}';
$sign = base64_encode( hash_hmac( 'sha256', Gateways::get( 'square' )->hook_url() . $body, 'square-sign-key', true ) );
liberonda_forms_eq( array( 'ref' => 'ord1', 'charge' => 'pay1' ), $event( 'square', $body, array( 'x-square-hmacsha256-signature' => $sign ) ), 'square: notice' );
$wrong( $event( 'square', $body . ' ', array( 'x-square-hmacsha256-signature' => $sign ) ), 'liberonda_forms_pay_forged', 'square: wrong signature' );
$answers( array( 'POST', '/v2/refunds', array( 'refund' => array( 'id' => 'ref1', 'status' => 'PENDING' ) ) ) );
liberonda_forms_eq( array( 'ref' => 'ref1' ), $back( $mine ), 'square: refund' );
$answers(
	array( 'POST', '"SUBSCRIPTION_PLAN"', array( 'catalog_object' => array( 'id' => 'PLAN' ) ) ),
	array( 'POST', 'SUBSCRIPTION_PLAN_VARIATION', array( 'catalog_object' => array( 'id' => 'VAR' ) ) ),
	array( 'POST', '/payment-links', array( 'payment_link' => array( 'order_id' => 'ord2', 'url' => 'https://square.link/2' ) ) )
);
$start( $row( 'square' ), $order( 'square', array( 'repeat' => $month ) ) );
liberonda_forms_eq( 'VAR', $last()['json']['checkout_options']['subscription_plan_id'], 'square: a subscription has a plan' );
$start( $row( 'square' ), $order( 'square', array( 'repeat' => $month ) ) );
liberonda_forms_eq( 4, count( $net->asked ), 'square: the plan is made once' );

/* Authorize.net. */

$keys( 'authorizenet', array( 'mode' => 'test', 'test_login' => 'login1', 'test_secret' => 'transkey12345', 'test_hook' => 'ABCDEF0123456789', 'test_currency' => 'USD' ) );
$bom  = "\xEF\xBB\xBF";
$fine = array( 'messages' => array( 'resultCode' => 'Ok' ) );
$bad  = array( 'messages' => array( 'resultCode' => 'Error', 'message' => array( array( 'code' => 'E00007', 'text' => 'User authentication failed' ) ) ) );
$answers( array( 'POST', 'getMerchantDetailsRequest', $bom . wp_json_encode( $bad ) ) );
$wrong( $test( 'authorizenet' ), 'liberonda_forms_service_refused', 'authorizenet: wrong keys are told' );
$answers( array( 'POST', 'getMerchantDetailsRequest', $bom . wp_json_encode( $fine + array( 'merchantName' => 'Shop', 'currencies' => array( 'USD' ) ) ) ) );
liberonda_forms_eq( 'Shop', $test( 'authorizenet' ), 'authorizenet: the keys work' );
liberonda_forms_ok( ! Gateways::get( 'authorizenet' )->takes( 1990, 'EUR' ), 'authorizenet: the currency of the account only' );
$answers( array( 'POST', 'getHostedPaymentPageRequest', $bom . wp_json_encode( $fine + array( 'token' => 'tok' ) ) ) );
$usd = array( 'currency' => 'USD' );
$got = $start( $row( 'authorizenet', $usd ), $order( 'authorizenet' ) );
liberonda_forms_eq( array( 'action' => 'https://test.authorize.net/payment/payment', 'fields' => array( 'token' => 'tok' ) ), $got['form'], 'authorizenet: start with a form' );
$ref = $got['ref'];
liberonda_forms_ok( strlen( $ref ) <= 20, 'authorizenet: an invoice number has twenty letters' );
liberonda_forms_eq( '19.90', $last()['json']['getHostedPaymentPageRequest']['transactionRequest']['amount'], 'authorizenet: amount' );
liberonda_forms_eq( 'merchantAuthentication', key( $last()['json']['getHostedPaymentPageRequest'] ), 'authorizenet: the keys come first' );
$deal = static function ( $status, $amount = 19.9 ) use ( $fine, $ref, $bom ) {
	return $bom . wp_json_encode( $fine + array(
		'transaction' => array(
			'transId'           => '6001',
			'transactionStatus' => $status,
			'authAmount'        => $amount,
			'order'             => array( 'invoiceNumber' => $ref ),
			'payment'           => array( 'creditCard' => array( 'cardNumber' => 'XXXX1111', 'expirationDate' => 'XXXX', 'cardType' => 'Visa' ) ),
		),
	) );
};
$mine = $row( 'authorizenet', $usd + array( 'ref' => $ref ) );
$open = array( 'POST', 'getUnsettledTransactionListRequest', $fine + array( 'transactions' => array( array( 'transId' => '6000', 'transactionStatus' => 'declined', 'invoiceNumber' => $ref ), array( 'transId' => '6001', 'transactionStatus' => 'capturedPendingSettlement', 'invoiceNumber' => $ref ) ) ) );
$answers( $open, array( 'POST', 'getTransactionDetailsRequest', $deal( 'capturedPendingSettlement' ) ) );
$got = $ask( $mine );
liberonda_forms_eq( array( 'paid', 1990, 'USD', '6001' ), array( $got['state'], $got['amount'], $got['currency'], $got['charge'] ), 'authorizenet: found by its invoice number, the one that paid' );
$answers( $open, array( 'POST', 'getTransactionDetailsRequest', $deal( 'settledSuccessfully', 1 ) ) );
liberonda_forms_eq( 100, $ask( $mine )['amount'], 'authorizenet: another amount is told as it is' );
$answers( $open, array( 'POST', 'getTransactionDetailsRequest', $deal( 'declined' ) ) );
liberonda_forms_eq( 'failed', $ask( $mine )['state'], 'authorizenet: refused' );
$answers( array( 'POST', 'List', $fine ) );
liberonda_forms_eq( 'waiting', $ask( $mine )['state'], 'authorizenet: nobody has paid yet' );
$body = '{"eventType":"net.authorize.payment.authcapture.created","payload":{"entityName":"transaction","id":"6001"}}';
$sign = 'sha512=' . strtoupper( hash_hmac( 'sha512', $body, 'ABCDEF0123456789' ) );
$answers( array( 'POST', 'getTransactionDetailsRequest', $deal( 'capturedPendingSettlement' ) ) );
liberonda_forms_eq( array( 'ref' => $ref, 'start' => substr( $uid, 0, 16 ) ), $event( 'authorizenet', $body, array( 'x-anet-signature' => $sign ) ), 'authorizenet: notice' );
$wrong( $event( 'authorizenet', $body . ' ', array( 'x-anet-signature' => $sign ) ), 'liberonda_forms_pay_forged', 'authorizenet: wrong signature' );
delete_transient( 'liberonda_forms_anet_' . md5( 'login1' . $ref ) );
$done = array( 'charge' => '6001', 'state' => 'paid' ) + $mine;
$wrong( $back( $done ), '', 'authorizenet: no part is given back before it is settled' );
$void = array( 'POST', 'createTransactionRequest', $fine + array( 'transactionResponse' => array( 'responseCode' => '1', 'transId' => '6002' ) ) );
$answers( $void, array( 'POST', 'getTransactionDetailsRequest', $deal( 'capturedPendingSettlement' ) ) );
liberonda_forms_eq( array( 'ref' => '6002' ), $back( $done, 1990 ), 'authorizenet: the whole is taken back' );
liberonda_forms_ok( false !== strpos( $last()['body'], 'voidTransaction' ), 'authorizenet: as a void' );
$answers( $void, array( 'POST', 'getTransactionDetailsRequest', $deal( 'settledSuccessfully' ) ) );
liberonda_forms_eq( array( 'ref' => '6002' ), $back( $done ), 'authorizenet: refund' );
liberonda_forms_eq( '1111', $last()['json']['createTransactionRequest']['transactionRequest']['payment']['creditCard']['cardNumber'], 'authorizenet: to the same card' );

/* Razorpay. */

$keys( 'razorpay', array( 'mode' => 'test', 'test_client' => 'rzp_live_1', 'test_secret' => 'razor-secret', 'test_hook' => 'razor-hook' ) );
$wrong( $test( 'razorpay' ), '', 'razorpay: a live key is no key for tests' );
$keys( 'razorpay', array( 'mode' => 'test', 'test_client' => 'rzp_test_1', 'test_secret' => 'razor-secret', 'test_hook' => 'razor-hook' ) );
$answers( array( 'GET', '/v1/payments?count=1', array( 'items' => array() ) ) );
liberonda_forms_ok( is_string( $test( 'razorpay' ) ), 'razorpay: the keys work' );
$inr = array( 'currency' => 'INR' );
liberonda_forms_ok( ! Gateways::get( 'razorpay' )->takes( 99, 'INR' ), 'razorpay: a rupee at least' );
$answers( array( 'POST', '/payment_links', array( 'id' => 'plink_1', 'short_url' => 'https://rzp.io/i/1' ) ) );
liberonda_forms_eq( array( 'ref' => 'plink_1', 'url' => 'https://rzp.io/i/1' ), $start( $row( 'razorpay', $inr ), $order( 'razorpay' ) ), 'razorpay: start' );
liberonda_forms_eq( array( 1990, false ), array( $last()['json']['amount'], $last()['json']['notify']['email'] ), 'razorpay: amount, and no message to the person' );
$mine = $row( 'razorpay', $inr + array( 'ref' => 'plink_1', 'charge' => 'pay_1' ) );
$link = array( 'id' => 'plink_1', 'status' => 'paid', 'amount_paid' => 1990, 'currency' => 'INR', 'notes' => array( 'uid' => $uid ), 'payments' => array( array( 'payment_id' => 'pay_1', 'status' => 'captured', 'method' => 'upi' ) ) );
$answers( array( 'GET', '/payment_links/plink_1', $link ), array( 'GET', '/payments/pay_1', array( 'amount_refunded' => 500 ) ) );
$got = $ask( $mine );
liberonda_forms_eq( array( 'paid', 1990, 'pay_1', 500, 'upi' ), array( $got['state'], $got['amount'], $got['charge'], $got['refunded'], $got['method'] ), 'razorpay: paid, part of it given back' );
$answers( array( 'GET', '/payment_links/', array( 'amount_paid' => 100 ) + $link ) );
liberonda_forms_eq( 100, $ask( $mine )['amount'], 'razorpay: another amount is told as it is' );
$answers( array( 'GET', '/payment_links/', array( 'status' => 'cancelled' ) + $link ) );
liberonda_forms_eq( 'expired', $ask( $mine )['state'], 'razorpay: the link was closed' );
$body = wp_json_encode( array( 'event' => 'payment_link.paid', 'payload' => array( 'payment_link' => array( 'entity' => $link ) ) ) );
$sign = hash_hmac( 'sha256', $body, 'razor-hook' );
liberonda_forms_eq( array( 'uid' => $uid, 'ref' => 'plink_1' ), $event( 'razorpay', $body, array( 'x-razorpay-signature' => $sign ) ), 'razorpay: notice' );
$wrong( $event( 'razorpay', $body . ' ', array( 'x-razorpay-signature' => $sign ) ), 'liberonda_forms_pay_forged', 'razorpay: wrong signature' );
$answers( array( 'POST', '/payments/pay_1/refund', array( 'id' => 'rfnd_1', 'status' => 'processed' ) ) );
liberonda_forms_eq( array( 'ref' => 'rfnd_1' ), $back( $mine ), 'razorpay: refund' );
$answers( array( 'POST', '/plans', array( 'id' => 'plan_1' ) ), array( 'POST', '/subscriptions', array( 'id' => 'sub_1', 'short_url' => 'https://rzp.io/i/2' ) ) );
$got = $start( $row( 'razorpay', $inr ), $order( 'razorpay', array( 'repeat' => $month ) ) );
liberonda_forms_eq( array( 'sub_1', 360 ), array( $got['ref'], $last()['json']['total_count'] ), 'razorpay: a subscription without an end' );
$answers(
	array( 'GET', '/subscriptions/sub_1', array( 'id' => 'sub_1', 'status' => 'active', 'notes' => array( 'uid' => $uid ) ) ),
	array( 'GET', '/invoices?', array( 'items' => array( array( 'id' => 'inv_2', 'payment_id' => 'pay_3', 'status' => 'paid', 'amount_paid' => 1990, 'currency' => 'INR', 'paid_at' => 200 ), array( 'id' => 'inv_1', 'payment_id' => 'pay_2', 'status' => 'paid', 'amount_paid' => 1990, 'currency' => 'INR', 'paid_at' => 100 ) ) ) )
);
$got = $ask( $row( 'razorpay', $inr + array( 'ref' => 'sub_1' ) ) );
liberonda_forms_eq( array( 'paid', 'sub_1', 'pay_2', 'sub_1' ), array( $got['state'], $got['ref'], $got['charge'], $got['subscription'] ), 'razorpay: first payment of a subscription' );

/* PagBank. */

$keys( 'pagbank', array( 'mode' => 'test', 'test_secret' => 'pag-token-123' ) );
$brl = array( 'currency' => 'BRL' );
$answers( array( 'GET', '/checkouts/', '{}', 401 ) );
$wrong( $test( 'pagbank' ), 'liberonda_forms_service_refused', 'pagbank: a wrong token is told' );
$answers( array( 'POST', '/checkouts', array( 'id' => 'CHEC_1', 'links' => array( array( 'rel' => 'SELF', 'href' => 'https://x.test' ), array( 'rel' => 'PAY', 'href' => 'https://pagamento.pagbank.com.br/1' ) ) ), 201 ) );
$got = $start( $row( 'pagbank', $brl ), $order( 'pagbank' ) );
liberonda_forms_eq( 'https://pagamento.pagbank.com.br/1', $got['url'], 'pagbank: start' );
liberonda_forms_eq( 1990, $last()['json']['items'][0]['unit_amount'], 'pagbank: amount' );
$wrong( $start( $row( 'pagbank', $brl ), $order( 'pagbank', array( 'hook' => 'https://shop.example.org/' . str_repeat( 'a', 100 ) ) ) ), '', 'pagbank: an address that is too long is told' );
$ref    = $got['ref'];
$mine   = $row( 'pagbank', $brl + array( 'ref' => $ref ) );
liberonda_forms_eq( null, $ask( $mine ), 'pagbank: cannot be asked before its notice' );
$charge = array( 'id' => 'CHAR_1', 'status' => 'PAID', 'amount' => array( 'value' => 1990, 'currency' => 'BRL', 'summary' => array( 'paid' => 1990, 'refunded' => 0 ) ), 'payment_method' => array( 'type' => 'PIX' ) );
$body   = wp_json_encode( array( 'id' => 'ORDE_1', 'reference_id' => $ref, 'charges' => array( array( 'id' => 'CHAR_0', 'status' => 'DECLINED' ), $charge ) ) );
$sign   = hash( 'sha256', 'pag-token-123-' . $body );
$got    = $event( 'pagbank', $body, array( 'x-authenticity-token' => $sign ) );
liberonda_forms_eq( array( $ref, 'CHAR_1', 'paid', 1990, 'BRL' ), array( $got['ref'], $got['charge'], $got['found']['state'], $got['found']['amount'], $got['found']['currency'] ), 'pagbank: the notice says what was paid' );
$wrong( $event( 'pagbank', $body . ' ', array( 'x-authenticity-token' => $sign ) ), 'liberonda_forms_pay_forged', 'pagbank: wrong signature' );
$mine['charge'] = 'CHAR_1';
$answers( array( 'GET', '/charges/CHAR_1', array( 'status' => 'CANCELED', 'amount' => array( 'value' => 1990, 'currency' => 'BRL', 'summary' => array( 'refunded' => 1990 ) ) ) + $charge ) );
liberonda_forms_eq( array( 'paid', 1990 ), array( $ask( $mine )['state'], $ask( $mine )['refunded'] ), 'pagbank: given back whole' );
$answers( array( 'GET', '/charges/', array( 'status' => 'DECLINED' ) + $charge ) );
liberonda_forms_eq( 'failed', $ask( $mine )['state'], 'pagbank: refused' );
$answers( array( 'GET', '/charges/', array( 'amount' => array( 'value' => 5, 'currency' => 'BRL' ) ) + $charge ) );
liberonda_forms_eq( 5, $ask( $mine )['amount'], 'pagbank: another amount is told as it is' );
$answers( array( 'POST', '/charges/CHAR_1/cancel', $charge, 201 ) );
liberonda_forms_eq( array( 'ref' => 'CHAR_1' ), $back( $mine ), 'pagbank: refund' );

/* PayFast. */

$keys( 'payfast', array( 'mode' => 'test', 'test_merchant' => '10000100', 'test_secret' => 'merchantkey1', 'test_phrase' => 'a phrase' ) );
$zar = array( 'currency' => 'ZAR' );
$answers( array( 'GET', '/ping', '{}', 401 ) );
$wrong( $test( 'payfast' ), 'liberonda_forms_service_refused', 'payfast: wrong keys are told' );
$answers( array( 'GET', '/ping', '"API V1"' ) );
liberonda_forms_ok( is_string( $test( 'payfast' ) ), 'payfast: the keys work' );
liberonda_forms_ok( ! Gateways::get( 'payfast' )->takes( 499, 'ZAR', $month ) && Gateways::get( 'payfast' )->takes( 500, 'ZAR', $month ), 'payfast: five rand at least for a subscription' );
$answers();
$got    = $start( $row( 'payfast', $zar ), $order( 'payfast', array( 'repeat' => $month ) ) );
$fields = $got['form']['fields'];
liberonda_forms_eq( 'https://sandbox.payfast.co.za/eng/process', $got['form']['action'], 'payfast: start with a form' );
liberonda_forms_eq( array( '19.90', '1', '3', '0' ), array( $fields['amount'], $fields['subscription_type'], $fields['frequency'], $fields['cycles'] ), 'payfast: amount and rhythm' );
$text = '';
foreach ( $fields as $name => $value ) {
	$text .= 'signature' === $name ? '' : $name . '=' . urlencode( $value ) . '&';
}
liberonda_forms_eq( md5( $text . 'passphrase=a+phrase' ), $fields['signature'], 'payfast: signature of the form' );
$ref    = $got['ref'];
$notice = static function ( array $more = array() ) use ( $ref, $uid ) {
	$text = http_build_query( $more + array( 'm_payment_id' => $ref, 'pf_payment_id' => '1089250', 'payment_status' => 'COMPLETE', 'item_name' => 'Course & "lunch"', 'item_description' => '', 'amount_gross' => '19.90', 'custom_str1' => $uid, 'merchant_id' => '10000100' ) );
	return $text . '&signature=' . md5( $text . '&passphrase=a+phrase' );
};
$answers( array( 'POST', '/eng/query/validate', 'VALID' ) );
$got = $event( 'payfast', $notice() );
liberonda_forms_eq( array( $ref, '1089250', 'paid', 1990, 'ZAR' ), array( $got['ref'], $got['charge'], $got['found']['state'], $got['found']['amount'], $got['found']['currency'] ), 'payfast: the notice says what was paid' );
liberonda_forms_eq( 100, $event( 'payfast', $notice( array( 'amount_gross' => '1.00' ) ) )['found']['amount'], 'payfast: another amount is told as it is' );
liberonda_forms_eq( 'failed', $event( 'payfast', $notice( array( 'payment_status' => 'CANCELLED' ) ) )['found']['state'], 'payfast: cancelled' );
$wrong( $event( 'payfast', str_replace( '19.90', '99.90', $notice() ) ), 'liberonda_forms_pay_forged', 'payfast: wrong signature' );
$wrong( $event( 'payfast', $notice( array( 'merchant_id' => '10000999' ) ) ), 'liberonda_forms_pay_forged', 'payfast: of another shop' );
$answers( array( 'POST', '/eng/query/validate', 'INVALID' ) );
$wrong( $event( 'payfast', $notice() ), 'liberonda_forms_pay_forged', 'payfast: a notice PayFast does not know' );
$mine = $row( 'payfast', $zar + array( 'ref' => $ref, 'charge' => '1089250' ) );
liberonda_forms_eq( null, $ask( $mine ), 'payfast: cannot be asked' );
$may = array( 'status' => 'REFUNDABLE', 'amount_original' => 1990, 'refund_full' => array( 'method' => 'PAYMENT_SOURCE' ), 'refund_partial' => array( 'method' => 'BANK_PAYOUT' ) );
$yes = array( 'POST', '/refunds/1089250', array( 'data' => array( 'response' => true ) ) );
$answers( array( 'GET', '/refunds/query/1089250', $may ), $yes );
liberonda_forms_eq( array( 'ref' => '' ), $back( $mine, 1990 ), 'payfast: refund' );
$wrong( $back( $mine ), '', 'payfast: a refund to a bank account is told' );

/* Without a provider. */

$keys( 'bank', array( 'holder' => 'Shop <b>Ltd</b>', 'account' => 'IT60X0542811101000000123456', 'bic' => 'BCITITMM', 'reason' => '{title}' ) );
$answers();
liberonda_forms_eq( 'IT60 X054 2811 1010 0000 0123 456', $test( 'bank' ), 'bank: a right IBAN' );
$got = $start( $row( 'bank' ), $order( 'bank' ) );
liberonda_forms_ok( false !== strpos( $got['text'], strtoupper( substr( $uid, 0, 16 ) ) ) && false !== strpos( $got['text'], 'IT60 X054' ), 'bank: account and reference are shown' );
liberonda_forms_ok( false === strpos( $got['text'], '<b>' ), 'bank: no HTML of the settings' );
liberonda_forms_ok( ! Gateways::get( 'bank' )->takes( 1990, 'EUR', $month ), 'bank: no subscriptions' );
$keys( 'bank', array( 'holder' => 'Shop', 'account' => 'IT60X0542811101000000123457' ) );
$wrong( $test( 'bank' ), '', 'bank: a wrong IBAN is told' );
$keys( 'cash', array( 'text' => 'At the entrance' ) );
$got = $start( $row( 'cash' ), $order( 'cash' ) );
liberonda_forms_ok( false !== strpos( $got['text'], 'At the entrance' ), 'cash: where to pay' );
liberonda_forms_eq( null, $ask( $row( 'cash' ) ), 'cash: nobody can be asked' );
$wrong( $back( $row( 'cash' ) ), '', 'cash: the money is given back by hand' );
liberonda_forms_eq( 0, count( $net->asked ), 'bank and cash: no request' );

foreach ( $before as $id => $stored ) {
	foreach ( array( $id, '@' . $id ) as $i => $name ) {
		if ( false === $stored[ $i ] ) {
			delete_option( Integrations::OPTION . $name );
		} else {
			update_option( Integrations::OPTION . $name, $stored[ $i ], false );
		}
	}
}
remove_filter( 'http_request_host_is_external', $allow );
liberonda_forms_done();
