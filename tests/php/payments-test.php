<?php
/**
 * Payments: the bill is the server's, money is believed only after the provider was asked, and
 * what waits for it is delivered once.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';
require __DIR__ . '/payments-kit.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Form_Check;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Payments\Codes;
use Liberonda\Forms\Payments\Flow;
use Liberonda\Forms\Payments\Page;
use Liberonda\Forms\Payments\Quote;
use Liberonda\Forms\Payments\Store;
use Liberonda\Forms\Payments\Units;
use Liberonda\Forms\Payments\Worker;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;

// An address of its own each time: many messages from one are held back.
$same = $send;
$send = static function ( $id, array $values = array(), $js = true ) use ( $same ) {
	return $same( $id, $values + array( 'email' => strtolower( wp_generate_password( 8, false ) ) . '@lbfpay.test' ), $js );
};

/* Amounts are whole numbers of the smallest unit. */

foreach ( array( array( '19.90', 'EUR', 1990 ), array( '0.1', 'EUR', 10 ), array( '1.005', 'EUR', 101 ), array( '500', 'JPY', 500 ), array( '-3.5', 'EUR', -350 ), array( '1e3', 'EUR', null ), array( '', 'EUR', null ), array( array(), 'EUR', null ) ) as $try ) {
	liberonda_forms_eq( $try[2], Units::of( $try[0], $try[1] ), 'units of ' . wp_json_encode( $try[0] ) );
}
liberonda_forms_eq( '19.90', Units::decimal( 1990, 'EUR' ), 'units as a decimal' );
liberonda_forms_eq( '0.05', Units::decimal( 5, 'EUR' ), 'less than one' );
liberonda_forms_eq( '500', Units::decimal( 500, 'JPY' ), 'a currency without cents' );
liberonda_forms_eq( 23, Units::share( 225, 1000 ), 'half a cent goes up' );

/* The group of the document. */

$doc = static function ( array $pay, array $fields = array() ) {
	return Schema::sanitize( array( 'title' => 'Shop', 'fields' => array_merge( $fields, array( array( 'key' => 'pay', 'type' => 'payment', 'label' => 'Pay' ) ) ), 'settings' => array( 'payment' => $pay + array( 'enabled' => true, 'currency' => 'EUR', 'providers' => array( 'stripe' ) ) ) ) );
};
$one = $doc( array( 'source' => 'nonsense', 'amount' => '-5', 'currency' => 'XXQ', 'providers' => array( 'stripe', 'stripe', 'evil', 7 ), 'choices' => array( '10', '10', 'x', '5,5' ), 'codes' => array( array( 'code' => 'spring 10', 'kind' => 'percent', 'value' => '250' ), array( 'code' => 'SPRING10' ), 'x' ), 'note_message' => '<p>Ok</p><script>alert(1)</script>' ) );
$set = $one['settings']['payment'];
liberonda_forms_eq( array( 'fixed', '', '', array( 'stripe' ), array( '10', '5.5' ) ), array( $set['source'], $set['amount'], $set['currency'], $set['providers'], $set['choices'] ), 'what makes no sense goes' );
liberonda_forms_eq( array( 1, 'SPRING10', '100' ), array( count( $set['codes'] ), $set['codes'][0]['code'], $set['codes'][0]['value'] ), 'one code of each name, 100% at most' );
liberonda_forms_ok( false === strpos( $set['note_message'], '<script' ), 'the note runs nothing' );
liberonda_forms_eq( $one, Schema::sanitize( $one ), 'cleaning twice changes nothing' );
liberonda_forms_eq( false, Schema::sanitize( array( 'title' => 'x' ) )['settings']['payment']['enabled'], 'off in a form nobody touched' );

/* The bill. */

