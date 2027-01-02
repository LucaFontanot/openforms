<?php
/**
 * What the suites of payments share: an invented Stripe that remembers, forms that cost something,
 * and people who send them. Nothing here reaches the internet.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Integrations;
use Liberonda\Forms\Payments\Store;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
add_filter( 'liberonda_forms_allow_private_hosts', '__return_true' );
liberonda_forms_isolate( 'lbfpay ' );
wp_using_ext_object_cache( true );
wp_set_current_user( 1 );

$keep = array();
foreach ( array( 'stripe', 'paypal', 'bank' ) as $one ) {
	foreach ( array( $one, '@' . $one ) as $name ) {
		$keep[ $name ] = get_option( Integrations::OPTION . $name );
		delete_option( Integrations::OPTION . $name );
	}
}
register_shutdown_function(
	static function () use ( $keep ) {
		foreach ( $keep as $name => $stored ) {
			if ( false === $stored ) {
				delete_option( Integrations::OPTION . $name );
			} else {
				update_option( Integrations::OPTION . $name, $stored, false );
			}
		}
	}
);
/** Settings of a way to pay as the site stores them: secrets sealed. */
function liberonda_forms_pay_keys( $id, array $values ) {
	$schema = Liberonda\Forms\Integration_Settings::schema( Liberonda\Forms\Services\Library::find( $id ), 'site_settings' );
	update_option( Integrations::OPTION . $id, Liberonda\Forms\Integration_Settings::sealed( $schema, $values ), false );
}
liberonda_forms_pay_keys( 'stripe', array( 'mode' => 'test', 'test_secret' => 'sk_test_abc', 'test_hook' => 'whsec_test' ) );
update_option( Integrations::OPTION . 'bank', array( 'holder' => 'Shop', 'account' => 'IT60X0542811101000000123456' ), false );

