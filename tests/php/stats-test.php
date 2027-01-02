<?php
/**
 * Statistics: what is counted, what is not, and the numbers made of it.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Stats;
use Liberonda\Forms\Stats\Download;
use Liberonda\Forms\Stats\Figures;
use Liberonda\Forms\Stats\Store;
use Liberonda\Forms\Stats\Visit;
use Liberonda\Forms\Submission;

global $wpdb;

$settings = get_option( 'liberonda_forms_settings' );
Settings::save( array( 'stats' => array( 'enabled' => true, 'keep_days' => 730 ) ) );
$person = get_current_user_id();
$chrome = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
$phone  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1';
$today  = wp_date( 'Y-m-d' );

$_SERVER['HTTP_USER_AGENT'] = $chrome;
$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
wp_set_current_user( 0 );

$doc = array(
	'title'  => 'Stats test',
	'fields' => array(
		array( 'type' => 'text', 'key' => 'who', 'label' => 'Your name' ),
		array( 'type' => 'page', 'key' => 'two', 'label' => 'More' ),
		array( 'type' => 'textarea', 'key' => 'why', 'label' => 'Why' ),
	),
);
$id  = liberonda_forms_make( $doc, true );
$n   = static function ( $kind, $item = '', $form = 0 ) use ( $id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(n) FROM %i WHERE form_id = %d AND kind = %s AND item = %s', Install::table( 'stats' ), $form ? $form : $id, $kind, $item ) );
};
$see = static function ( array $what, $form = 0 ) use ( $id ) {
	return liberonda_forms_rest( 'POST', '/seen', $what + array( 'token' => Submission::token( $form ? $form : $id ) ) );
};

// The public route.
list( $status, $body ) = $see( array( 'view' => 1, 'path' => '/contact/ada-lovelace/', 'ref' => 'www.example.org', 'lang' => 'xx_XX', 'pages' => array( '', 'nowhere' ) ) );
liberonda_forms_eq( 200, $status, 'the route answers' );
liberonda_forms_eq( 1, $n( 'view' ), 'a view' );
liberonda_forms_eq( 1, $n( 'view_device', 'computer' ), 'its device' );
liberonda_forms_eq( 1, $n( 'view_source', '/contact' ), 'only the first part of the path' );
liberonda_forms_eq( 1, $n( 'view_ref', 'example.org' ), 'only the host' );
liberonda_forms_eq( 1, $n( 'view_lang', Forms::get( $id )['doc']['language'] ), 'an unknown language is the main one' );
liberonda_forms_eq( 1, $n( 'page' ), 'the first page' );
liberonda_forms_eq( 0, $n( 'page', 'nowhere' ), 'no page that is not there' );
$see( array( 'start' => 1, 'pages' => array( 'two' ) ) );
$see( array( 'left' => array( 'field' => 'why', 'page' => 'two' ) ) );
liberonda_forms_eq( array( 1, 1, 1, 1 ), array( $n( 'start' ), $n( 'page', 'two' ), $n( 'last', 'why' ), $n( 'last_page', 'two' ) ), 'start, page and leave' );
$see( array( 'back' => array( 'field' => 'why', 'page' => 'two' ) ) );
$see( array( 'back' => array( 'field' => 'why', 'page' => 'two' ) ) );
liberonda_forms_eq( 0, $n( 'last', 'why' ), 'taken back, and never below zero' );
$see( array( 'left' => array( 'field' => 'secret' ) ) );
liberonda_forms_eq( 0, $n( 'last', 'secret' ), 'no field that is not there' );

list( $status, $same ) = liberonda_forms_rest( 'POST', '/seen', array( 'view' => 1, 'token' => 'made.up' ) );
liberonda_forms_eq( array( 200, $body ), array( $status, $same ), 'a bad token gets the same answer' );
liberonda_forms_eq( 1, $n( 'view' ), 'and counts nothing' );
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
$see( array( 'view' => 1 ) );
liberonda_forms_eq( 1, $n( 'view' ), 'no program' );
$_SERVER['HTTP_USER_AGENT'] = $chrome;
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );
$see( array( 'view' => 1 ) );
liberonda_forms_eq( 1, $n( 'view' ), 'nobody who manages forms' );
wp_set_current_user( 0 );
$skip = static function () {
	return true;
};
add_filter( 'liberonda_forms_stats_skip', $skip );
$see( array( 'view' => 1 ) );
liberonda_forms_eq( 1, $n( 'view' ), 'the filter leaves out' );
remove_filter( 'liberonda_forms_stats_skip', $skip );

// Switches.
$off = liberonda_forms_make( array( 'title' => 'Stats off', 'settings' => array( 'stats' => array( 'enabled' => false ) ) ) + $doc, true );
$see( array( 'view' => 1 ), $off );
liberonda_forms_eq( 0, $n( 'view', '', $off ), 'a form that is left out' );
liberonda_forms_ok( ! Stats::on( Forms::published( $off ) ) && Stats::on( Forms::published( $id ) ), 'on by default' );
Settings::save( array( 'stats' => array( 'enabled' => false ) ) );
$see( array( 'view' => 1 ) );
liberonda_forms_eq( 1, $n( 'view' ), 'the switch of the site' );
Settings::save( array( 'stats' => array( 'enabled' => true ) ) );

// Made-up numbers.
Store::add( $id, $today, array( array( 'view_ref', 'b.example' ) ) );
$slot = substr( Liberonda\Forms\Spam\Counter::hash( 'stats|' . $id . '|' . Liberonda\Forms\Spam\Counter::network( '203.0.113.7' ) ), 0, 2 );
$wpdb->query( $wpdb->prepare( "UPDATE %i SET n = %d WHERE form_id = %d AND kind = 'guard' AND item = %s", Install::table( 'stats' ), Store::QUIET, $id, $slot ) );
$see( array( 'view' => 1 ) );
liberonda_forms_eq( 1, $n( 'view' ), 'one network cannot go on for ever' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE form_id = %d AND kind = 'guard'", Install::table( 'stats' ), $id ) );
for ( $i = 0; $i < Store::ITEMS + 3; $i++ ) {
	Store::add( $off, $today, array( array( 'view_ref', "host$i.example" ) ) );
}
liberonda_forms_eq( 3, $n( 'view_ref', Store::OTHER, $off ), 'after many hosts the rest is one item' );

// Messages.
$entry = static function ( $status, $more = array() ) use ( $id ) {
	$made = Entries::create( $more + array( 'form_id' => $id, 'version' => 1, 'status' => $status, 'lang' => 'en_US', 'data' => array( 'who' => 'Ada' ), 'source_url' => home_url( '/contact/x/' ) ) );
	return Entries::get( is_array( $made ) ? $made['id'] : $made );
};
$live  = Forms::published( $id );
$meta  = array( 'trusted' => false, 'user_agent' => $phone, 'user_id' => 0 );
$post  = array( 'liberonda_forms_stats' => wp_json_encode( array( 't' => 50, 'r' => 'news.example' ) ) );
Stats::finished( $entry( 'new' ), $live, $post, $meta );
liberonda_forms_eq( array( 1, 1, 1, 1, 1 ), array( $n( 'sent' ), $n( 'sent_device', 'phone' ), $n( 'sent_ref', 'news.example' ), $n( 'sent_source', '/contact' ), $n( 'time', '45' ) ), 'a message' );
Stats::finished( $entry( 'new' ), $live, array( 'liberonda_forms_stats' => '[[' ), array( 'trusted' => true ) + $meta );
Stats::finished( $entry( 'new' ), $live, $post, array( 'user_id' => $admins[0]->ID ) + $meta );
$held = $entry( 'quarantine' );
Stats::finished( $held, $live, $post, $meta );
liberonda_forms_eq( 1, $n( 'sent' ), 'not those of code, of a manager or in quarantine' );
Entries::note( $held['id'], 'quarantined', 'event' );
$mail_off = '__return_false';
add_filter( 'pre_wp_mail', $mail_off );
Entries::release( $held['id'] );
liberonda_forms_eq( 2, $n( 'sent' ), 'it counts when it leaves the quarantine' );
Entries::set_status( $held['id'], 'quarantine' );
Entries::release( $held['id'] );
liberonda_forms_eq( 2, $n( 'sent' ), 'once' );
remove_filter( 'pre_wp_mail', $mail_off );

// Small parts.
liberonda_forms_eq( array( 0, 10, 45, 7200 ), array_map( array( Store::class, 'bucket' ), array( 3, 10, 59.9, 100000 ) ), 'steps of the time' );
liberonda_forms_eq( null, Figures::median( array() ), 'no time yet' );
liberonda_forms_eq( 15, Figures::median( array( 10 => 4 ) ), 'the middle of a step' );
liberonda_forms_eq( array( 'phone', 'tablet', 'computer' ), array( Visit::device( $phone ), Visit::device( 'Mozilla/5.0 (Linux; Android 14; SM-X900) Safari' ), Visit::device( $chrome ) ), 'devices' );
liberonda_forms_eq( array( Visit::DIRECT, Visit::DIRECT, Visit::INSIDE ), array( Visit::referrer( '' ), Visit::referrer( 'a b/c' ), Visit::referrer( wp_parse_url( home_url(), PHP_URL_HOST ) ) ), 'referrers' );
liberonda_forms_eq( array( null, 100.0, 12.5 ), array( Store::rate( 3, 0 ), (float) Store::rate( 3, 2 ), (float) Store::rate( 1, 8 ) ), 'the rate' );

// The page.
Store::add( $id, Figures::shift( $today, -7 ), array( array( 'view', '' ), array( 'view', '' ) ) );
list( $status ) = liberonda_forms_rest( 'GET', '/admin/statistics' );
liberonda_forms_ok( in_array( $status, array( 401, 403 ), true ), 'not for everyone' );
wp_set_current_user( $admins[0]->ID );
$found = Figures::of( $id, Figures::shift( $today, -6 ), $today );
liberonda_forms_eq( array( 1, 1, 2, 2 ), array( $found['totals']['views'], $found['totals']['starts'], $found['totals']['sent'], $found['past']['views'] ), 'the period and the one before' );
liberonda_forms_eq( 7, count( $found['days'] ), 'every day is there' );
liberonda_forms_eq( array( 1, 1, 1, 2 ), array_column( $found['steps'], 'n' ), 'the steps with the second page' );
liberonda_forms_eq( 'Page 2: More', Figures::pages( $live )[1]['label'], 'pages have names' );
liberonda_forms_eq( 'liberonda_forms_bad_filter', Figures::of( $id, $today, Figures::shift( $today, -1 ) )->get_error_code(), 'days the wrong way round' );
liberonda_forms_eq( 'liberonda_forms_bad_filter', Figures::of( $id, '2000-01-01', $today )->get_error_code(), 'too long' );
liberonda_forms_eq( 'liberonda_forms_not_found', Figures::of( 999999999 )->get_error_code(), 'no such form' );
$lines = Download::visit_lines( $found );
liberonda_forms_eq( 5, count( $lines[1] ), 'the CSV has five columns' );
Store::changed();
$recent = Store::recent();
liberonda_forms_ok( isset( $recent[ $id ] ) && 3 === $recent[ $id ]['views'] && 66.7 === (float) $recent[ $id ]['rate'], 'the list of forms knows the rate' );

// Retention, and the end.
Store::add( $id, '2001-01-01', array( array( 'view', '' ), array( 'guard', 'aa' ) ) );
Store::add( $id, Figures::shift( $today, -1 ), array( array( 'guard', 'bb' ), array( 'view', '' ) ) );
Settings::save( array( 'stats' => array( 'keep_days' => 0 ) ) );
Store::cleanup();
$old = static function ( $day, $kind ) use ( $id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d AND day = %s AND kind = %s', Install::table( 'stats' ), $id, $day, $kind ) );
};
liberonda_forms_eq( array( 1, 0, 0 ), array( $old( '2001-01-01', 'view' ), $old( '2001-01-01', 'guard' ), $old( Figures::shift( $today, -1 ), 'guard' ) ), '0 keeps the numbers, never the counters of networks' );
Forms::delete( $off );
liberonda_forms_eq( 0, $n( 'view_ref', 'host1.example', $off ), 'the numbers go with the form' );

wp_set_current_user( $person );
false === $settings ? delete_option( 'liberonda_forms_settings' ) : update_option( 'liberonda_forms_settings', $settings );
liberonda_forms_done();