$bill = static function ( array $pay, array $values = array(), array $fields = array() ) use ( $doc ) {
	return Quote::of( $doc( $pay, $fields ), $values, 0, 'en_US' );
};
liberonda_forms_eq( 4900, $bill( array( 'amount' => '49' ), array( 'pay' => array( 'amount' => '0.01' ) ) )['total'], 'a fixed amount does not listen to the browser' );
$q = $bill( array( 'amount' => '100', 'tax' => true, 'tax_rate' => '22' ) );
liberonda_forms_eq( array( 10000, 1803 ), array( $q['total'], $q['tax'] ), 'the tax inside the price' );
$q = $bill( array( 'amount' => '100', 'tax' => true, 'tax_rate' => '22', 'tax_included' => false ) );
liberonda_forms_eq( array( 12200, 2200 ), array( $q['total'], $q['tax'] ), 'the tax on top' );
$codes = array( array( 'code' => 'TEN', 'kind' => 'percent', 'value' => '10', 'minimum' => '50' ), array( 'code' => 'ALL', 'kind' => 'fixed', 'value' => '500' ), array( 'code' => 'OLD', 'kind' => 'percent', 'value' => '5', 'until' => '2020-01-01' ) );
$q     = $bill( array( 'amount' => '100', 'codes' => $codes, 'tax' => true, 'tax_rate' => '10', 'tax_included' => false ), array( 'pay' => array( 'code' => 'ten ' ) ) );
liberonda_forms_eq( array( 1000, 900, 9900, '' ), array( $q['discount'], $q['tax'], $q['total'], $q['problem'] ), 'first the discount, then the tax' );
liberonda_forms_eq( 0, $bill( array( 'amount' => '100', 'codes' => $codes ), array( 'pay' => array( 'code' => 'ALL' ) ) )['total'], 'never less than nothing' );
foreach ( array( 'OLD' => '100', 'NOPE' => '100', 'TEN' => '20' ) as $code => $amount ) {
	$q = $bill( array( 'amount' => $amount, 'codes' => $codes ), array( 'pay' => array( 'code' => $code ) ) );
	liberonda_forms_eq( array( 0, 'code' ), array( $q['discount'], $q['part'] ), "the code $code is refused for $amount" );
}
$gift = array( 'source' => 'choice', 'choices' => array( '10', '25' ), 'min' => '5', 'max' => '500' );
foreach ( array( array( '25', 2500, '' ), array( '7.5', 750, '' ), array( '4', 0, 'amount' ), array( '501', 0, 'amount' ), array( '', 0, 'amount' ), array( '?', 0, 'amount' ) ) as $try ) {
	$q = $bill( $gift, array( 'pay' => array( 'amount' => $try[0] ) ) );
	liberonda_forms_eq( array( $try[1], $try[2] ), array( $q['total'], $q['part'] ), "a gift of {$try[0]}" );
}
liberonda_forms_eq( 'amount', $bill( array( 'other' => false ) + $gift, array( 'pay' => array( 'amount' => '11' ) ) )['part'], 'only the amounts of the list' );
$shop = array( array( 'key' => 'mug', 'type' => 'product', 'label' => 'Mug', 'price' => '12.50', 'currency' => 'EUR', 'sold' => 'many' ) );
$q    = $bill( array( 'source' => 'total', 'currency' => 'USD' ), array( 'mug' => '3' ), $shop );
liberonda_forms_eq( array( 3750, 'EUR', 1 ), array( $q['total'], $q['currency'], count( $q['lines'] ) ), 'products, in their own currency' );

/* Sending a form: saved first, then led to the payment. */

$id                    = $form( array() );
list( $out, $entry, $pay ) = $send( $id, array( 'pay' => array( 'provider' => 'stripe', 'amount' => '0.01' ) ) );
liberonda_forms_eq( array( 'new', 'waiting', 4900, 'EUR', 'stripe', 1 ), array( $entry['status'], $pay['state'], $pay['amount'], $pay['currency'], $pay['provider'], $pay['held'] ), 'saved, and waiting for 49 euro' );
liberonda_forms_eq( array( 'redirect', Page::url( $pay, 'go' ) ), array( $out['confirmation']['type'], $out['confirmation']['url'] ), 'the answer leads to the page of the payment' );
liberonda_forms_eq( array(), $left( $entry ), 'nothing leaves before the money' );
liberonda_forms_eq( array(), $net->asked, 'and no provider was asked yet' );
liberonda_forms_ok( null === Store::find( substr( $pay['uid'], 0, 16 ) ) && null === Store::find( "' OR 1=1" ), 'the reference does not open the page' );

