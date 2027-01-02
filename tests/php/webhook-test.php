<?php
/**
 * The webhook: methods, bodies, headers, signature, addresses that are refused.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Integrations;
use Liberonda\Forms\Services\Feeds;
use Liberonda\Forms\Services\Library;

$webhook = Library::get( 'webhook' );
$stored  = get_option( Integrations::OPTION . 'webhook' );
$net     = (object) array( 'asked' => array(), 'status' => 200, 'body' => 'ok' );
$fake    = static function ( $done, $args, $url ) use ( $net ) {
	$net->asked[] = array( 'url' => $url ) + $args;
	return array( 'response' => array( 'code' => $net->status, 'message' => '' ), 'headers' => array(), 'body' => $net->body, 'cookies' => array(), 'filename' => null );
};
add_filter( 'pre_http_request', $fake, 1, 3 );

Integrations::save_site( $webhook, array( 'signing' => 'sign-me', 'authorization' => 'Bearer abcdef', 'channels' => array( array( 'name' => 'Main', 'url' => 'https://example.org/hook' ) ) ) );
$channel = Integrations::site_values( $webhook )['channels'][0]['id'];

$doc       = Liberonda\Forms\Schema::sanitize(
	array(
		'title'  => 'Hook',
		'fields' => array(
			array( 'id' => 'f1', 'type' => 'text', 'key' => 'name', 'label' => 'Name' ),
			array( 'id' => 'f2', 'type' => 'text', 'key' => 'secret', 'label' => 'Secret', 'sensitive' => true ),
		),
	)
);
$doc['id'] = 9;
$entry     = array( 'id' => 3, 'form_id' => 9, 'status' => 'new', 'lang' => '', 'created_at' => '2026-12-30 10:00:00', 'source_url' => 'https://example.org/contact', 'meta' => array(), 'data' => array( 'name' => 'Anna "A", {"x":1}', 'secret' => 'hidden-answer' ) );
$send      = static function ( array $values, array $more = array() ) use ( $webhook, $entry, $doc, $channel, $net ) {
	$net->asked = array();
	$feed       = Feeds::clean( array( $more + array( 'action' => 'send', 'values' => $values + array( 'channel' => $channel ) ) ), $webhook )[0];
	return Feeds::deliver( $webhook, $entry, $doc, $feed );
};

liberonda_forms_ok( ! is_wp_error( $send( array( 'content' => 'full' ) ) ), 'sent' );
$asked = $net->asked[0];
$body  = json_decode( $asked['body'], true );
liberonda_forms_eq( array( 'https://example.org/hook', 'POST' ), array( $asked['url'], $asked['method'] ), 'to the address, with POST' );
liberonda_forms_eq( array( 'entry.created', 3, 9, 'Anna "A", {"x":1}' ), array( $body['event'], $body['entry']['id'], $body['form']['id'], $body['data']['name'] ), 'everything' );
liberonda_forms_ok( ! isset( $body['data']['secret'] ), 'without what is sensitive' );
liberonda_forms_ok( 1 === preg_match( '/^t=(\d+),v1=([0-9a-f]{64})$/D', $asked['headers']['X-Liberonda-Forms-Signature'], $m ), 'signed' );
liberonda_forms_eq( hash_hmac( 'sha256', $m[1] . '.' . $asked['body'], 'sign-me' ), $m[2], 'with the time and the body' );
liberonda_forms_eq( 'Bearer abcdef', $asked['headers']['Authorization'], 'with the authorisation of the owner' );
liberonda_forms_ok( ! empty( $asked['reject_unsafe_urls'] ), 'private addresses are refused' );

$send( array( 'content' => 'full' ), array( 'sensitive' => true ) );
liberonda_forms_eq( 'hidden-answer', json_decode( $net->asked[0]['body'], true )['data']['secret'], 'sensitive answers only when the owner says so' );

$send( array( 'content' => 'flat' ) );
$body = json_decode( $net->asked[0]['body'], true );
liberonda_forms_eq( array( 'Hook', 'Anna "A", {"x":1}' ), array( $body['form_title'], $body['name'] ), 'one level' );

$send( array( 'content' => 'fields', 'format' => 'form', 'method' => 'PUT' ), array( 'custom' => array( array( 'name' => 'who', 'value' => 'Mrs {field:name}' ) ) ) );
liberonda_forms_eq( array( 'PUT', 'who=Mrs%20Anna%20%22A%22%2C%20%7B%22x%22%3A1%7D' ), array( $net->asked[0]['method'], $net->asked[0]['body'] ), 'chosen values, as form fields' );

$send( array( 'content' => 'fields', 'method' => 'GET' ), array( 'custom' => array( array( 'name' => 'who', 'value' => 'a&b' ) ) ) );
liberonda_forms_eq( 'https://example.org/hook?who=a%26b', $net->asked[0]['url'], 'GET writes them in the address' );

$send( array( 'content' => 'body', 'body' => '{"text":"{field:name}","n":1}' ) );
liberonda_forms_eq( array( 'text' => 'Anna "A", {"x":1}', 'n' => 1 ), json_decode( $net->asked[0]['body'], true ), 'an answer cannot break out of its quotes' );
liberonda_forms_ok( is_wp_error( $send( array( 'content' => 'body', 'body' => '{"text":' ) ) ) && ! $net->asked, 'JSON that is not valid is not sent' );

$send( array( 'content' => 'flat', 'headers' => "X-Source: site\nHost: other.example\nContent-Length: 1" ) );
$headers = array_change_key_case( $net->asked[0]['headers'] );
liberonda_forms_eq( 'site', $headers['x-source'], 'headers of the owner' );
liberonda_forms_ok( ! isset( $headers['host'] ) && ! isset( $headers['content-length'] ), 'but not those that belong to the request' );

$net->status = 503;
$error       = $send( array( 'content' => 'flat' ) );
liberonda_forms_ok( is_wp_error( $error ) && $error->get_error_data()['retry'], 'a server that is down is asked again' );
$net->status = 410;
$error       = $send( array( 'content' => 'flat' ) );
liberonda_forms_ok( is_wp_error( $error ) && ! $error->get_error_data()['retry'], 'one that says no is not' );
$net->status = 200;

// WordPress itself refuses addresses inside a network: here with the real thing, which sends nothing.
remove_filter( 'pre_http_request', $fake, 1 );
foreach ( array( 'http://127.0.0.1/', 'http://10.0.0.1/', 'http://192.168.1.1/admin', 'http://localhost:9999/', 'http://169.254.169.254/latest/meta-data/' ) as $url ) {
	Integrations::save_site( $webhook, array( 'authorization' => 'Bearer abcdef', 'channels' => array( array( 'id' => $channel, 'name' => 'Inside', 'url' => $url ) ) ) );
	$error = $send( array( 'content' => 'flat' ) );
	liberonda_forms_ok( is_wp_error( $error ) && ! $error->get_error_data()['retry'], "refused: $url" );
}

if ( false === $stored ) {
	delete_option( Integrations::OPTION . 'webhook' );
} else {
	update_option( Integrations::OPTION . 'webhook', $stored, false );
}
liberonda_forms_done();
