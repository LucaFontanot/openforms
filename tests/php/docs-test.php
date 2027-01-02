<?php
/**
 * The examples of README.md do what they say.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Spam\Email_Domain;
use Liberonda\Forms\Submission;

$readme = file_get_contents( dirname( __DIR__, 2 ) . '/README.md' );
preg_match_all( '/<!-- example: (\w+) -->\s*```php\n(.*?)```/s', $readme, $found );
$examples = array_combine( $found[1], $found[2] );
liberonda_forms_eq( array( 'functions', 'validate', 'entry', 'spam', 'proxy', 'field' ), $found[1], 'examples' );
$run = static function ( $code ) {
	eval( $code ); // phpcs:ignore Squiz.PHP.Eval -- the code is that of our own README.
};

$run( $examples['field'] );
do_action( 'liberonda_forms_register_fields' );
$id = liberonda_forms_make(
	array(
		'title'    => 'Docs',
		'fields'   => array(
			array( 'key' => 'email', 'type' => 'email', 'label' => 'Email' ),
			array( 'key' => 'code', 'type' => 'text', 'label' => 'Code' ),
			array( 'key' => 'message', 'type' => 'textarea', 'label' => 'Message' ),
			array( 'key' => 'plate', 'type' => 'acme_plate', 'label' => 'Plate' ),
		),
		'settings' => array( 'spam' => array( 'enabled' => true ) ),
	),
	true
);

// One line at a time, each as on a page of its own: a field is never printed twice on one page.
$lines = array_values( array_filter( explode( "\n", str_replace( '12', (string) $id, $examples['functions'] ) ) ) );
foreach ( $lines as $i => $line ) {
	Liberonda\Forms\Renderer::reset();
	ob_start();
	$run( $line );
	$html = html_entity_decode( ob_get_clean() );
	liberonda_forms_ok( false !== strpos( $html, 'liberonda_forms[email]' ), "line $i shows the field" );
	if ( ! $i ) {
		liberonda_forms_ok( false !== strpos( $html, 'liberonda_forms[plate]' ), 'a new field type is drawn' );
	}
}

foreach ( array( 'validate', 'entry', 'spam', 'proxy' ) as $name ) {
	$run( $examples[ $name ] );
}

$send = static function ( array $values ) use ( $id ) {
	return Submission::process(
		$id,
		array(
			'liberonda_forms'         => $values,
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => '{"ms":20000,"keys":5}',
		),
		array( 'js' => true )
	);
};
$person = 'docs' . wp_rand() . '@example.com';
$answer = $send( array( 'email' => 'me@example.org' ) );
liberonda_forms_eq( 'Please use your work address.', $answer['errors']['email']['message'], 'validate example' );
liberonda_forms_eq( 'Write a plate like AB123CD.', $send( array( 'email' => $person, 'plate' => 'x' ) )['errors']['plate']['message'], 'field example' );

$answer = $send( array( 'email' => $person, 'code' => 'ab1', 'plate' => 'AB123CD' ) );
liberonda_forms_eq( 'ok', $answer['status'], 'accepted' );
$entry = Entries::get( (int) get_option( 'acme_last_entry' ) );
liberonda_forms_eq( array( 'AB1', $id ), array( $entry ? $entry['data']['code'] : '', $entry ? $entry['form_id'] : 0 ), 'entry examples' );
delete_option( 'acme_last_entry' );

$send( array( 'email' => $person, 'message' => 'Come to our casino tonight' ) );
$last = Entries::query( array( 'form' => $id, 'status' => 'quarantine' ) );
liberonda_forms_eq( 1, $last['total'], 'spam example' );
liberonda_forms_ok( ! get_option( 'acme_last_entry' ), 'no hook for quarantine' );

$_SERVER['REMOTE_ADDR']          = '10.0.0.1';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1, 203.0.113.7';
liberonda_forms_eq( '203.0.113.7', Counter::client_ip(), 'proxy example' );
$_SERVER['REMOTE_ADDR'] = '192.0.2.9';
liberonda_forms_eq( '192.0.2.9', Counter::client_ip(), 'header ignored from others' );

add_filter( 'liberonda_forms_dns_check', '__return_false' );
liberonda_forms_eq( null, Email_Domain::receives_mail( 'docs' . wp_rand() . '.dev' ), 'the line that stops DNS lookups' );

liberonda_forms_done();
