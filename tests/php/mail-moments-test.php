<?php
/**
 * E-mails that leave when an entry is accepted or refused, and files of several parts on one e-mail.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\After\Approval;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Mail_Attachments;
use Liberonda\Forms\Mail_Design;
use Liberonda\Forms\Mail_Optin;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Upload_Store;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
liberonda_forms_isolate( 'lbfmoments ' );
wp_using_ext_object_cache( true );
wp_set_current_user( 1 );
$table = $wpdb->prefix . 'liberonda_forms_mail';
$run   = strtolower( wp_generate_password( 6, false ) );
$owner = "owner-$run@lbfmail.test";
$user  = "visitor-$run@lbfmail.test";
$note  = static function ( $id, array $more = array() ) use ( $owner ) {
	return $more + array( 'id' => $id, 'name' => $id, 'to' => array( $owner ), 'subject' => $id, 'message' => 'M' );
};
$form  = static function ( array $notes, array $settings = array(), array $fields = array() ) use ( $run ) {
	$fields = array_merge( array( array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ), array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ) ), $fields );
	return liberonda_forms_make( array( 'title' => "lbfmoments $run", 'fields' => $fields, 'notifications' => $notes, 'settings' => $settings ), true );
};
$send  = static function ( $id, array $values ) use ( $wpdb ) {
	Submission::process(
		$id,
		array( 'liberonda_forms' => $values, 'liberonda_forms_token' => Submission::token( $id ), 'liberonda_forms_signals' => '{"keys":9,"pointer":2,"ms":20000}' ),
		array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.3.4' )
	);
	return Entries::get( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id = %d', $wpdb->prefix . 'liberonda_forms_entries', $id ) ) ); // phpcs:ignore
};
$left  = static function ( $id, $kind = 'notification' ) use ( $wpdb, $table ) {
	return $wpdb->get_col( $wpdb->prepare( 'SELECT source FROM %i WHERE form_id = %d AND kind = %s ORDER BY id', $table, $id, $kind ) ); // phpcs:ignore
};
$three = array( $note( 'n0000a1' ), $note( 'n0000b1', array( 'event' => 'approved' ) ), $note( 'n0000c1', array( 'event' => 'rejected' ) ) );

// The answer of a person is the moment.
$id    = $form( $three );
$entry = $send( $id, array( 'name' => 'Ann', 'email' => $user ) );
liberonda_forms_eq( array( 'n0000a1' ), $left( $id ), 'only what does not wait leaves at once' );
liberonda_forms_eq( 'pending', Approval::state( $entry['id'] ), 'the entry waits for an answer, because an e-mail does' );
liberonda_forms_ok( Approval::decide( $entry['id'], 'approved' ), 'accepted' );
liberonda_forms_eq( array( 'n0000a1', 'n0000b1' ), $left( $id ), 'the e-mail for a yes, not the one for a no' );
liberonda_forms_ok( ! Approval::decide( $entry['id'], 'approved' ), 'accepting twice does nothing' );
liberonda_forms_eq( 2, count( $left( $id ) ), 'and sends nothing twice' );
$entry = $send( $id, array( 'name' => 'Bob', 'email' => $user ) );
Approval::decide( $entry['id'], 'rejected' );
liberonda_forms_eq( array( 'n0000a1', 'n0000b1', 'n0000a1', 'n0000c1' ), $left( $id ), 'refused: the other one' );

// A form without such e-mails asks nobody.
$plain = $form( array( $note( 'n0000a1' ) ) );
$entry = $send( $plain, array( 'name' => 'Ann' ) );
liberonda_forms_eq( '', Approval::state( $entry['id'] ), 'nobody has to decide' );
liberonda_forms_eq( 'sent', Mail_Design::options( array( 'event' => 'evil' ) )['event'], 'an unknown moment is the usual one' );

// The answer changes before a delayed e-mail has left.
$id    = $form( array( $note( 'n0000b1', array( 'event' => 'approved', 'delay' => array( 'mode' => 'after', 'amount' => 2, 'unit' => 'days' ) ) ) ) );
$entry = $send( $id, array( 'name' => 'Ann' ) );
Approval::decide( $entry['id'], 'approved' );
liberonda_forms_eq( array( 'queued' ), $wpdb->get_col( $wpdb->prepare( 'SELECT status FROM %i WHERE form_id = %d', $table, $id ) ), 'it waits for its day' ); // phpcs:ignore
Approval::decide( $entry['id'], 'rejected' );
liberonda_forms_eq( array( 'failed' ), $wpdb->get_col( $wpdb->prepare( 'SELECT status FROM %i WHERE form_id = %d', $table, $id ) ), 'and does not leave after a no' ); // phpcs:ignore

// With an address to confirm: both must have happened, in any order, and it leaves once.
$both  = array( $note( 'n0000b1', array( 'event' => 'approved', 'confirmed' => true ) ) );
$optin = array( 'optin' => array( 'enabled' => true ) );
$id    = $form( $both, $optin );
$entry = $send( $id, array( 'name' => 'Ann', 'email' => $user ) );
Approval::decide( $entry['id'], 'approved' );
liberonda_forms_eq( array(), $left( $id ), 'accepted, not yet confirmed' );
Mail_Optin::confirm( $entry['id'] );
liberonda_forms_eq( array( 'n0000b1' ), $left( $id ), 'confirmed after the yes' );
$id    = $form( $both, $optin );
$entry = $send( $id, array( 'name' => 'Ann', 'email' => $user ) );
Mail_Optin::confirm( $entry['id'] );
liberonda_forms_eq( array(), $left( $id ), 'confirmed, not yet accepted' );
Approval::decide( $entry['id'], 'approved' );
liberonda_forms_eq( array( 'n0000b1' ), $left( $id ), 'accepted after the confirmation' );

// One e-mail with an uploaded file and the PDF of the entry.
$files = array( array( 'key' => 'cv', 'type' => 'file', 'label' => 'CV', 'kinds' => array( 'document' ) ), array( 'key' => 'secret', 'type' => 'file', 'label' => 'Secret', 'kinds' => array( 'document' ), 'sensitive' => true ) );
$pdf   = array( 'pdf' => array( 'enabled' => true, 'template' => 'summary', 'attach' => array( 'n0000d1' ) ) );
$id    = $form( array( $note( 'n0000d1', array( 'attach' => array( 'uploads' => true, 'csv' => true ) ) ), $note( 'n0000e1' ) ), $pdf, $files );
$entry = $send( $id, array( 'name' => 'Ann', 'email' => $user ) );
$data  = $entry['data'];
foreach ( array( 'cv', 'secret' ) as $key ) {
	$bytes = "%PDF-1.4\n$key";
	$row   = Upload_Store::create( $id, $key, "$key.pdf", strlen( $bytes ) );
	file_put_contents( Upload_Store::path( $row ), $bytes ); // phpcs:ignore
	Upload_Store::change( $row['uid'], array( 'status' => 'kept', 'entry_id' => (int) $entry['id'], 'mime' => 'application/pdf' ) );
	$data[ $key ] = array( $row['uid'] . "/$key.pdf" );
}
$wpdb->update( $wpdb->prefix . 'liberonda_forms_entries', array( 'data' => wp_json_encode( $data ) ), array( 'id' => $entry['id'] ) ); // phpcs:ignore
$queue = array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d', $table, $id ), ARRAY_A ), null, 'source' ); // phpcs:ignore
$got   = Mail_Attachments::open( $queue['n0000d1'] );
$names = array_keys( $got['files'] );
$mine  = array_values( preg_grep( '/^(cv\.pdf|entry-\d+\.csv)$/', $names ) );
sort( $mine );
liberonda_forms_eq( array( 'cv.pdf', "entry-{$entry['id']}.csv" ), $mine, 'the uploaded file and the answers' );
liberonda_forms_ok( 3 === count( $names ) && array() === $got['missing'], 'and the PDF of the entry' );
liberonda_forms_ok( ! in_array( 'secret.pdf', $names, true ), 'a sensitive file never leaves' );
$pdfs = 0;
foreach ( $got['files'] as $name => $path ) {
	$pdfs += 0 === strpos( (string) file_get_contents( $path ), '%PDF-' ) ? 1 : 0; // phpcs:ignore
}
liberonda_forms_eq( 2, $pdfs, 'both PDF files can be read' );
Mail_Attachments::close( $got );
liberonda_forms_eq( array(), Mail_Attachments::open( $queue['n0000e1'] )['files'], 'the other e-mail carries nothing' );

// A field that asks for its files reaches the owner, not the sender.
$files[0]['attach'] = true;
$id = $form( array( $note( 'n0000f1' ), $note( 'n0000f2', array( 'to' => array( '{field:email}' ) ) ) ), array(), $files );
$send( $id, array( 'name' => 'Ann', 'email' => $user ) );
$queue = array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT source, attach FROM %i WHERE form_id = %d', $table, $id ), ARRAY_A ), 'attach', 'source' ); // phpcs:ignore
liberonda_forms_eq( array( '{"uploads":"fields"}', '' ), array( $queue['n0000f1'], (string) $queue['n0000f2'] ), 'only to the owner' );
liberonda_forms_done();