/* To the provider. */

$go = Flow::begin( $pay, 'stripe' );
$cs = $net->last;
liberonda_forms_eq( 'https://checkout.stripe.com/c/pay/' . $cs, $go['url'], 'the page of Stripe' );
liberonda_forms_eq( array( '4900', 'eur', $pay['uid'] ), array( (string) $net->body['line_items'][0]['price_data']['unit_amount'], $net->body['line_items'][0]['price_data']['currency'], $net->body['metadata']['uid'] ), 'the amount is the one written down' );
liberonda_forms_ok( isset( $net->head['idempotency-key'] ), 'the request can be repeated' );
$asked = count( $net->asked );
liberonda_forms_eq( $go['url'], Flow::begin( $pay, 'stripe' )['url'], 'pressing twice opens the same page' );
liberonda_forms_eq( $asked, count( $net->asked ), 'without asking again' );
liberonda_forms_eq( 'waiting', Flow::look( $pay )['state'], 'open is not paid' );
liberonda_forms_eq( array(), $left( $entry ), 'still nothing' );

/* Notices. */

$pays( $cs );
$about = array( 'id' => $cs, 'metadata' => array( 'uid' => $pay['uid'] ) );
liberonda_forms_eq( 401, $hook( 'checkout.session.completed', $about, 'whsec_wrong' ), 'a forged notice' );
liberonda_forms_eq( 401, $hook( 'checkout.session.completed', $about, 'whsec_test', 900 ), 'an old notice sent again' );
liberonda_forms_eq( 'waiting', Store::get( $pay['id'] )['state'], 'change nothing' );
$net->down = true;
liberonda_forms_eq( 503, $hook( 'checkout.session.completed', $about ), 'while the provider is down it has to be sent again' );
$net->down = false;
$heard     = array();
add_action( 'liberonda_forms_payment_paid', static function ( $payment ) use ( &$heard ) {
	$heard[] = $payment['id'];
} );
liberonda_forms_eq( 200, $hook( 'checkout.session.completed', $about ), 'a good notice' );
$now = Store::get( $pay['id'] );
liberonda_forms_eq( array( 'paid', 2, 'pi_' . $cs, 'card' ), array( $now['state'], $now['held'], $now['charge'], $now['details']['method'] ), 'paid and handed over' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'now the e-mails leave' );
$hook( 'checkout.session.completed', $about );
Flow::look( $now );
Worker::run();
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'once, however often it is told' );
liberonda_forms_eq( array( $pay['id'] ), $heard, 'other plugins hear it once' );
liberonda_forms_eq( 200, $hook( 'checkout.session.completed', array( 'id' => 'cs_test_unknown', 'metadata' => array( 'uid' => str_repeat( 'a', 24 ) ) ) ), 'a payment of another site is none of ours' );
liberonda_forms_ok( is_wp_error( Flow::begin( $now, 'stripe' ) ), 'nobody is led to pay again' );

$ctx = array( 'doc' => Entries::doc( $entry ), 'entry' => $entry, 'lang' => 'en_US' );
liberonda_forms_ok( false !== strpos( Merge_Tags::text( '{payment:amount} {payment:status} {payment:reference}', $ctx ), substr( $pay['uid'], 0, 16 ) ), 'the tags of the payment' );
liberonda_forms_ok( false !== strpos( Merge_Tags::text( '{payment:link}', $ctx ), $pay['uid'] ), 'and its address' );

/* Money that is not what was asked for. */

foreach ( array( 'amount' => array( 'amount_total' => 100 ), 'currency' => array( 'currency' => 'jpy' ), 'payment' => array( 'metadata' => array( 'uid' => str_repeat( 'b', 24 ) ) ) ) as $what => $wrong ) {
	list( , $entry, $pay ) = $send( $id );
	Flow::begin( $pay, 'stripe' );
	$pays( $net->last, $wrong );
	$seen = Flow::look( $pay );
	liberonda_forms_eq( array( 'review', 1, array() ), array( $seen['state'], $seen['held'], $left( $entry ) ), "another $what: stopped, nothing delivered" );
}