// The invented Stripe: sessions by their number, and what was asked of it.
$net = (object) array(
	'asked'    => array(),
	'sessions' => array(),
	'invoices' => array(),
	'sub'      => 'active',
	'down'     => false,
	'url'      => 'https://checkout.stripe.com/c/pay/',
);
add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) use ( $net ) {
		$path         = (string) wp_parse_url( $url, PHP_URL_PATH );
		$net->asked[] = $args['method'] . ' ' . $path;
		$body         = is_array( $args['body'] ) ? $args['body'] : array();
		if ( is_string( $args['body'] ) ) {
			wp_parse_str( $args['body'], $body );
		}
		$net->body = $body;
		$net->head = array_change_key_case( (array) $args['headers'] );
		$status    = 200;
		$name      = basename( $path );
		if ( $net->down ) {
			$status = 500;
			$out    = array( 'error' => array( 'message' => 'down' ) );
		} elseif ( 'POST' === $args['method'] && '/v1/checkout/sessions' === $path ) {
			$id                   = 'cs_test_' . wp_generate_password( 12, false );
			$out                  = array(
				'id'             => $id,
				'url'            => $net->url . $id,
				'status'         => 'open',
				'payment_status' => 'unpaid',
				'currency'       => $body['line_items'][0]['price_data']['currency'],
				'amount_total'   => (int) $body['line_items'][0]['price_data']['unit_amount'],
				'metadata'       => array( 'uid' => $body['metadata']['uid'] ),
			);
			$net->sessions[ $id ] = $out;
			$net->last            = $id;
		} elseif ( isset( $net->sessions[ $name ] ) ) {
			$out = $net->sessions[ $name ];
		} elseif ( 0 === strpos( $path, '/v1/payment_intents/' ) ) {
			$out = array( 'id' => $name, 'status' => 'succeeded', 'latest_charge' => array( 'amount_refunded' => isset( $net->refunded[ $name ] ) ? $net->refunded[ $name ] : 0, 'payment_method_details' => array( 'type' => 'card' ) ) );
		} elseif ( 'POST' === $args['method'] && '/v1/refunds' === $path ) {
			$out = array( 'id' => 're_' . count( $net->asked ), 'status' => 'succeeded' );
		} elseif ( '/v1/invoices' === $path ) {
			$out = array( 'data' => $net->invoices );
		} elseif ( 0 === strpos( $path, '/v1/subscriptions/' ) ) {
			$net->sub = 'DELETE' === $args['method'] ? 'canceled' : $net->sub;
			$out      = array( 'id' => $name, 'status' => $net->sub );
		} else {
			$status = 404;
			$out    = array( 'error' => array( 'message' => 'nothing here' ) );
		}
		return array(
			'response' => array( 'code' => $status, 'message' => '' ),
			'headers'  => array(),
			'body'     => wp_json_encode( $out ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	1,
	3
);

/** Somebody pays a session, in the amount it asks for or in another one. */
$pays = static function ( $id, array $more = array() ) use ( $net ) {
	$net->sessions[ $id ] = $more + array( 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_' . $id ) + $net->sessions[ $id ];
};
/** A notice of Stripe, signed unless it says otherwise. */
$hook = static function ( $type, array $about, $secret = 'whsec_test', $ago = 0 ) {
	$body    = wp_json_encode( array( 'type' => $type, 'data' => array( 'object' => $about ) ) );
	$time    = time() - $ago;
	$request = new WP_REST_Request( 'POST', '/liberonda-forms/v1/pay/hook/stripe' );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_header( 'stripe-signature', "t=$time,v1=" . hash_hmac( 'sha256', "$time.$body", $secret ) );
	$request->set_body( $body );
	return rest_do_request( $request )->get_status();
};
$mail = static function ( $id, $to = 'owner@lbfpay.test' ) {
	return array( 'id' => $id, 'name' => $id, 'to' => array( $to ), 'subject' => $id, 'message' => '{payment:amount} {payment:status}' );
};
/** A published form that costs something. */
$form = static function ( array $pay, array $more = array(), array $fields = array() ) use ( $mail ) {
	$mails = array( $mail( 'n0000a1' ) );
	foreach ( array( 'unpaid' => 'n0000b1', 'paid' => 'n0000c1', 'failed' => 'n0000d1', 'refunded' => 'n0000e1' ) as $event => $id ) {
		$mails[] = array( 'event' => $event ) + $mail( $id );
	}
	$base = array( array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ), array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ) );
	return liberonda_forms_make(
		$more + array(
			'title'         => 'lbfpay ' . wp_generate_password( 6, false ),
			'fields'        => array_merge( $base, $fields, array( array( 'key' => 'pay', 'type' => 'payment', 'label' => 'Payment' ) ) ),
			'notifications' => $mails,
			'settings'      => array( 'payment' => $pay + array( 'enabled' => true, 'source' => 'fixed', 'amount' => '49.00', 'currency' => 'EUR', 'providers' => array( 'stripe' ) ) ),
		),
		true
	);
};
/** Sends a form: { answer, entry, payment }. */
$send = static function ( $id, array $values = array(), $js = true ) use ( $wpdb ) {
	$answer = Submission::process(
		$id,
		array( 'liberonda_forms' => $values + array( 'name' => 'Ann ' . wp_generate_password( 8, false ), 'email' => 'ann@lbfpay.test', 'pay' => array( 'provider' => 'stripe' ) ), 'liberonda_forms_token' => Submission::token( $id ), 'liberonda_forms_signals' => '{"keys":9,"pointer":2,"ms":20000}' ),
		array( 'js' => $js, 'ip' => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.3.4' )
	);
	$entry  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id = %d', $wpdb->prefix . 'liberonda_forms_entries', $id ) ); // phpcs:ignore
	return array( $answer, $entry ? Entries::get( $entry ) : null, $entry ? Store::of_entry( $entry ) : null );
};
/** Names of the e-mails that left for an entry. */
$left = static function ( $entry ) use ( $wpdb ) {
	return $wpdb->get_col( $wpdb->prepare( "SELECT source FROM %i WHERE entry_id = %d AND kind = 'notification' ORDER BY id", $wpdb->prefix . 'liberonda_forms_mail', $entry['id'] ) ); // phpcs:ignore
};
/** Deletes the payments too, which outlive their entries. */
$clean = static function () use ( $wpdb ) {
	foreach ( $GLOBALS['liberonda_forms_test']['forms'] as $id ) {
		$wpdb->delete( Store::table(), array( 'form_id' => $id ) );
	}
};
