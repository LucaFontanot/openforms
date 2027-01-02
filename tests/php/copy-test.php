<?php
/**
 * The copy for the person who sent the form, and the private link.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Copy;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Receipt;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
$table = $wpdb->prefix . 'liberonda_forms_mail';
$run   = strtolower( wp_generate_password( 6, false ) );

function copy_doc( $copy, $extra = array() ) {
	return array(
		'title'         => 'Copy test',
		'fields'        => array_merge(
			array(
				array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
				array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
				array( 'key' => 'iban', 'type' => 'text', 'label' => 'Account', 'sensitive' => true ),
				array( 'key' => 'score', 'type' => 'hidden', 'label' => 'Internal score' ),
				array( 'key' => 'pass', 'type' => 'password', 'label' => 'Password' ),
			),
			$extra
		),
		'settings'      => array( 'copy' => $copy ),
		'notifications' => array(),
	);
}

function copy_send( $id, $email, array $more = array(), $ip = null, $message = 'Ada' ) {
	return Submission::process(
		$id,
		array(
			'liberonda_forms'         => array( 'name' => $message . ' <ada> & co', 'email' => $email, 'iban' => 'IT60X054', 'score' => 'HIDDEN77', 'pass' => 'hunter2hunter2' ),
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => wp_json_encode( array( 'keys' => 9, 'pointer' => 2, 'ms' => 20000 ) ),
		) + $more,
		array(
			'js' => false,
			'ip' => $ip ? $ip : wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.4',
		)
	);
}

$rows = function ( $id ) use ( $wpdb, $table ) {
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE form_id = %d AND kind = 'copy' ORDER BY id", $table, $id ), ARRAY_A );
};

// Off.
$off = liberonda_forms_make( copy_doc( array( 'mode' => 'off' ) ), true );
$r   = copy_send( $off, "off-$run@example.test", array( 'liberonda_forms_copy' => '1' ) );
liberonda_forms_ok( 'ok' === $r['status'] && '' === $r['copy'] && ! $rows( $off ), 'no copy when the form offers none' );

// Ask.
$ask = liberonda_forms_make( copy_doc( array( 'mode' => 'ask' ) ), true );
$r   = copy_send( $ask, "no-$run@example.test" );
liberonda_forms_ok( '' !== $r['copy'] && ! $rows( $ask ), 'not asked, not sent, but it can be asked' );
$r = copy_send( $ask, "yes-$run@example.test", array( 'liberonda_forms_copy' => '1' ), null, 'Bea' );
$m = $rows( $ask );
liberonda_forms_eq( 1, count( $m ), 'asked: queued' );
liberonda_forms_eq( "yes-$run@example.test", $m ? $m[0]['recipient'] : '', 'to the validated address' );
foreach ( array( 'body_html', 'body_text' ) as $part ) {
	$body = $m ? $m[0][ $part ] : '';
	liberonda_forms_ok( false === strpos( $body, 'HIDDEN77' ) && false === strpos( $body, 'hunter2' ) && false === strpos( $body, 'IT60X054' ), "$part: no hidden value, password or sensitive value" );
}
liberonda_forms_ok( $m && false !== strpos( $m[0]['body_html'], '&lt;ada&gt; &amp; co' ) && false !== strpos( $m[0]['body_text'], 'Bea <ada> & co' ), 'escaped in HTML, literal in text' );
$bad = copy_send( $ask, "a@example.test\r\nBcc: b@example.test", array( 'liberonda_forms_copy' => '1' ) );
liberonda_forms_eq( 'invalid', $bad['status'], 'an address with a line break is refused' );

// Selected fields, always, limits per address and per network.
$always = liberonda_forms_make( copy_doc( array( 'mode' => 'always', 'fields' => array( 'name' ) ) ), true );
$target = "target-$run@example.test";
for ( $i = 0; $i < 5; $i++ ) {
	$r = copy_send( $always, $target, array(), null, "Flood $i" );
}
liberonda_forms_eq( 3, count( $rows( $always ) ), 'three copies an hour to one address' );
liberonda_forms_eq( 'ok', $r['status'], 'the message itself is still accepted' );
liberonda_forms_ok( false === strpos( $rows( $always )[0]['body_text'], 'E-mail' ), 'only the chosen fields' );
$net = liberonda_forms_make( copy_doc( array( 'mode' => 'always' ) ), true );
$ip  = '198.51.' . wp_rand( 1, 250 ) . '.20';
for ( $i = 0; $i < 13; $i++ ) {
	copy_send( $net, "n$i-$run@example.test", array(), $ip, "Net $i" );
}
liberonda_forms_ok( count( $rows( $net ) ) <= 10, 'ten copies an hour from one network (' . count( $rows( $net ) ) . ')' );

// Quarantine holds the copy; release sends it, reject never.
$held  = "held-$run@example.test";
$links = 'http://a.example http://b.example http://c.example buy';
$qa    = liberonda_forms_make( copy_doc( array( 'mode' => 'always' ) ), true );
$r     = copy_send( $qa, $held, array(), null, $links );
liberonda_forms_ok( 'ok' === $r['status'] && '' === $r['copy'], 'quarantine gives the same answer, and no copy is offered when one always goes' );
$m = $rows( $qa );
liberonda_forms_eq( 'held', $m ? $m[0]['status'] : '', 'the copy waits' );
Mailer::run( 100 );
liberonda_forms_eq( 'held', $rows( $qa )[0]['status'], 'and is not sent by the queue' );
$entry = Entries::query( array( 'form' => $qa, 'status' => 'quarantine' ) )['items'][0];
liberonda_forms_ok( Copy::request( $entry, Entries::doc( $entry ), '192.0.2.1' ), 'asking again changes nothing' );
liberonda_forms_eq( 1, count( $rows( $qa ) ), 'still one' );
Entries::release( $entry['id'] );
$m = $rows( $qa );
liberonda_forms_ok( 1 === count( $m ) && 'queued' === $m[0]['status'], 'released: queued once' );
$r     = copy_send( $qa, "rej-$run@example.test", array(), null, $links . ' two' );
$entry = Entries::query( array( 'form' => $qa, 'status' => 'quarantine' ) )['items'][0];
Entries::reject( $entry['id'] );
Mailer::run( 100 );
liberonda_forms_eq( 'held', $rows( $qa )[1]['status'], 'rejected: never sent' );

// Asking again over the API.
$again = "again-$run@example.test";
$r     = copy_send( $ask, $again, array(), null, 'Again' );
list( $code, $data ) = liberonda_forms_rest( 'POST', '/copy', array( 'copy' => $r['copy'] ) );
liberonda_forms_ok( 200 === $code && 'ok' === $data['status'], 'the confirmation token asks for the copy' );
Mailer::run( 100 );
for ( $i = 0; $i < 3; $i++ ) {
	list( $code ) = liberonda_forms_rest( 'POST', '/copy', array( 'copy' => $r['copy'] ) );
	Mailer::run( 100 );
}
liberonda_forms_eq( 429, $code, 'and is limited too' );
list( $code ) = liberonda_forms_rest( 'POST', '/copy', array( 'copy' => substr( $r['copy'], 0, -2 ) . 'zz' ) );
liberonda_forms_eq( 403, $code, 'a changed token is refused' );
list( $code ) = liberonda_forms_rest( 'POST', '/copy', array( 'copy' => array( 'x' ) ) );
liberonda_forms_eq( 403, $code, 'an array too' );

// The private link.
$link = liberonda_forms_make( copy_doc( array( 'mode' => 'always', 'delivery' => 'link', 'days' => 3 ) ), true );
copy_send( $link, "link-$run@example.test", array(), null, 'Linda' );
$m = $rows( $link );
liberonda_forms_ok( $m && preg_match( '~liberonda_forms_receipt=([A-Za-z0-9._\-]+)~', $m[0]['body_text'], $found ), 'the mail holds a link' );
liberonda_forms_ok( $m && false === strpos( $m[0]['body_text'], 'Linda' ) && false === strpos( $m[0]['body_text'], 'IT60X054' ), 'and no answers' );
$token = isset( $found[1] ) ? $found[1] : '';
liberonda_forms_ok( false === strpos( base64_decode( strtr( strtok( $token, '.' ), '-_', '+/' ) ), $run ), 'the address holds no personal data' );
$page = Receipt::page( $token );
liberonda_forms_eq( 200, $page['status'], 'the page opens' );
liberonda_forms_ok( false !== strpos( $page['html'], 'Linda &lt;ada&gt; &amp; co' ) && false !== strpos( $page['html'], 'IT60X054' ), 'with the answers, sensitive ones included' );
liberonda_forms_ok( false === strpos( $page['html'], 'HIDDEN77' ) && false === strpos( $page['html'], 'hunter2' ) && false !== strpos( $page['html'], 'noindex' ), 'without hidden values or password, noindex' );
foreach ( array( substr( $token, 0, -2 ) . 'aa', 'x' . $token, '', str_repeat( 'a', 5000 ), Settings::sign( 'copy', array( 'e' => 1 ), 60 ), Settings::sign( 'receipt', array( 'e' => 1 ), -5 ) ) as $i => $wrong ) {
	liberonda_forms_eq( 404, Receipt::page( $wrong )['status'], "wrong token $i shows nothing" );
}
$curl = curl_init( 'http://wordpress/?liberonda_forms_receipt=' . $token );
curl_setopt_array( $curl, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => array( 'Host: ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT ) ) ) );
$out = curl_exec( $curl );
liberonda_forms_ok( 200 === curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ) && preg_match( '/Cache-Control: no-store/i', $out ) && preg_match( '/Referrer-Policy: no-referrer/i', $out ) && preg_match( '/X-Robots-Tag: noindex/i', $out ), 'the headers of the page' );
$entry = Entries::query( array( 'form' => $link ) )['items'][0];
Entries::set_status( $entry['id'], 'trash' );
liberonda_forms_eq( 404, Receipt::page( $token )['status'], 'a trashed entry shows nothing' );

$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
liberonda_forms_done();
