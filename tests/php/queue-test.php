<?php
/**
 * The mail queue without WP-Cron: dead server, time budget, lock, the queue route, page views.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Mail_Cron;
use Liberonda\Forms\Mail_Spill;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
liberonda_forms_isolate( 'lbfqueue ' );
Mail_Spill::$option = 'liberonda_forms_mail_retry_queue_test';
Mail_Spill::$lost   = 'liberonda_forms_mail_lost_queue_test';
$table              = $wpdb->prefix . 'liberonda_forms_mail';
$run                = strtolower( wp_generate_password( 6, false ) );
$to                 = "@q$run.test";
$mine               = function ( $name ) use ( $to ) {
	return array( 'recipient' => $name . $to, 'subject' => $name, 'body_text' => 'x' );
};
$status             = function ( $name ) use ( $wpdb, $table, $to ) {
	return $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE recipient = %s', $table, $name . $to ) );
};
$row                = function ( $name, $next ) use ( $wpdb, $table, $to ) {
	$wpdb->insert( $table, array( 'recipient' => $name . $to, 'subject' => $name, 'body_text' => 'x', 'body_html' => '', 'headers' => '[]', 'last_error' => '', 'status' => 'queued', 'next_at' => $next, 'created_at' => $next ) );
};
$sent               = array();
$mode               = 'ok';
$during             = null;
add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) use ( &$sent, &$mode, &$during ) {
		$sent[] = is_array( $atts['to'] ) ? $atts['to'][0] : $atts['to'];
		if ( $during ) {
			$work   = $during;
			$during = null;
			$work();
		}
		if ( 'dead' === $mode ) {
			do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP Error: Could not connect to SMTP host.' ) );
			return false;
		}
		return true;
	},
	10,
	2
);
$reset = function () use ( $wpdb, $table, &$sent, &$mode, $run ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s', $table, '%' . $wpdb->esc_like( $run ) . '%' ) );
	delete_transient( 'liberonda_forms_mail_down' );
	delete_transient( 'liberonda_forms_queue_ran' );
	delete_option( Mail_Spill::$option );
	delete_option( Mail_Spill::$lost );
	$sent = array();
	$mode = 'ok';
};
$reset();

// After a connection failure no visitor waits for the mail server again for a while.
$mode = 'dead';
Mailer::queue( $mine( 'a' ) );
Mailer::queue( $mine( 'b' ) );
Mailer::run( 20, 5 );
liberonda_forms_eq( 1, count( $sent ), 'a dead server is tried once, not once per message' );
liberonda_forms_ok( (bool) get_transient( 'liberonda_forms_mail_down' ), 'and remembered' );
Mailer::run( 20, 5 );
liberonda_forms_eq( 1, count( $sent ), 'the next request does not wait for it' );
Mailer::run( 50 );
liberonda_forms_ok( count( $sent ) > 1, 'cron, where nobody waits, still tries' );
$reset();
liberonda_forms_ok( Mailer::INLINE_BUDGET >= 3 && Mailer::INLINE_BUDGET <= 5, 'a visitor waits 3 to 5 seconds at most' );

// The messages of this request go first.
$row( 'old', '2000-01-01 00:00:00' );
Mailer::queue( $mine( 'new' ) );
Mailer::run( 1, 5 );
liberonda_forms_eq( array( 'new' . $to ), $sent, 'this request before an older message' );
$reset();

// Queued while this run holds the lock: sent before it lets go.
Mailer::queue( $mine( 'c' ) );
$during = function () use ( $row ) {
	$row( 'late', current_time( 'mysql', true ) );
};
Mailer::run( 20, 5 );
liberonda_forms_eq( array( 'sent', 'sent' ), array( $status( 'c' ), $status( 'late' ) ), 'a message queued meanwhile goes too' );
$reset();

// A message over the limit stays over the limit when the table takes it late.
$silent = $wpdb->suppress_errors( true );
$break  = function ( $query ) use ( $table ) {
	return false !== strpos( $query, "INSERT INTO `$table`" ) ? 'BROKEN' : $query;
};
$form   = liberonda_forms_make( array( 'title' => 'lbfqueue', 'fields' => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ) ), true );
$entry  = Liberonda\Forms\Entries::create( array( 'form_id' => $form, 'data' => array( 'message' => 'x' ) ) );
add_filter( 'query', $break );
Mailer::queue( $mine( 'over' ) + array( 'status' => 'failed', 'error' => 'limit' ) );
Mailer::queue( $mine( 'over2' ) + array( 'status' => 'failed', 'error' => 'limit', 'entry_id' => $entry, 'form_id' => $form ) );
remove_filter( 'query', $break );
Mail_Spill::retry();
liberonda_forms_eq( array( 'failed', 'failed' ), array( $status( 'over' ), $status( 'over2' ) ), 'still failed after the retry' );
$reset();

// The entry is in spam or the bin when the table works again: its e-mail is parked as the queue parks its own.
foreach ( array( 'spam', 'trash' ) as $away ) {
	$gone = Liberonda\Forms\Entries::create( array( 'form_id' => $form, 'data' => array( 'message' => $away ) ) );
	$wpdb->suppress_errors( true );
	add_filter( 'query', $break );
	Mailer::queue( $mine( $away ) + array( 'kind' => 'notification', 'entry_id' => $gone, 'form_id' => $form ) );
	remove_filter( 'query', $break );
	$wpdb->suppress_errors( $silent );
	liberonda_forms_eq( 1, count( Mail_Spill::items() ), "$away: kept aside" );
	Liberonda\Forms\Entries::set_status( $gone, $away );
	Mail_Spill::retry();
	liberonda_forms_eq( array( array(), 'held' ), array( Mail_Spill::items(), $status( $away ) ), "$away: nothing is waiting any more" );
	Mailer::run( 20 );
	liberonda_forms_eq( 'held', $status( $away ), "$away: it does not leave" );
	Liberonda\Forms\Entries::set_status( $gone, 'new' );
	liberonda_forms_eq( 'queued', $status( $away ), "$away: until the entry comes back" );
	Liberonda\Forms\Entries::delete( $gone );
}
$wpdb->suppress_errors( true );
$reset();

// A table that refuses: the run stops at the first, and the option has a size.
add_filter( 'query', $break );
for ( $i = 0; $i < 5; $i++ ) {
	Mailer::queue( $mine( "s$i" ) );
}
$writes  = 0;
$counter = function ( $query ) use ( &$writes ) {
	$writes += 'BROKEN' === $query ? 1 : 0;
	return $query;
};
add_filter( 'query', $counter, 20 );
Mail_Spill::retry();
remove_filter( 'query', $counter, 20 );
liberonda_forms_eq( 1, $writes, 'one refused write ends the run' );
delete_option( Mail_Spill::$option );
for ( $i = 0; $i < 40; $i++ ) {
	Mailer::queue( array( 'recipient' => "big$i$to", 'subject' => 's', 'body_text' => str_repeat( 'x', 100000 ) ) );
}
remove_filter( 'query', $break );
$wpdb->suppress_errors( $silent );
liberonda_forms_ok( strlen( serialize( get_option( Mail_Spill::$option ) ) ) <= Mail_Spill::MAX_BYTES, 'the option stays small' );
liberonda_forms_eq( 40, count( Mail_Spill::items() ) + (int) get_option( Mail_Spill::$lost ), 'what does not fit is counted' );
// The retries are inside the time budget of the run.
$slow = function ( $query ) use ( $table ) {
	if ( false !== strpos( $query, "INSERT INTO `$table`" ) ) {
		usleep( 600000 );
	}
	return $query;
};
add_filter( 'query', $slow );
$start = microtime( true );
Mailer::run( 20, 3 );
remove_filter( 'query', $slow );
liberonda_forms_ok( microtime( true ) - $start < 8, 'retries end with the budget' );
liberonda_forms_ok( count( Mail_Spill::items() ) > 0, 'the rest waits' );
$reset();

// POST queue: 204, runs what is due, not more than once in some seconds.
$call = function () {
	return rest_do_request( new WP_REST_Request( 'POST', '/liberonda-forms/v1/queue' ) );
};
wp_set_current_user( 0 );
Mailer::queue( $mine( 'r' ) );
$response = $call();
liberonda_forms_eq( array( 204, null ), array( $response->get_status(), $response->get_data() ), 'open to all, says nothing' );
liberonda_forms_eq( 'sent', $status( 'r' ), 'what was due is sent' );
Mailer::queue( $mine( 'r2' ) );
liberonda_forms_eq( 204, $call()->get_status(), 'again at once' );
liberonda_forms_eq( 'queued', $status( 'r2' ), 'not more than once in some seconds' );
delete_transient( 'liberonda_forms_queue_ran' );
$call();
liberonda_forms_eq( 'sent', $status( 'r2' ), 'later it runs' );
$reset();

// A page view of a site nobody else visits: only what waits for long, once in 5 minutes.
$mine_view = array( Mail_Cron::class, 'view_work' );
delete_option( 'liberonda_forms_view_at' );
remove_all_actions( 'shutdown' );
$row( 'v', current_time( 'mysql', true ) );
Mail_Cron::view();
Mail_Cron::view_work();
liberonda_forms_eq( 'queued', $status( 'v' ), 'a fresh message is left alone' );
$wpdb->query( $wpdb->prepare( "UPDATE %i SET next_at = '2000-01-01 00:00:00' WHERE recipient = %s", $table, 'v' . $to ) );
remove_all_actions( 'shutdown' );
Mail_Cron::view();
liberonda_forms_eq( false, has_action( 'shutdown', $mine_view ), 'not twice in 5 minutes' );
delete_option( 'liberonda_forms_view_at' );
Mail_Cron::view();
liberonda_forms_ok( false !== has_action( 'shutdown', $mine_view ), 'then a look at the end of the request' );
Mail_Cron::view_work();
liberonda_forms_eq( 'sent', $status( 'v' ), 'an old message goes' );
remove_all_actions( 'shutdown' );
$reset();

// The answer says that something may wait, the same for a quarantined message.
$id   = liberonda_forms_make(
	array(
		'title'         => 'lbfqueue Form',
		'fields'        => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ),
		'notifications' => array( array( 'id' => 'n111111', 'name' => 'o', 'enabled' => true, 'to' => array( 'o' . $to ), 'subject' => 's', 'message' => 'm' ) ),
	),
	true
);
$post = function ( $form_id, $message, $js ) {
	return Submission::process( $form_id, array( 'liberonda_forms' => array( 'message' => $message ), 'liberonda_forms_token' => Submission::token( $form_id ), 'liberonda_forms_signals' => '{"keys":9,"ms":9000}' ), array( 'js' => $js, 'ip' => '93.40.7.1' ) );
};
$good = $post( $id, 'hello there', true );
$held = $post( $id, 'x http://a.com/1 http://b.com/2 http://c.com/3', false );
liberonda_forms_eq( array( true, true ), array( ! empty( $good['queue'] ), ! empty( $held['queue'] ) ), 'accepted and quarantined answer alike' );
$reset();
$none = liberonda_forms_make( array( 'title' => 'lbfqueue None', 'fields' => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ), 'notifications' => array() ), true );
if ( ! Mail_Cron::due() ) {
	liberonda_forms_ok( empty( $post( $none, 'nothing to send', true )['queue'] ), 'nothing to send, nothing said' );
}
delete_option( 'liberonda_forms_view_at' );
liberonda_forms_done();
