<?php
/**
 * What the review for WordPress.org found: shortcodes in stored answers, numbers an assistant may
 * not give, notices nobody signed, routes with no capability.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Abilities_Forms;
use Liberonda\Forms\After\Approval;
use Liberonda\Forms\After\Front_Entries;
use Liberonda\Forms\Integration_Settings;
use Liberonda\Forms\Integrations;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Services\Library;
use Liberonda\Forms\Spam\Counter;

global $wpdb;
$p = $wpdb->prefix . 'liberonda_forms_';

/* Neither a stored answer nor the search term is left where WordPress would run it as a shortcode. */

$form = liberonda_forms_make(
	array(
		'title'    => 'Seal test',
		'fields'   => array( array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ) ),
		'settings' => array( 'front' => array( 'enabled' => true, 'public' => true, 'fields' => array( 'name' ) ) ),
	),
	true
);
$now  = current_time( 'mysql', true );
$data = array( 'name' => '[gallery ids=1]' );
$wpdb->insert( $p . 'entries', array( 'form_id' => $form, 'version' => 1, 'source_url' => '', 'spam_reasons' => '[]', 'status' => 'new', 'data' => wp_json_encode( $data ), 'created_at' => $now, 'updated_at' => $now ) );
$entry = (int) $wpdb->insert_id;
$wpdb->insert( $p . 'values', array( 'entry_id' => $entry, 'form_id' => $form, 'field_key' => 'name', 'value' => $data['name'], 'text_value' => '' ) );
Approval::wait( $entry );
Approval::decide( $entry, 'approved' );

$html = Front_Entries::shortcode( array( 'form' => $form, 'view' => 'public' ) );
liberonda_forms_ok( false !== strpos( $html, 'gallery' ), 'the answer is on the page' );
liberonda_forms_ok( false === strpos( $html, '[gallery' ), 'the shortcode [liberonda_forms_entries] seals it' );
$html = Front_Entries::render_block( array( 'formId' => $form, 'view' => 'public' ) );
liberonda_forms_ok( false !== strpos( $html, 'gallery' ) && false === strpos( $html, '[gallery' ), 'and so does the block' );
preg_match( '/id="(liberonda_forms_e\d+p)"/', $html, $found );
$_GET[ $found[1] . 'q' ] = '[audio]';
$html                    = Front_Entries::shortcode( array( 'form' => $form, 'view' => 'public' ) );
liberonda_forms_ok( false !== strpos( $html, 'audio' ), 'the search term is in its box' );
liberonda_forms_ok( false === strpos( $html, '[audio' ), 'the shortcode seals it' );
$html = Front_Entries::render_block( array( 'formId' => $form, 'view' => 'public' ) );
liberonda_forms_ok( false !== strpos( $html, 'audio' ) && false === strpos( $html, '[audio' ), 'and so does the block' );
unset( $_GET[ $found[1] . 'q' ] );

/* The numbers of entries are for those who may read entries. */

$login = 'sec' . strtolower( wp_generate_password( 8, false ) );
$user  = wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password( 24 ), 'user_email' => "$login@example.test", 'role' => 'subscriber' ) );
( new WP_User( $user ) )->add_cap( 'liberonda_forms_manage_forms' );
wp_set_current_user( $user );
$out = Abilities_Forms::statistics( array( 'id' => $form ) );
liberonda_forms_ok( is_wp_error( $out ) && 403 === $out->get_error_data()['status'], 'managing forms is not reading entries' );
liberonda_forms_ok( ! isset( Abilities_Forms::show( array( 'id' => $form ) )['entries'] ), 'get-form does not count them' );
$listed = Abilities_Forms::index( array( 'search' => 'Seal test' ) );
liberonda_forms_ok( $listed['items'] && ! isset( $listed['items'][0]['entries'] ), 'nor does list-forms' );
( new WP_User( $user ) )->add_cap( 'liberonda_forms_read_entries' );
wp_set_current_user( 0 );
wp_set_current_user( $user );
$out = Abilities_Forms::statistics( array( 'id' => $form ) );
liberonda_forms_ok( ! is_wp_error( $out ) && isset( $out['statuses'] ), 'with both, the numbers are given' );
wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );

/* A route added without saying who may call it is closed; "anyone" is said in words. */

add_action(
	'rest_api_init',
	static function () {
		Rest::route( '/security-test/forgotten', 'GET', '__return_true', '' );
		Rest::route( '/security-test/open', 'GET', '__return_true', Rest::ANYONE );
	}
);
$GLOBALS['wp_rest_server'] = null;
liberonda_forms_eq( 401, liberonda_forms_rest( 'GET', '/security-test/forgotten' )[0], 'no capability named, nobody gets in' );
liberonda_forms_eq( 200, liberonda_forms_rest( 'GET', '/security-test/open' )[0], 'a public route is public' );

/* Ids that nobody here made cannot be used to make the site call the provider without end. */

$calls = 0;
add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) use ( &$calls ) {
		$calls += false !== strpos( $url, 'mollie.com' ) ? 1 : 0;
		return array( 'response' => array( 'code' => 404, 'message' => '' ), 'headers' => array(), 'body' => '{}', 'cookies' => array(), 'filename' => null );
	},
	1,
	3
);
$option = Integrations::OPTION . 'mollie';
$before = get_option( $option );
$fields = Integration_Settings::schema( Library::find( 'mollie' ), 'site_settings' );
update_option( $option, Integration_Settings::sealed( $fields, array( 'mode' => 'test', 'test_secret' => 'test_abcdefgh12345678' ) ), false );
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
$counter                = 'mnu' . Counter::hash( Counter::network( Counter::client_ip() ) );
delete_transient( 'liberonda_forms_r_' . $counter );
$status = 0;
for ( $i = 0; $i < 40; $i++ ) {
	$request = new WP_REST_Request( 'POST', '/liberonda-forms/v1/pay/hook/mollie' );
	$request->set_body_params( array( 'id' => 'tr_nobody' . $i ) );
	$status = rest_do_request( $request )->get_status();
}
liberonda_forms_eq( 30, $calls, 'Mollie is asked about thirty unknown ids in an hour, not more' );
liberonda_forms_eq( 503, $status, 'then it is told to send again later' );
delete_transient( 'liberonda_forms_r_' . $counter );
false === $before ? delete_option( $option ) : update_option( $option, $before, false );
$wpdb->delete( $p . 'entries', array( 'id' => $entry ) );
$wpdb->delete( $p . 'values', array( 'entry_id' => $entry ) );

liberonda_forms_done();
