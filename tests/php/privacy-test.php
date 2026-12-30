<?php
/**
 * Retention, IP addresses, export, erasure and the OpenGDPR register.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Compat\Opengdpr;
use OpenForms\Entries;
use OpenForms\Privacy;
use OpenForms\Settings;
use OpenForms\Submission;

global $wpdb;
add_filter( 'openforms_send_after_response', '__return_false' );

// Stands for OpenGDPR where it is not installed: same signature, keeps what it was given.
if ( ! class_exists( 'WPOG_Records' ) ) {
	class WPOG_Records { // phpcs:ignore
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
	return $wpdb->prefix . 'opf_' . $name;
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
			'opf'         => $values,
			'opf_token'   => Submission::token( $id ),
			'opf_signals' => wp_json_encode( array( 'keys' => 9, 'pointer' => 2, 'ms' => 20000 ) ),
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

$plain = opf_form( priv_doc(), true );
$e1    = priv_send( $plain, array( 'name' => 'One', 'email' => strtoupper( $mail ), 'privacy' => '1' ) );
opf_eq( null, $e1['ip'], 'no IP unless switched on' );
opf_eq( Entries::email_hash( $mail ), $e1['email_hash'], 'the address is hashed with a key, whatever its case' );
opf_ok( hash( 'sha256', $mail ) !== $e1['email_hash'], 'not a bare hash' );
$ip_form = opf_form( priv_doc( array( 'privacy' => array( 'store_ip' => true ) ) ), true );
$e2      = priv_send( $ip_form, array( 'name' => 'Two', 'email' => $other, 'work' => $mail ) );
opf_ok( 0 === strpos( (string) $e2['ip'], '192.0.2.' ), 'IP kept when switched on' );
$e3 = priv_send( $plain, array( 'name' => 'Somebody else', 'email' => $other ) );

// The register of OpenGDPR.
if ( property_exists( 'WPOG_Records', 'calls' ) ) {
	opf_ok( Opengdpr::active(), 'register found' );
	$call = WPOG_Records::$calls[0];
	opf_eq( 2, count( $call[0] ), 'privacy and terms recorded' );
	opf_eq( array( true, false ), array_values( $call[1] ), 'given and refused' );
	opf_eq( array( 'consent', 'agreement' ), array_column( $call[0], 'kind' ), 'as consent and agreement' );
	opf_ok( false !== strpos( current( $call[0][0]['label'] ), 'privacy' ), 'with the sentence shown' );
	opf_eq( $e1['id'], $call[2]['object_id'], 'linked to the entry' );
} else {
	$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s AND object_id = %d', $wpdb->prefix . 'wpog_records', 'openforms', $e1['id'] ) );
	opf_eq( 2, $found, 'recorded in OpenGDPR' );
}

// Export and erasure, also after the key of the site changed.
$wpdb->update( $t( 'entries' ), array( 'email_hash' => '' ), array( 'id' => $e1['id'] ) );
$out = Privacy::export( $mail, 1 );
$ids = array_column( $out['data'], 'item_id' );
opf_ok( in_array( 'openforms-entry-' . $e1['id'], $ids, true ), 'found by the values when the hash is useless' );
opf_ok( in_array( 'openforms-entry-' . $e2['id'], $ids, true ), 'found through the second e-mail field' );
opf_ok( ! in_array( 'openforms-entry-' . $e3['id'], $ids, true ) && true === $out['done'], 'and nobody else' );
opf_ok( has_filter( 'wp_privacy_personal_data_exporters' ) && isset( apply_filters( 'wp_privacy_personal_data_exporters', array() )['openforms'] ), 'exporter registered' );
opf_eq( array(), Privacy::export( 'not an address' )['data'], 'junk finds nothing' );
opf_eq( array(), Privacy::export( '%' )['data'], 'a wildcard finds nothing' );
OpenForms\Mailer::queue( array( 'recipient' => $mail, 'subject' => 'x', 'status' => 'held', 'kind' => 'copy' ) );
$gone = Privacy::erase( $mail );
opf_ok( $gone['items_removed'] && $gone['done'] && ! $gone['items_retained'], 'erased' );
opf_eq( 0, $count( 'values', 'entry_id = %d', $e1['id'] ) + $count( 'values', 'entry_id = %d', $e2['id'] ) + $count( 'entries', 'id = %d', $e1['id'] ) + $count( 'mail', 'recipient = %s', $mail ), 'entry, values and mail are gone' );
opf_eq( 1, $count( 'entries', 'id = %d', $e3['id'] ), 'others stay' );

// Retention.
$short = opf_form( priv_doc( array( 'privacy' => array( 'retention_days' => 10 ) ) ), true );
$old   = priv_send( $short, array( 'name' => 'Old' ) );
$fresh = priv_send( $short, array( 'name' => 'Fresh' ) );
$quar  = Entries::create( array( 'form_id' => $short, 'version' => 1, 'status' => 'quarantine', 'data' => array( 'name' => 'Q' ) ) );
Entries::note( $old['id'], 'a note' );
OpenForms\Mailer::queue( array( 'entry_id' => $old['id'], 'recipient' => $other, 'subject' => 'x', 'status' => 'held' ) );
$past = gmdate( 'Y-m-d H:i:s', time() - 11 * DAY_IN_SECONDS );
foreach ( array( $old['id'], $quar, $e3['id'] ) as $entry_id ) {
	$wpdb->update( $t( 'entries' ), array( 'created_at' => $past ), array( 'id' => $entry_id ) );
}
Privacy::cleanup();
opf_eq( 0, $count( 'entries', 'id = %d', $old['id'] ) + $count( 'values', 'entry_id = %d', $old['id'] ) + $count( 'notes', 'entry_id = %d', $old['id'] ) + $count( 'mail', 'entry_id = %d', $old['id'] ), 'old entry deleted with everything' );
opf_eq( 0, $count( 'entries', 'id = %d', $quar ), 'quarantine too' );
opf_eq( 2, $count( 'entries', 'id = %d', $fresh['id'] ) + $count( 'entries', 'id = %d', $e3['id'] ), 'younger entries and forms without a limit stay' );
opf_ok( (bool) wp_next_scheduled( 'opf_daily_event' ) && (bool) wp_next_scheduled( 'opf_mail_event' ), 'events are scheduled' );
$saved = Settings::get( 'privacy.retention_days' );
opf_eq( 10, Privacy::retention( $short ), 'the form wins' );
opf_eq( (int) $saved, Privacy::retention( $plain ), 'else the site' );

// A retention that cannot be read deletes nothing: "1.000" is how many write a thousand.
foreach ( array( '1.000', '1,000', ' 30 days', '-1' ) as $written ) {
	$doubt = opf_form( priv_doc( array( 'privacy' => array( 'retention_days' => 10 ) ) ), true );
	$kept  = priv_send( $doubt, array( 'name' => 'Kept' ) );
	// As an earlier release could have left it, in the published version.
	$doc                                       = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE form_id = %d', $t( 'versions' ), $doubt ) ), true );
	$doc['settings']['privacy']['retention_days'] = $written;
	$wpdb->update( $t( 'versions' ), array( 'doc' => wp_json_encode( $doc ) ), array( 'form_id' => $doubt ) );
	wp_cache_flush();
	$wpdb->update( $t( 'entries' ), array( 'created_at' => $past ), array( 'id' => $kept['id'] ) );
	Privacy::cleanup();
	opf_eq( 1, $count( 'entries', 'id = %d', $kept['id'] ), "retention \"$written\" deletes nothing" );
	opf_eq( 0, Privacy::retention( $doubt ), "retention \"$written\" is not the site's either" );

	$draft = opf_form( priv_doc( array( 'privacy' => array( 'retention_days' => $written ), 'limit' => array( 'entries' => $written ), 'copy' => array( 'days' => $written ) ) ) );
	$found = array();
	foreach ( OpenForms\Forms::check( OpenForms\Forms::get( $draft )['doc'] ) as $issue ) {
		if ( 'bad_number' === $issue['code'] ) {
			$found[] = $issue['setting'];
		}
	}
	opf_eq( array( 'limit.entries', 'privacy.retention_days', 'copy.days' ), $found, "\"$written\" is reported" );
	opf_eq( trim( $written ), OpenForms\Forms::get( $draft )['doc']['settings']['privacy']['retention_days'], 'and stays as written' );
	opf_eq( 0, OpenForms\Forms::publish( $draft ), 'and is not published' );
	opf_eq( null, OpenForms\Forms::availability( $draft, OpenForms\Forms::get( $draft )['doc'] )['left'], 'an unreadable limit limits nothing' );
}

// The site's own, as something else than the panel could leave it. Read only: cleaning would touch every form.
$stored = static function ( $value ) {
	$value                              = (array) $value;
	$value['privacy']['retention_days'] = '1.000';
	$value['spam']['quarantine']        = '1.000';
	return $value;
};
add_filter( 'option_opf_settings', $stored );
opf_eq( 0, Privacy::retention( $plain ), 'an unreadable retention of the site deletes nothing' );
opf_eq( 60, Settings::get( 'spam.quarantine' ), 'an unreadable level is the usual one' );
opf_eq( array( 'privacy.retention_days', 'spam.quarantine' ), array_column( Settings::problems(), 'setting' ), 'both are reported' );
$health = apply_filters( 'site_status_tests', array( 'direct' => array() ) );
opf_ok( isset( $health['direct']['openforms_numbers'] ) && 'recommended' === call_user_func( $health['direct']['openforms_numbers']['test'] )['status'], 'and Site Health says so' );
remove_filter( 'option_opf_settings', $stored );

wp_set_current_user( 1 );
$before = Settings::get( 'privacy.retention_days' );
list( $status, $body ) = opf_rest( 'PUT', '/admin/settings', array( 'privacy' => array( 'retention_days' => '1.000' ) ) );
opf_eq( array( 422, 'opf_bad_number', 'privacy.retention_days' ), array( $status, $body['code'], $body['data']['issues'][0]['setting'] ), 'the panel cannot save it' );
opf_eq( $before, Settings::get( 'privacy.retention_days' ), 'nothing changed' );
Settings::save( array( 'privacy' => array( 'retention_days' => '1.000' ) ) );
opf_eq( $before, Settings::get( 'privacy.retention_days' ), 'nor by code' );

// Staff typing for customers: erasing the staff address does not take the customers away.
$staff = wp_insert_user( array( 'user_login' => 'opfstaff' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'staff' . wp_rand() . '@example.test' ) );
$desk  = opf_form( array( 'title' => 'Desk', 'fields' => array( array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ), array( 'key' => 'other', 'type' => 'email', 'label' => 'O' ), array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ) ), true );
$mine  = get_userdata( $staff )->user_email;
foreach ( array( array( 'email' => 'cust1@example.test' ), array( 'other' => 'cust2@example.test' ), array( 'email' => $mine, 'other' => 'cust3@example.test' ), array(), array( 'email' => $mine ) ) as $i => $values ) {
	OpenForms\Submission::process( $desk, array( 'opf' => $values + array( 'message' => "desk $i" ), 'opf_token' => OpenForms\Submission::token( $desk ), 'opf_signals' => '{"keys":9,"ms":9000}' ), array( 'js' => true, 'user_id' => $staff ) );
}
$in_desk = function () use ( $desk ) {
	return OpenForms\Entries::query( array( 'form' => $desk, 'status' => 'all' ) )['total'];
};
opf_eq( 5, $in_desk(), 'five desk messages' );
$exported = OpenForms\Privacy::export( $mine )['data'];
opf_eq( 3, count( $exported ), 'export: the own ones and the one without another address' );
OpenForms\Privacy::erase( $mine );
opf_eq( 2, $in_desk(), 'the two customers stay' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $staff );
// International domains, both spellings; the export holds language and e-mails.
$g = opf_form( priv_doc(), true );
foreach ( array( 'info@müller.de', 'info@xn--mller-kva.de' ) as $spelling ) {
	Submission::process( $g, array( 'opf' => array( 'name' => 'IDN', 'email' => 'info@müller.de' ) ), array( 'js' => false, 'ip' => '93.8.8.8', 'user_agent' => $spelling ) );
	OpenForms\Mailer::queue( array( 'recipient' => 'info@müller.de', 'subject' => 'Grazie IDN', 'body_text' => 'testo per lei', 'status' => 'held' ) );
	$out = wp_json_encode( Privacy::export( $spelling )['data'] );
	opf_ok( false !== strpos( $out, 'IDN' ) && false !== strpos( $out, 'Grazie IDN' ) && false !== strpos( $out, 'testo per lei' ) && false !== strpos( $out, 'Language' ), "export by $spelling: answers, language and e-mails" );
	opf_ok( false === strpos( $out, 'spam_score' ), 'no score' );
	opf_ok( Privacy::erase( $spelling )['items_removed'], "erase by $spelling" );
	opf_eq( 0, count( Privacy::export( 'info@müller.de' )['data'] ), 'all gone' );
}
opf_done();
