<?php
/**
 * Entries on pages: who sees what, who changes what.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\After\Approval;
use Liberonda\Forms\After\Front_Actions;
use Liberonda\Forms\After\Front_Entries;
use Liberonda\Forms\After\Front_Query;
use Liberonda\Forms\Entries;

global $wpdb;
$tag = strtolower( wp_generate_password( 6, false ) );

function front_doc( array $part ) {
	return array(
		'title'    => 'Front test',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name', 'required' => true ),
			array( 'key' => 'town', 'type' => 'text', 'label' => 'Town' ),
			array( 'key' => 'iban', 'type' => 'text', 'label' => 'Account', 'sensitive' => true ),
		),
		'settings' => array( 'front' => $part + array( 'enabled' => true ) ),
	);
}

function front_entry( $form, $user, array $data ) {
	global $wpdb;
	$p   = $wpdb->prefix . 'liberonda_forms_';
	$now = current_time( 'mysql', true );
	$wpdb->insert( $p . 'entries', array( 'form_id' => $form, 'version' => 1, 'source_url' => '', 'spam_reasons' => '[]', 'status' => 'new', 'user_id' => $user, 'data' => wp_json_encode( $data ), 'created_at' => $now, 'updated_at' => $now ) );
	$id = (int) $wpdb->insert_id;
	foreach ( $data as $key => $value ) {
		$wpdb->insert( $p . 'values', array( 'entry_id' => $id, 'form_id' => $form, 'field_key' => $key, 'value' => $value, 'text_value' => '' ) );
	}
	return $id;
}

$ada  = wp_insert_user( array( 'user_login' => "ada$tag", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "ada$tag@example.test", 'role' => 'subscriber' ) );
$bo   = wp_insert_user( array( 'user_login' => "bo$tag", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "bo$tag@example.test", 'role' => 'subscriber' ) );
$form = liberonda_forms_make( front_doc( array( 'own' => true, 'public' => true, 'fields' => array( 'name', 'iban' ), 'search' => true, 'edit' => true, 'edit_fields' => array( 'name', 'iban' ), 'withdraw' => true ) ), true );
$one  = front_entry( $form, $ada, array( 'name' => 'Ada <i>A</i>', 'town' => 'Turin', 'iban' => 'IT60X' ) );
$two  = front_entry( $form, $bo, array( 'name' => 'Bo', 'town' => 'Milan', 'iban' => 'DE89X' ) );
$own  = static function () use ( $form ) {
	return Front_Entries::render( array( 'formId' => $form ) );
};
$all  = static function () use ( $form ) {
	return Front_Entries::render( array( 'formId' => $form, 'view' => 'public' ) );
};

// Off unless the form says so.
$off = liberonda_forms_make( front_doc( array( 'enabled' => false ) ), true );
wp_set_current_user( 0 );
liberonda_forms_eq( '', Front_Entries::render( array( 'formId' => $off ) ), 'a form that shows nothing shows nothing' );
liberonda_forms_eq( '', Front_Entries::render( array( 'formId' => 999999999 ) ), 'nor one that is not there' );

// Everybody: only what was approved, only chosen fields, never a sensitive one.
liberonda_forms_ok( false === strpos( $all(), 'Bo' ), 'nothing before a yes' );
Approval::wait( $two );
Approval::decide( $two, 'approved' );
$html = $all();
liberonda_forms_ok( false !== strpos( $html, 'Bo' ) && false === strpos( $html, 'Ada' ), 'only the approved entry' );
liberonda_forms_ok( false === strpos( $html, 'DE89X' ) && false === strpos( $html, 'Milan' ), 'only chosen answers, a sensitive one never' );
liberonda_forms_eq( 0, Front_Query::find( $form, 0, array( 'name' ), 'Milan', 1, 10 )['total'], 'the search tells nothing about the others' );
liberonda_forms_eq( 1, Front_Query::find( $form, 0, array( 'name' ), 'Bo', 1, 10 )['total'], 'and finds what is shown' );
liberonda_forms_eq( 0, Front_Query::find( $form, 0, array( 'name' ), '%', 1, 10 )['total'], 'a sign of SQL is a letter' );
$none = liberonda_forms_make( front_doc( array( 'public' => true, 'fields' => array() ) ), true );
liberonda_forms_eq( '', Front_Entries::render( array( 'formId' => $none, 'view' => 'public' ) ), 'without chosen fields nothing is public' );

// One's own.
liberonda_forms_ok( false === strpos( $own(), 'Ada' ), 'a visitor has no entries' );
wp_set_current_user( $ada );
$html = $own();
liberonda_forms_ok( false !== strpos( $html, 'Ada &lt;i&gt;' ) && false === strpos( $html, '>Bo<' ), 'each sees their own, escaped' );
liberonda_forms_ok( false === strpos( $html, 'IT60X' ), 'a sensitive answer is not printed even there' );

// Changing: only one's own, only chosen fields.
$_GET['liberonda_forms_edit'] = $two;
liberonda_forms_ok( false === strpos( $own(), 'lbf-entries-edit' ), 'the entry of somebody else does not open' );
$_GET['liberonda_forms_edit'] = $one;
$html = $own();
liberonda_forms_ok( false !== strpos( $html, 'lbf-entries-edit' ) && false === strpos( $html, 'IT60X' ), 'one\'s own does, without the sensitive answer' );
unset( $_GET['liberonda_forms_edit'] );
$set = Front_Entries::allowed( $form );
liberonda_forms_eq( true, Front_Actions::save( Entries::get( $one ), $set, array( 'name' => 'Ada B', 'town' => 'Rome', 'iban' => 'XX', 'status' => 'archived' ) ), 'saved' );
$now = Entries::get( $one );
liberonda_forms_eq( array( 'Ada B', 'Turin', 'IT60X', 'new' ), array( $now['data']['name'], $now['data']['town'], $now['data']['iban'], $now['status'] ), 'only the chosen field changed' );
liberonda_forms_eq( false, Front_Actions::save( $now, $set, array( 'name' => '' ) ), 'a required answer stays required' );

// A public entry that changes waits again.
Approval::wait( $one );
Approval::decide( $one, 'approved' );
wp_set_current_user( $bo );
$second = front_entry( $form, $bo, array( 'name' => 'Second' ) );
Approval::wait( $second );
Approval::decide( $second, 'approved' );
liberonda_forms_ok( false !== strpos( $all(), 'Second' ), 'shown' );
wp_set_current_user( $ada );
liberonda_forms_eq( true, Front_Actions::save( Entries::get( $one ), $set, array( 'name' => 'Ada C' ) ), 'changed after the yes' );
liberonda_forms_eq( 'pending', Approval::state( $one ), 'so it waits again' );
liberonda_forms_ok( false === strpos( $all(), 'Ada C' ), 'and is not public' );

// Also where nothing is public: a yes was for the old answers.
$quiet = liberonda_forms_make( array( 'settings' => array( 'approval' => array( 'enabled' => true ), 'front' => array( 'enabled' => true, 'own' => true, 'public' => false, 'edit' => true, 'edit_fields' => array( 'name', 'link' ) ) ), 'fields' => array( array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ), array( 'key' => 'link', 'type' => 'url', 'label' => 'Link' ) ) ) + front_doc( array() ), true );
$third = front_entry( $quiet, $ada, array( 'name' => 'basic' ) );
Approval::wait( $third );
Approval::decide( $third, 'approved' );
liberonda_forms_eq( false, Front_Actions::save( Entries::get( $third ), Front_Entries::allowed( $quiet ), array( 'name' => 'premium', 'link' => 'no address' ) ), 'a wrong answer is refused' );
liberonda_forms_eq( array( 'approved', 'basic' ), array( Approval::state( $third ), Entries::get( $third )['data']['name'] ), 'and nothing changed' );
wp_set_current_user( 0 );

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
liberonda_forms_ok( ! empty( $admin ), 'there is an administrator' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $ada );
wp_delete_user( $bo );
liberonda_forms_done();
