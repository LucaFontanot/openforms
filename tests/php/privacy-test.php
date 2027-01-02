<?php
/**
 * Retention, IP addresses, export, erasure and the Liberonda Privacy register.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Compat\Liberonda_Privacy;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Privacy;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );

// Stands for Liberonda Privacy where it is not installed: same signature, keeps what it was given.
if ( ! class_exists( 'Liberonda_Privacy_Records' ) ) {
	class Liberonda_Privacy_Records { // phpcs:ignore
		public static $calls = array();
		public static function log( $items, $values, $ctx ) {
			self::$calls[] = array( $items, $values, $ctx );
			return 'x';
		}
	}
}

$run   = strtolower( wp_generate_password( 6, false ) );
$mail  = "person-$run@example.test";
$other = "other-$run@example.test";
$t     = function ( $name ) use ( $wpdb ) {
	return $wpdb->prefix . 'liberonda_forms_' . $name;
};
$count = function ( $table, $where, $arg ) use ( $wpdb, $t ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $t( $table ), $arg ) ); // phpcs:ignore
};

function priv_doc( $settings = array() ) {
	return array(
		'title'    => 'Privacy test',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'work', 'type' => 'email', 'label' => 'Work e-mail' ),
			array( 'key' => 'privacy', 'type' => 'privacy', 'label' => '', 'required' => false ),
			array( 'key' => 'terms', 'type' => 'terms', 'label' => 'I accept the [rules](terms).', 'required' => false ),
		),
		'settings' => $settings,
	);
}

function priv_send( $id, array $values ) {
	Submission::process(
		$id,
		array(
			'liberonda_forms'         => $values,
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => wp_json_encode( array( 'keys' => 9, 'pointer' => 2, 'ms' => 20000 ) ),
		),
		array(
			'js'         => false,
			'ip'         => '192.0.2.' . wp_rand( 1, 250 ),
			'source_url' => home_url( '/c/' ),
		)
	);
	$list = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
	return $list['items'][0];
}

$plain = liberonda_forms_make( priv_doc(), true );
$e1    = priv_send( $plain, array( 'name' => 'One', 'email' => strtoupper( $mail ), 'privacy' => '1' ) );
liberonda_forms_eq( null, $e1['ip'], 'no IP unless switched on' );
liberonda_forms_eq( Entries::email_hash( $mail ), $e1['email_hash'], 'the address is hashed with a key, whatever its case' );
liberonda_forms_ok( hash( 'sha256', $mail ) !== $e1['email_hash'], 'not a bare hash' );
$ip_form = liberonda_forms_make( priv_doc( array( 'privacy' => array( 'store_ip' => true ) ) ), true );
$e2      = priv_send( $ip_form, array( 'name' => 'Two', 'email' => $other, 'work' => $mail ) );
liberonda_forms_ok( 0 === strpos( (string) $e2['ip'], '192.0.2.' ), 'IP kept when switched on' );
$e3 = priv_send( $plain, array( 'name' => 'Somebody else', 'email' => $other ) );

// The register of Liberonda Privacy.
if ( property_exists( 'Liberonda_Privacy_Records', 'calls' ) ) {
	liberonda_forms_ok( Liberonda_Privacy::active(), 'register found' );
	$call = Liberonda_Privacy_Records::$calls[0];
	liberonda_forms_eq( 2, count( $call[0] ), 'privacy and terms recorded' );
	liberonda_forms_eq( array( true, false ), array_values( $call[1] ), 'given and refused' );
	liberonda_forms_eq( array( 'consent', 'agreement' ), array_column( $call[0], 'kind' ), 'as consent and agreement' );
	liberonda_forms_ok( false !== strpos( current( $call[0][0]['label'] ), 'privacy' ), 'with the sentence shown' );
	liberonda_forms_eq( $e1['id'], $call[2]['object_id'], 'linked to the entry' );
} else {
	$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s AND object_id = %d', $wpdb->prefix . 'liberonda_privacy_records', 'liberonda-forms', $e1['id'] ) );
	liberonda_forms_eq( 2, $found, 'recorded in Liberonda Privacy' );
}

// Export and erasure, also after the key of the site changed.
$wpdb->update( $t( 'entries' ), array( 'email_hash' => '' ), array( 'id' => $e1['id'] ) );
$out = Privacy::export( $mail, 1 );
$ids = array_column( $out['data'], 'item_id' );
liberonda_forms_ok( in_array( 'liberonda-forms-entry-' . $e1['id'], $ids, true ), 'found by the values when the hash is useless' );
liberonda_forms_ok( in_array( 'liberonda-forms-entry-' . $e2['id'], $ids, true ), 'found through the second e-mail field' );
liberonda_forms_ok( ! in_array( 'liberonda-forms-entry-' . $e3['id'], $ids, true ) && true === $out['done'], 'and nobody else' );
liberonda_forms_ok( has_filter( 'wp_privacy_personal_data_exporters' ) && isset( apply_filters( 'wp_privacy_personal_data_exporters', array() )['liberonda-forms'] ), 'exporter registered' );
liberonda_forms_eq( array(), Privacy::export( 'not an address' )['data'], 'junk finds nothing' );
liberonda_forms_eq( array(), Privacy::export( '%' )['data'], 'a wildcard finds nothing' );
Liberonda\Forms\Mailer::queue( array( 'recipient' => $mail, 'subject' => 'x', 'status' => 'held', 'kind' => 'copy' ) );
$gone = Privacy::erase( $mail );
liberonda_forms_ok( $gone['items_removed'] && $gone['done'] && ! $gone['items_retained'], 'erased' );
liberonda_forms_eq( 0, $count( 'values', 'entry_id = %d', $e1['id'] ) + $count( 'values', 'entry_id = %d', $e2['id'] ) + $count( 'entries', 'id = %d', $e1['id'] ) + $count( 'mail', 'recipient = %s', $mail ), 'entry, values and mail are gone' );
liberonda_forms_eq( 1, $count( 'entries', 'id = %d', $e3['id'] ), 'others stay' );

// Retention.
$short = liberonda_forms_make( priv_doc( array( 'privacy' => array( 'retention_days' => 10 ) ) ), true );
$old   = priv_send( $short, array( 'name' => 'Old' ) );
$fresh = priv_send( $short, array( 'name' => 'Fresh' ) );
$quar  = Entries::create( array( 'form_id' => $short, 'version' => 1, 'status' => 'quarantine', 'data' => array( 'name' => 'Q' ) ) );
Entries::note( $old['id'], 'a note' );
Liberonda\Forms\Mailer::queue( array( 'entry_id' => $old['id'], 'recipient' => $other, 'subject' => 'x', 'status' => 'held' ) );
$past = gmdate( 'Y-m-d H:i:s', time() - 11 * DAY_IN_SECONDS );
foreach ( array( $old['id'], $quar, $e3['id'] ) as $entry_id ) {
	$wpdb->update( $t( 'entries' ), array( 'created_at' => $past ), array( 'id' => $entry_id ) );
}
Privacy::cleanup();
liberonda_forms_eq( 0, $count( 'entries', 'id = %d', $old['id'] ) + $count( 'values', 'entry_id = %d', $old['id'] ) + $count( 'notes', 'entry_id = %d', $old['id'] ) + $count( 'mail', 'entry_id = %d', $old['id'] ), 'old entry deleted with everything' );
liberonda_forms_eq( 0, $count( 'entries', 'id = %d', $quar ), 'quarantine too' );
liberonda_forms_eq( 2, $count( 'entries', 'id = %d', $fresh['id'] ) + $count( 'entries', 'id = %d', $e3['id'] ), 'younger entries and forms without a limit stay' );
liberonda_forms_ok( (bool) wp_next_scheduled( 'liberonda_forms_daily_event' ) && (bool) wp_next_scheduled( 'liberonda_forms_mail_event' ), 'events are scheduled' );
$saved = Settings::get( 'privacy.retention_days' );
liberonda_forms_eq( 10, Privacy::retention( $short ), 'the form wins' );
liberonda_forms_eq( (int) $saved, Privacy::retention( $plain ), 'else the site' );

// A retention that cannot be read deletes nothing: "1.000" is how many write a thousand.
foreach ( array( '1.000', '1,000', ' 30 days', '-1' ) as $written ) {
	$doubt = liberonda_forms_make( priv_doc( array( 'privacy' => array( 'retention_days' => 10 ) ) ), true );
	$kept  = priv_send( $doubt, array( 'name' => 'Kept' ) );
	// As an earlier release could have left it, in the published version.
	$doc                                       = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE form_id = %d', $t( 'versions' ), $doubt ) ), true );
	$doc['settings']['privacy']['retention_days'] = $written;
	$wpdb->update( $t( 'versions' ), array( 'doc' => wp_json_encode( $doc ) ), array( 'form_id' => $doubt ) );
	wp_cache_flush();
	$wpdb->update( $t( 'entries' ), array( 'created_at' => $past ), array( 'id' => $kept['id'] ) );
	Privacy::cleanup();
	liberonda_forms_eq( 1, $count( 'entries', 'id = %d', $kept['id'] ), "retention \"$written\" deletes nothing" );
	liberonda_forms_eq( 0, Privacy::retention( $doubt ), "retention \"$written\" is not the site's either" );

	$draft = liberonda_forms_make( priv_doc( array( 'privacy' => array( 'retention_days' => $written ), 'limit' => array( 'entries' => $written ), 'copy' => array( 'days' => $written ) ) ) );
	$found = array();
	foreach ( Liberonda\Forms\Forms::check( Liberonda\Forms\Forms::get( $draft )['doc'] ) as $issue ) {
		if ( 'bad_number' === $issue['code'] ) {
			$found[] = $issue['setting'];
		}
	}
	liberonda_forms_eq( array( 'limit.entries', 'privacy.retention_days', 'copy.days' ), $found, "\"$written\" is reported" );
	liberonda_forms_eq( trim( $written ), Liberonda\Forms\Forms::get( $draft )['doc']['settings']['privacy']['retention_days'], 'and stays as written' );
	liberonda_forms_eq( 0, Liberonda\Forms\Forms::publish( $draft ), 'and is not published' );
	liberonda_forms_eq( null, Liberonda\Forms\Forms::availability( $draft, Liberonda\Forms\Forms::get( $draft )['doc'] )['left'], 'an unreadable limit limits nothing' );
}

// The site's own, as something else than the panel could leave it. Read only: cleaning would touch every form.
$stored = static function ( $value ) {
	$value                              = (array) $value;
	$value['privacy']['retention_days'] = '1.000';
	$value['spam']['quarantine']        = '1.000';
	return $value;
};
add_filter( 'option_liberonda_forms_settings', $stored );
liberonda_forms_eq( 0, Privacy::retention( $plain ), 'an unreadable retention of the site deletes nothing' );
liberonda_forms_eq( 60, Settings::get( 'spam.quarantine' ), 'an unreadable level is the usual one' );
liberonda_forms_eq( array( 'privacy.retention_days', 'spam.quarantine' ), array_column( Settings::problems(), 'setting' ), 'both are reported' );
$health = apply_filters( 'site_status_tests', array( 'direct' => array() ) );
liberonda_forms_ok( isset( $health['direct']['liberonda_forms_numbers'] ) && 'recommended' === call_user_func( $health['direct']['liberonda_forms_numbers']['test'] )['status'], 'and Site Health says so' );
remove_filter( 'option_liberonda_forms_settings', $stored );

wp_set_current_user( 1 );
$before = Settings::get( 'privacy.retention_days' );
list( $status, $body ) = liberonda_forms_rest( 'PUT', '/admin/settings', array( 'privacy' => array( 'retention_days' => '1.000' ) ) );
liberonda_forms_eq( array( 422, 'liberonda_forms_bad_number', 'privacy.retention_days' ), array( $status, $body['code'], $body['data']['issues'][0]['setting'] ), 'the panel cannot save it' );
liberonda_forms_eq( $before, Settings::get( 'privacy.retention_days' ), 'nothing changed' );
Settings::save( array( 'privacy' => array( 'retention_days' => '1.000' ) ) );
liberonda_forms_eq( $before, Settings::get( 'privacy.retention_days' ), 'nor by code' );

// Staff typing for customers: erasing the staff address does not take the customers away.
$staff = wp_insert_user( array( 'user_login' => 'lbfstaff' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'staff' . wp_rand() . '@example.test' ) );
$desk  = liberonda_forms_make( array( 'title' => 'Desk', 'fields' => array( array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ), array( 'key' => 'other', 'type' => 'email', 'label' => 'O' ), array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ) ), true );
$mine  = get_userdata( $staff )->user_email;
foreach ( array( array( 'email' => 'cust1@example.test' ), array( 'other' => 'cust2@example.test' ), array( 'email' => $mine, 'other' => 'cust3@example.test' ), array(), array( 'email' => $mine ) ) as $i => $values ) {
	Liberonda\Forms\Submission::process( $desk, array( 'liberonda_forms' => $values + array( 'message' => "desk $i" ), 'liberonda_forms_token' => Liberonda\Forms\Submission::token( $desk ), 'liberonda_forms_signals' => '{"keys":9,"ms":9000}' ), array( 'js' => true, 'user_id' => $staff ) );
}
$in_desk = function () use ( $desk ) {
	return Liberonda\Forms\Entries::query( array( 'form' => $desk, 'status' => 'all' ) )['total'];
};
liberonda_forms_eq( 5, $in_desk(), 'five desk messages' );
$exported = Liberonda\Forms\Privacy::export( $mine )['data'];
liberonda_forms_eq( 3, count( $exported ), 'export: the own ones and the one without another address' );
Liberonda\Forms\Privacy::erase( $mine );
liberonda_forms_eq( 2, $in_desk(), 'the two customers stay' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $staff );
// International domains, both spellings; the export holds language and e-mails.
$g = liberonda_forms_make( priv_doc(), true );
foreach ( array( 'info@müller.de', 'info@xn--mller-kva.de' ) as $spelling ) {
	Submission::process( $g, array( 'liberonda_forms' => array( 'name' => 'IDN', 'email' => 'info@müller.de' ) ), array( 'js' => false, 'ip' => '93.8.8.8', 'user_agent' => $spelling ) );
	Liberonda\Forms\Mailer::queue( array( 'recipient' => 'info@müller.de', 'subject' => 'Grazie IDN', 'body_text' => 'testo per lei', 'status' => 'held' ) );
	$out = wp_json_encode( Privacy::export( $spelling )['data'] );
	liberonda_forms_ok( false !== strpos( $out, 'IDN' ) && false !== strpos( $out, 'Grazie IDN' ) && false !== strpos( $out, 'testo per lei' ) && false !== strpos( $out, 'Language' ), "export by $spelling: answers, language and e-mails" );
	liberonda_forms_ok( false === strpos( $out, 'spam_score' ), 'no score' );
	liberonda_forms_ok( Privacy::erase( $spelling )['items_removed'], "erase by $spelling" );
	liberonda_forms_eq( 0, count( Privacy::export( 'info@müller.de' )['data'] ), 'all gone' );
}
liberonda_forms_done();