/* Paid twice, in two tabs. */

list( , $entry, $pay ) = $send( $id );
Flow::begin( $pay, 'stripe' );
$first = $net->last;
$wpdb->query( $wpdb->prepare( 'UPDATE %i SET details = REPLACE(details, %s, %s) WHERE id = %d', Store::table(), '"at":' . Store::get( $pay['id'] )['details']['attempts'][0]['at'], '"at":1000', $pay['id'] ) ); // phpcs:ignore
Flow::begin( Store::get( $pay['id'] ), 'stripe' );
$second = $net->last;
liberonda_forms_ok( $first !== $second, 'an old page is not used again' );
$pays( $first );
$pays( $second );
$hook( 'checkout.session.completed', array( 'id' => $first, 'metadata' => array( 'uid' => $pay['uid'] ) ) );
$hook( 'checkout.session.completed', array( 'id' => $second, 'metadata' => array( 'uid' => $pay['uid'] ) ) );
$hook( 'checkout.session.completed', array( 'id' => $second, 'metadata' => array( 'uid' => $pay['uid'] ) ) );
$more = Store::children( $pay['id'] );
liberonda_forms_eq( array( 'paid', 1, 'double' ), array( Store::get( $pay['id'] )['state'], count( $more ), $more ? $more[0]['kind'] : '' ), 'the second charge has a row of its own, once' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'and delivers nothing more' );

/* Only to an https address. */

list( , , $pay ) = $send( $id );
foreach ( array( 'http://evil.test/', 'javascript:alert(1)//', '//evil.test/' ) as $bad ) {
	$net->url = $bad;
	liberonda_forms_ok( is_wp_error( Flow::begin( Store::get( $pay['id'] ), 'stripe' ) ), "nobody is sent to $bad" );
}
$net->url = 'https://checkout.stripe.com/c/pay/';

/* Nothing to pay. */

$free                  = $form( array( 'codes' => array( array( 'code' => 'FREE', 'kind' => 'percent', 'value' => '100', 'limit' => 1 ) ) ) );
list( $out, $entry, $pay ) = $send( $free, array( 'pay' => array( 'code' => 'free' ) ) );
liberonda_forms_eq( array( 'paid', 'free', 0, 'message' ), array( $pay['state'], $pay['provider'], $pay['amount'], $out['confirmation']['type'] ), 'a code for everything skips the payment' );
liberonda_forms_eq( array( 'n0000a1' ), $left( $entry ), 'and the e-mails leave at once' );
list( $out, $again ) = $send( $free, array( 'pay' => array( 'code' => 'FREE' ) ) );
liberonda_forms_ok( $again['id'] === $entry['id'] && ! empty( $out['errors'] ), 'a code for one person is used up' );
$maybe = $form( array( 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'name', 'op' => 'is', 'value' => 'Payer' ) ) ) ) );
list( $out, $entry, $pay ) = $send( $maybe );
liberonda_forms_eq( array( null, 'message', array( 'n0000a1' ) ), array( $pay, $out['confirmation']['type'], $left( $entry ) ), 'only who meets the condition pays' );
liberonda_forms_ok( null !== $send( $maybe, array( 'name' => 'Payer' ) )[2], 'and this one does' );

/* Quarantine gives nothing away. */

$spam                  = $form( array(), array(), array( array( 'key' => 'text', 'type' => 'textarea', 'label' => 'Text' ) ) );
list( $out, $entry, $pay ) = $send( $spam, array( 'text' => 'x http://a.com/1 http://b.com/2 http://c.com/3' ), false );
liberonda_forms_eq( array( 'quarantine', 'redirect' ), array( $entry['status'], $out['confirmation']['type'] ), 'a message held back gets the same answer' );
Flow::begin( $pay, 'stripe' );
$pays( $net->last );
Flow::look( $pay );
liberonda_forms_eq( array( 'paid', array() ), array( Store::get( $pay['id'] )['state'], $left( $entry ) ), 'its money arrives, its e-mails wait' );
Entries::release( $entry['id'] );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'until it is released' );

