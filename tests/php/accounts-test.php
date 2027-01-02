<?php
/**
 * Accounts from a form: roles, addresses that exist, passwords, profiles.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\After\Accounts;
use Liberonda\Forms\After\Approval;
use Liberonda\Forms\After\Roles_Allowed;
use Liberonda\Forms\After\State;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Mail_Optin;
use Liberonda\Forms\Spam\Counter;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
add_filter( 'wp_send_new_user_notification_to_user', '__return_false' );
add_filter( 'wp_send_new_user_notification_to_admin', '__return_false' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
wp_cache_flush();

function acc_doc( array $part = array(), array $settings = array() ) {
	return array(
		'title'    => 'Accounts test',
		'fields'   => array(
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'who', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'pass', 'type' => 'password', 'label' => 'Password' ),
		),
		'settings' => $settings + array(
			'account' => $part + array(
				'enabled'        => true,
				'mode'           => 'register',
				'role'           => 'subscriber',
				'email_field'    => 'email',
				'password_field' => 'pass',
				'map'            => array( array( 'field' => 'who', 'to' => 'first_name' ), array( 'field' => 'who', 'to' => 'company' ), array( 'field' => 'who', 'to' => $GLOBALS['wpdb']->prefix . 'capabilities' ), array( 'field' => 'who', 'to' => 'role' ) ),
			),
		),
	);
}

function acc_send( $id, array $values ) {
	$answer = Submission::process(
		$id,
		array(
			'liberonda_forms_form'    => (string) $id,
			'liberonda_forms'         => $values,
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
		),
		array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.6', 'user_agent' => 'test', 'source_url' => home_url( '/' ), 'user_id' => 0 )
	);
	$list   = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
	return array( $answer, $list['items'] ? Entries::get( $list['items'][0]['id'] ) : null );
}

$tag    = strtolower( wp_generate_password( 6, false ) );
$secret = 'Long-Pass-' . $tag . '-77';
$users  = array();

// Roles that reach further than their own things are never given.
foreach ( array( 'administrator', 'editor', 'nonsense', '', array(), null ) as $role ) {
	liberonda_forms_ok( ! Roles_Allowed::safe( $role ), 'refused role: ' . wp_json_encode( $role ) );
}
liberonda_forms_ok( Roles_Allowed::safe( 'subscriber' ), 'a subscriber is safe' );
add_role( 'liberonda_forms_test_role', 'Test', array( 'read' => true, 'promote_users' => true ) );
liberonda_forms_ok( ! Roles_Allowed::safe( 'liberonda_forms_test_role' ), 'judged by what a role can do, not by its name' );
remove_role( 'liberonda_forms_test_role' );

// A new account, with the password typed in the form because the owner accepts it.
$id    = liberonda_forms_make( acc_doc( array( 'typed_password' => true ) ), true );
$email = "ada-$tag@example.test";
$sent  = acc_send( $id, array( 'email' => $email, 'who' => 'administrator', 'pass' => $secret ) );
$first = $sent[0];
$user  = get_user_by( 'email', $email );
liberonda_forms_eq( 'ok', $sent[0]['status'], 'sent' );
liberonda_forms_ok( (bool) $user, 'the account is there' );
$users[] = $user->ID;
liberonda_forms_eq( array( 'subscriber' ), $user->roles, 'with the chosen role' );
liberonda_forms_ok( wp_check_password( $secret, $user->user_pass, $user->ID ), 'and the password of the person' );
liberonda_forms_eq( 'administrator', $user->first_name, 'the profile is filled in' );
liberonda_forms_eq( 'administrator', get_user_meta( $user->ID, 'company', true ), 'also a value of its own' );
liberonda_forms_ok( ! user_can( $user->ID, 'manage_options' ), 'an answer never gives a power' );

// The password is nowhere.
$p = $wpdb->prefix . 'liberonda_forms_';
foreach ( array( 'entries' => 'data', 'values' => 'value', 'notes' => 'text', 'mail' => 'body_html' ) as $table => $column ) {
	liberonda_forms_eq( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i LIKE %s', $p . $table, $column, '%' . $wpdb->esc_like( $secret ) . '%' ) ), "no password in $table" );
}

// An address that exists: the page says the same, the account stays as it is.
$sent = acc_send( $id, array( 'email' => $email, 'who' => 'Mallory', 'pass' => 'Another-Pass-' . $tag . '-88' ) );
$now  = get_user_by( 'email', $email );
liberonda_forms_eq( $first['status'], $sent[0]['status'], 'the answer is the same' );
liberonda_forms_eq( $first['confirmation'], $sent[0]['confirmation'], 'word for word' );
liberonda_forms_eq( $user->user_pass, $now->user_pass, 'the password did not change' );
liberonda_forms_eq( 'administrator', get_user_meta( $user->ID, 'first_name', true ), 'nor did the profile' );
liberonda_forms_eq( 'exists', State::read( $sent[1]['id'], 'account' )['status'], 'the owner reads why' );

// A role changed to a strong one after the form was saved.
$id   = liberonda_forms_make( acc_doc( array( 'role' => 'administrator' ) ), true );
$sent = acc_send( $id, array( 'email' => "eve-$tag@example.test", 'who' => 'Eve', 'pass' => $secret ) );
$eve  = get_user_by( 'email', "eve-$tag@example.test" );
if ( $eve ) {
	$users[] = $eve->ID;
}
liberonda_forms_ok( ! $eve || ! user_can( $eve->ID, 'edit_posts' ), 'no form makes an administrator' );

// Waiting for a yes.
$id   = liberonda_forms_make( acc_doc( array( 'approve' => true ) ), true );
$mail = "bo-$tag@example.test";
$sent = acc_send( $id, array( 'email' => $mail, 'who' => 'Bo', 'pass' => $secret ) );
liberonda_forms_eq( false, get_user_by( 'email', $mail ), 'no account before the yes' );
liberonda_forms_eq( 'pending', Approval::state( $sent[1]['id'] ), 'it waits' );
Approval::decide( $sent[1]['id'], 'approved' );
$bo = get_user_by( 'email', $mail );
liberonda_forms_ok( (bool) $bo, 'then it is made' );
if ( $bo ) {
	$users[] = $bo->ID;
	liberonda_forms_ok( ! wp_check_password( $secret, $bo->user_pass, $bo->ID ), 'with a password still to choose: the first was not kept' );
}

// Without that choice the password of a stranger is not used.
$id   = liberonda_forms_make( acc_doc(), true );
$mail = "cy-$tag@example.test";
acc_send( $id, array( 'email' => $mail, 'who' => 'Cy', 'pass' => $secret ) );
$cy = get_user_by( 'email', $mail );
liberonda_forms_ok( $cy && ! wp_check_password( $secret, $cy->user_pass, $cy->ID ), 'by default the password is chosen through the link' );
$users[] = $cy ? $cy->ID : 0;

// With the confirmation of the address on, nothing before it, whatever the other choices are.
$cookies = 0;
$count   = static function () use ( &$cookies ) {
	++$cookies;
};
add_action( 'set_auth_cookie', $count );
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
$asks = array( 'optin' => array( 'enabled' => true, 'field' => 'email', 'hold' => false ) );
$id   = liberonda_forms_make( acc_doc( array( 'typed_password' => true, 'login' => true ), $asks ), true );
$mail = "di-$tag@example.test";
$sent = acc_send( $id, array( 'email' => $mail, 'who' => 'Di', 'pass' => $secret ) );
liberonda_forms_eq( 'pending', Mail_Optin::state( $sent[1]['id'] ), 'the address has to be confirmed' );
liberonda_forms_eq( false, get_user_by( 'email', $mail ), 'no account before that' );
$known = acc_send( $id, array( 'email' => $email, 'who' => 'Di', 'pass' => $secret ) );
liberonda_forms_eq( $sent[0]['confirmation'], $known[0]['confirmation'], 'the same answer for an address that has an account' );
liberonda_forms_eq( null, State::read( $known[1]['id'], 'account' ), 'and nothing is done for it either' );
liberonda_forms_eq( true, Mail_Optin::confirm( $sent[1]['id'] ), 'confirmed' );
$di = get_user_by( 'email', $mail );
liberonda_forms_ok( $di && ! wp_check_password( $secret, $di->user_pass, $di->ID ), 'then it is made, not with the password of who sent the form' );
liberonda_forms_eq( 0, $cookies, 'and nobody was logged in' );
$users[] = $di ? $di->ID : 0;
unset( $_SERVER['HTTP_SEC_FETCH_SITE'] );
remove_action( 'set_auth_cookie', $count );

// Both a confirmation and a yes: neither is enough alone.
$id   = liberonda_forms_make( acc_doc( array( 'approve' => true ), $asks ), true );
$mail = "ed-$tag@example.test";
$sent = acc_send( $id, array( 'email' => $mail, 'who' => 'Ed', 'pass' => $secret ) );
Approval::decide( $sent[1]['id'], 'approved' );
liberonda_forms_eq( false, get_user_by( 'email', $mail ), 'a yes does not stand for the confirmation' );
Mail_Optin::confirm( $sent[1]['id'] );
$ed = get_user_by( 'email', $mail );
liberonda_forms_ok( (bool) $ed, 'after both the account is there' );
$users[] = $ed ? $ed->ID : 0;

// Accounts are counted for the mailbox, and for the network.
$id   = liberonda_forms_make( acc_doc(), true );
$made = 0;
for ( $i = 1; $i <= Accounts::PER_MAILBOX + 1; $i++ ) {
	$sent = acc_send( $id, array( 'email' => "vic-$tag+$i@example.test", 'who' => 'Vic', 'pass' => $secret ) );
	$vic  = get_user_by( 'email', "vic-$tag+$i@example.test" );
	if ( $vic ) {
		++$made;
		$users[] = $vic->ID;
	}
}
liberonda_forms_eq( Accounts::PER_MAILBOX, $made, 'addresses with a "+" are one mailbox' );
liberonda_forms_eq( array( 'account' ), State::failures( $sent[1]['id'] ), 'the owner sees that one was not made' );
$net  = 'un' . Counter::hash( Counter::network( Counter::client_ip() ) );
$free = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, '_transient_liberonda_forms_r_' . $net ) );
set_transient( 'liberonda_forms_r_' . $net, array_fill( 0, 200, time() ), HOUR_IN_SECONDS );
$mail = "flo-$tag@example.test";
acc_send( $id, array( 'email' => $mail, 'who' => 'Flo', 'pass' => $secret ) );
if ( '' !== Counter::client_ip() ) {
	liberonda_forms_eq( false, get_user_by( 'email', $mail ), 'a network has a limit too' );
}
$flo     = get_user_by( 'email', $mail );
$users[] = $flo ? $flo->ID : 0;
delete_transient( 'liberonda_forms_r_' . $net );
if ( null !== $free ) {
	set_transient( 'liberonda_forms_r_' . $net, maybe_unserialize( $free ), HOUR_IN_SECONDS );
}

// WordPress refuses the account: once the reason is gone, approving again makes it.
$refuse = static function () {
	return '';
};
add_filter( 'pre_user_login', $refuse );
$id   = liberonda_forms_make( acc_doc( array( 'approve' => true ) ), true );
$mail = "gus-$tag@example.test";
$sent = acc_send( $id, array( 'email' => $mail, 'who' => 'Gus', 'pass' => $secret ) );
Approval::decide( $sent[1]['id'], 'approved' );
liberonda_forms_eq( false, get_user_by( 'email', $mail ), 'refused' );
liberonda_forms_eq( array( 'account' ), State::failures( $sent[1]['id'] ), 'and marked as failed' );
remove_filter( 'pre_user_login', $refuse );
liberonda_forms_eq( true, Approval::decide( $sent[1]['id'], 'approved' ), 'approving again tries again' );
$gus = get_user_by( 'email', $mail );
liberonda_forms_ok( (bool) $gus, 'and makes it' );
liberonda_forms_eq( array(), State::failures( $sent[1]['id'] ), 'nothing is left to try' );
liberonda_forms_eq( false, Approval::decide( $sent[1]['id'], 'approved' ), 'so a third yes does nothing' );
$users[] = $gus ? $gus->ID : 0;

// A profile changes only for who is logged in on this site.
$id   = liberonda_forms_make( acc_doc( array( 'mode' => 'update' ) ), true );
acc_send( $id, array( 'email' => $email, 'who' => 'Changed' ) );
clean_user_cache( $user->ID );
liberonda_forms_eq( 'administrator', get_user_meta( $user->ID, 'first_name', true ), 'a visitor changes no profile' );

// User names.
$name = Accounts::username( '', $email );
liberonda_forms_ok( $name !== $user->user_login && ! username_exists( $name ), 'a free name' );
liberonda_forms_ok( ! in_array( strtolower( Accounts::username( 'admin', 'x@example.test' ) ), array( 'admin', 'administrator', 'root' ), true ), 'not one that misleads' );
liberonda_forms_ok( validate_username( Accounts::username( '<script>', 'è@example.test' ) ), 'always a valid one' );

require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( array_filter( $users ) as $n ) {
	wp_delete_user( $n );
}
liberonda_forms_done();
