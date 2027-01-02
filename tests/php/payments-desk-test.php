<?php
/**
 * Payments in the panel: lists, refunds, what is marked by hand, subscriptions, files and privacy.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';
require __DIR__ . '/payments-kit.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Payments\Export;
use Liberonda\Forms\Payments\Flow;
use Liberonda\Forms\Payments\Store;
use Liberonda\Forms\Payments\Tags;
use Liberonda\Forms\Payments\Worker;

$at   = static function ( array $pay, $what = '' ) {
	return '/admin/payments/' . $pay['id'] . ( $what ? '/' . $what : '' );
};
$paid = static function ( $form, array $values = array() ) use ( $send, $pays, $net ) {
	list( , $entry, $pay ) = $send( $form, $values );
	Flow::begin( $pay, 'stripe' );
	$pays( $net->last );
	return array( $entry, Flow::look( $pay ) );
};

$id                = $form( array() );
list( $entry, $pay ) = $paid( $id );
liberonda_forms_eq( 'paid', $pay['state'], 'a payment to work with' );

/* Money back. */

list( $status, $seen ) = liberonda_forms_rest( 'GET', $at( $pay ) );
liberonda_forms_eq( array( 200, true, '49.00', 0 ), array( $status, $seen['can']['refund'], $seen['left'], $seen['units'] ), 'what can be given back' );
liberonda_forms_ok( false === strpos( wp_json_encode( $seen ), 'sk_test' ), 'no key in the panel' );
list( $status, $seen ) = liberonda_forms_rest( 'POST', $at( $pay, 'refund' ), array( 'amount' => '9,50', 'before' => 0 ) );
liberonda_forms_eq( array( 200, 'partly', '39.50', 950 ), array( $status, $seen['state'], $seen['left'], $seen['units'] ), 'a part of it' );
liberonda_forms_eq( array( '950', 'pi_' . $net->last ), array( (string) $net->body['amount'], $net->body['payment_intent'] ), 'asked of Stripe in cents' );
$key   = $net->head['idempotency-key'];
$asked = count( $net->asked );
list( $status ) = liberonda_forms_rest( 'POST', $at( $pay, 'refund' ), array( 'amount' => '9.50', 'before' => 0 ) );
liberonda_forms_eq( array( 409, $asked ), array( $status, count( $net->asked ) ), 'a second click gives nothing back' );
foreach ( array( '39.51', '0', '-1', 'x', '' ) as $bad ) {
	liberonda_forms_eq( 400, liberonda_forms_rest( 'POST', $at( $pay, 'refund' ), array( 'amount' => $bad, 'before' => 950 ) )[0], "not $bad" );
}
list( $status, $seen ) = liberonda_forms_rest( 'POST', $at( $pay, 'refund' ), array( 'amount' => '39.50', 'before' => 950 ) );
liberonda_forms_eq( array( 200, 'refunded', false ), array( $status, $seen['state'], $seen['can']['refund'] ), 'the rest' );
liberonda_forms_ok( $key !== $net->head['idempotency-key'], 'two refunds have two names' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1', 'n0000e1', 'n0000e1' ), $left( $entry ), 'an e-mail for each' );

// Given back in the dashboard of Stripe.
list( $entry, $pay )                     = $paid( $id );
$net->refunded[ 'pi_' . $net->last ] = 1000;
$hook( 'charge.refunded', array( 'payment_intent' => 'pi_' . $net->last ) );
$now = Store::get( $pay['id'] );
liberonda_forms_eq( array( 'partly', 1000 ), array( $now['state'], $now['refunded'] ), 'what Stripe gave back is written down' );

/* Who may. */

$reader = wp_insert_user( array( 'user_login' => 'lbfpay' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $reader );
liberonda_forms_eq( 403, liberonda_forms_rest( 'GET', '/admin/payments' )[0], 'a visitor of the panel sees no payments' );
( new WP_User( $reader ) )->add_cap( 'liberonda_forms_read_entries' );
wp_set_current_user( 0 );
wp_set_current_user( $reader );
liberonda_forms_eq( 200, liberonda_forms_rest( 'GET', '/admin/payments' )[0], 'who reads entries does' );
foreach ( array( 'refund', 'paid', 'cancel' ) as $what ) {
	liberonda_forms_eq( 403, liberonda_forms_rest( 'POST', $at( $pay, $what ), array( 'amount' => '1', 'before' => 1000 ) )[0], "but cannot: $what" );
}
liberonda_forms_eq( false, liberonda_forms_rest( 'GET', $at( $pay ) )[1]['can']['refund'], 'and sees no button for it' );
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $reader );

/* Money that arrives in another way. */

$slow                  = $form( array( 'providers' => array( 'bank', 'stripe' ), 'bank_days' => 10 ) );
list( , $entry, $pay ) = $send( $slow, array( 'pay' => array( 'provider' => 'bank' ) ) );
$go                    = Flow::begin( $pay, 'bank' );
liberonda_forms_ok( ! empty( $go['offline'] ) && strtotime( $go['row']['expires_at'] . ' UTC' ) > time() + 9 * DAY_IN_SECONDS, 'a bank transfer has its own time' );
liberonda_forms_eq( array( 'n0000b1' ), $left( $entry ), 'the e-mail that says how to pay' );
list( $status, $seen ) = liberonda_forms_rest( 'POST', $at( $pay, 'paid' ) );
liberonda_forms_eq( array( 200, 'paid' ), array( $status, $seen['state'] ), 'the owner saw the money' );
liberonda_forms_eq( array( 'n0000b1', 'n0000a1', 'n0000c1' ), $left( $entry ), 'and the rest follows' );
liberonda_forms_eq( 409, liberonda_forms_rest( 'POST', $at( $pay, 'paid' ) )[0], 'once' );
list( $status, $seen ) = liberonda_forms_rest( 'POST', $at( $pay, 'refund' ), array( 'amount' => '49', 'before' => 0 ) );
liberonda_forms_ok( 200 !== $status, 'a bank transfer does not go back from here' );
liberonda_forms_eq( 'refunded', liberonda_forms_rest( 'POST', $at( $pay, 'refund' ), array( 'amount' => '49', 'before' => 0, 'manual' => true ) )[1]['state'], 'it is only written down' );

/* Subscriptions. Names of their own: an interrupted run may have left the others. */

$tag                   = wp_generate_password( 8, false );
$club                  = $form( array( 'repeat' => 'always', 'unit' => 'month' ) );
list( , $entry, $pay ) = $send( $club );
liberonda_forms_eq( 'subscription', $pay['kind'], 'a subscription' );
Flow::begin( $pay, 'stripe' );
liberonda_forms_eq( array( 'subscription', 'month' ), array( $net->body['mode'], $net->body['line_items'][0]['price_data']['recurring']['interval'] ), 'every month at Stripe' );
$pays( $net->last, array( 'subscription' => 'sub_' . $tag, 'invoice' => 'in_1' . $tag, 'payment_intent' => null ) );
$now = Flow::look( $pay );
liberonda_forms_eq( array( 'paid', 'sub_' . $tag, 'active' ), array( $now['state'], $now['subscription'], $now['sub_state'] ), 'the first payment' );
$invoice       = static function ( $name, $reason ) use ( $tag ) {
	return array( 'id' => $name, 'status' => 'paid', 'currency' => 'eur', 'amount_paid' => 4900, 'billing_reason' => $reason, 'created' => time(), 'parent' => array( 'subscription_details' => array( 'subscription' => 'sub_' . $tag ) ) );
};
$net->invoices = array( $invoice( 'in_2' . $tag, 'subscription_cycle' ), $invoice( 'in_1' . $tag, 'subscription_create' ) );
foreach ( array( 1, 2 ) as $time ) {
	liberonda_forms_eq( 200, $hook( 'invoice.paid', $net->invoices[0] ), "the notice of a renewal, $time" );
}
$more = Store::children( $pay['id'] );
liberonda_forms_eq( array( 1, 'renewal', 4900 ), array( count( $more ), $more[0]['kind'], $more[0]['amount'] ), 'one renewal, however often it is told' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'a renewal delivers nothing again' );
list( $status, $seen ) = liberonda_forms_rest( 'POST', $at( $pay, 'cancel' ) );
liberonda_forms_eq( array( 200, 'ended', false, 'canceled' ), array( $status, $seen['sub_state'], $seen['can']['cancel'], $net->sub ), 'the subscription is ended' );

/* The list. */

list( $status, $list ) = liberonda_forms_rest( 'GET', '/admin/payments' );
liberonda_forms_eq( 200, $status, 'the list' );
$ask = static function ( array $query ) {
	$request = new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/payments' );
	$request->set_query_params( $query );
	$answer = rest_do_request( $request );
	return array( $answer->get_status(), json_decode( wp_json_encode( $answer->get_data() ), true ) );
};
liberonda_forms_eq( 0, $ask( array( 'form' => $id ) )[1]['total'], 'tests are not mixed with money' );
$found = $ask( array( 'form' => $id, 'mode' => 'test' ) )[1];
liberonda_forms_eq( array( 2, 'EUR', 2 ), array( $found['total'], $found['totals'][0]['currency'], $found['totals'][0]['number'] ), 'the tests, and their totals' );
liberonda_forms_eq( 1, $ask( array( 'form' => $id, 'mode' => 'test', 'state' => 'refunded' ) )[1]['total'], 'by state' );
liberonda_forms_eq( 2, $ask( array( 'form' => $id, 'mode' => 'test', 'search' => 'ann@lbfpay.test' ) )[1]['total'], 'by address' );
foreach ( array( array( 'state' => 'x' ), array( 'from' => '2027-02-30' ), array( 'form' => '1 OR 1=1' ), array( 'mode' => 'real' ) ) as $bad ) {
	liberonda_forms_eq( 400, $ask( $bad )[0], 'a filter nobody understands is an error: ' . wp_json_encode( $bad ) );
}
$entries = Entries::query( array( 'form' => $id, 'payment' => 'refunded' ) );
liberonda_forms_eq( 1, $entries['total'], 'entries by their payment' );

$file = fopen( 'php://memory', 'w+' ); // phpcs:ignore
Export::write( array( 'form' => $id, 'mode' => 'test' ), $file );
rewind( $file );
$text = stream_get_contents( $file );
liberonda_forms_eq( 3, count( array_filter( explode( "\n", trim( $text ) ) ) ), 'a file with a line for each' );
liberonda_forms_ok( false !== strpos( $text, '49.00' ) && false !== strpos( $text, 'ann@lbfpay.test' ), 'with amount and address' );

/* Privacy. */

list( $entry, $pay ) = $paid( $id );
liberonda_forms_eq( 1, count( Tags::personal( $entry['id'] ) ), 'the payment is in the data of a person' );
list( , $other, $never ) = $send( $id );
Entries::delete( $entry['id'] );
Entries::delete( $other['id'] );
$now = Store::get( $pay['id'] );
liberonda_forms_eq( array( 0, 4900, 'paid' ), array( $now['entry_id'], $now['amount'], $now['state'] ), 'the account of the money stays without the person' );
liberonda_forms_ok( false === strpos( wp_json_encode( $now ), 'lbfpay.test' ), 'and without the address' );
liberonda_forms_eq( null, Store::get( $never['id'] ), 'what came to nothing goes' );

/* What was cut short is finished by the next round. */

list( , $entry, $pay ) = $send( $id );
$wpdb->update( Store::table(), array( 'state' => 'paid', 'ref' => '', 'paid_at' => gmdate( 'Y-m-d H:i:s' ), 'updated_at' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ), array( 'id' => $pay['id'] ) );
Worker::run();
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'the delivery that did not happen happens later' );
Worker::run();
liberonda_forms_eq( 2, count( $left( $entry ) ), 'once' );

$clean();
liberonda_forms_done();