/* The time is over, then the money comes after all. */

$late                  = $form( array( 'unpaid' => 'trash', 'remind' => 1 ) );
list( , $entry, $pay ) = $send( $late );
Flow::begin( $pay, 'stripe' );
$wpdb->update( Store::table(), array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $pay['id'] ) );
Worker::run();
liberonda_forms_eq( array( 'expired', 'trash' ), array( Store::get( $pay['id'] )['state'], Entries::get( $entry['id'] )['status'] ), 'not paid in time' );
$pays( $net->last );
$hook( 'checkout.session.completed', array( 'id' => $net->last, 'metadata' => array( 'uid' => $pay['uid'] ) ) );
liberonda_forms_eq( array( 'paid', 'new' ), array( Store::get( $pay['id'] )['state'], Entries::get( $entry['id'] )['status'] ), 'late money brings the entry back' );
liberonda_forms_eq( array( 'n0000a1', 'n0000c1' ), $left( $entry ), 'and delivers it' );

/* Without waiting for the money. */

$eager           = $form( array( 'hold' => false ) );
list( , $entry ) = $send( $eager );
liberonda_forms_eq( array( 'n0000a1' ), $left( $entry ), 'a form that does not wait sends its e-mails at once' );

/* The address that checks a code. */

$shop = $form( array( 'codes' => array( array( 'code' => 'TEN', 'kind' => 'percent', 'value' => '10' ), array( 'code' => 'HIDDEN', 'kind' => 'fixed', 'value' => '1' ) ) ) );
list( $status, $said ) = liberonda_forms_rest( 'POST', '/pay/code', array( 'form' => $shop, 'code' => 'ten' ) );
liberonda_forms_eq( array( 200, true, 'TEN' ), array( $status, $said['ok'], $said['code'] ), 'a code is found' );
list( , $said ) = liberonda_forms_rest( 'POST', '/pay/code', array( 'form' => $shop, 'code' => 'nope' ) );
liberonda_forms_ok( ! $said['ok'] && false === strpos( wp_json_encode( $said ), 'HIDDEN' ), 'a wrong one says nothing of the others' );
$html = Renderer::form( $shop );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-bill' ) && false === strpos( $html, 'HIDDEN' ), 'the page shows the bill, not the codes' );
liberonda_forms_ok( false === strpos( $html, 'sk_test' ) && false === strpos( $html, 'whsec' ), 'nor any key' );
$off = liberonda_forms_make( array( 'title' => 'lbfpay off', 'fields' => array( array( 'key' => 'pay', 'type' => 'payment', 'label' => 'Payment' ) ) ), true );
liberonda_forms_ok( false === strpos( Renderer::form( $off ), 'data-lbf-field="pay"' ), 'with payments off visitors see nothing of them' );

/* What the editor warns about. */

$codes = static function ( array $pay, $field = true ) use ( $doc ) {
	$made = $doc( $pay );
	if ( ! $field ) {
		$made['fields'] = array();
	}
	return array_values( array_filter( array_column( Form_Check::issues( $made ), 'code' ), static function ( $code ) {
		return 0 === strpos( $code, 'payment_' );
	} ) );
};
liberonda_forms_ok( in_array( 'payment_amount', $codes( array() ), true ), 'no amount' );
liberonda_forms_ok( in_array( 'payment_ways', $codes( array( 'amount' => '5', 'providers' => array() ) ), true ), 'no way to pay' );
liberonda_forms_ok( in_array( 'payment_test', $codes( array( 'amount' => '5' ) ), true ), 'only tests' );
liberonda_forms_ok( in_array( 'payment_field', $codes( array( 'amount' => '5' ), false ), true ), 'no bill in the form' );
liberonda_forms_ok( in_array( 'payment_keys', $codes( array( 'amount' => '5', 'providers' => array( 'paypal' ) ) ), true ), 'not connected' );

$clean();
liberonda_forms_done();
