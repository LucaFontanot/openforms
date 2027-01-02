<?php
/**
 * Limits of a form: hours, numbers, people, password, places and the waiting list.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Form_Check;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Restrictions;
use Liberonda\Forms\Restrictions\Addresses;
use Liberonda\Forms\Restrictions\Clock;
use Liberonda\Forms\Restrictions\Group;
use Liberonda\Forms\Restrictions\Password;
use Liberonda\Forms\Restrictions\Waiting;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Translations;

// Nothing leaves the site, and its time zone is ours while the test runs.
add_filter( 'pre_wp_mail', '__return_true' );
add_filter(
	'pre_option_timezone_string',
	static function () {
		return 'Europe/Rome';
	}
);
add_filter(
	'pre_option_start_of_week',
	static function () {
		return '1';
	}
);

$calm = static function () {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
	wp_cache_flush();
};
$make = static function ( array $limits, array $more = array(), array $limit = array() ) {
	return liberonda_forms_make(
		$more + array(
			'title'    => 'Limits test ' . wp_generate_password( 6, false ),
			'fields'   => array(
				array( 'key' => 'mail', 'type' => 'email', 'label' => 'E-mail' ),
				array( 'key' => 'born', 'type' => 'date', 'label' => 'Born' ),
				array( 'key' => 'shift', 'type' => 'radio', 'label' => 'Shift', 'options' => array( array( 'value' => 'am', 'label' => 'Morning' ), array( 'value' => 'pm', 'label' => 'Evening' ) ) ),
			),
			'settings' => array( 'limits' => $limits, 'limit' => $limit ),
		),
		true
	);
};
$send = static function ( $id, array $values, array $post = array(), array $meta = array() ) use ( $calm ) {
	$calm();
	return Submission::process(
		$id,
		$post + array(
			'liberonda_forms_form'    => (string) $id,
			'liberonda_forms'         => $values,
			'liberonda_forms_token'   => Submission::token( $id ),
			'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
		),
		$meta + array(
			'js'         => true,
			'ip'         => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.7',
			'user_agent' => 'test',
			'source_url' => home_url( '/contact/' ),
			'user_id'    => 0,
		)
	);
};
$rome = static function ( $text ) {
	return ( new DateTimeImmutable( $text, new DateTimeZone( 'Europe/Rome' ) ) )->getTimestamp();
};

// Cleaning.
$clean = Group::clean( array() );
liberonda_forms_eq( $clean, Group::clean( $clean ), 'the group accepts its own result' );
$dirty = Group::clean(
	array(
		'hours'    => array( 'enabled' => '1', 'days' => array( 'mon' => array( array( 'from' => '9:00', 'to' => '18:00' ), array( 'from' => '22:00', 'to' => '24:00' ), 'x' ) ), 'closed' => array( '2027-02-30', '12-25', '2027-12-26' ) ),
		'password' => array( 'enabled' => true, 'hash' => 'plain' ),
		'emails'   => array( 'mode' => 'only', 'list' => "@Example.com\n*.sub.example.org, a@b.example nonsense" ),
		'links'    => array( 'late' => array( 'to' => 'url', 'url' => 'javascript:alert(1)' ) ),
		'places'   => array( array( 'field' => 'shift', 'options' => array( array( 'value' => 'am', 'places' => '0' ), array( 'value' => 'pm', 'places' => '' ) ) ) ),
	)
);
liberonda_forms_eq( array( array( 'from' => '22:00', 'to' => '00:00' ) ), $dirty['hours']['days']['mon'], 'hours that cannot be read go, midnight is 00:00' );
liberonda_forms_eq( array( '12-25', '2027-12-26' ), $dirty['hours']['closed'], 'only days that exist' );
liberonda_forms_eq( '', $dirty['password']['hash'], 'a password in clear never stays' );
liberonda_forms_eq( array( 'example.com', 'sub.example.org', 'a@b.example' ), $dirty['emails']['list'], 'addresses and domains' );
liberonda_forms_eq( '', $dirty['links']['late']['url'], 'no javascript: address' );
liberonda_forms_eq( array( array( 'value' => 'am', 'places' => 0 ) ), $dirty['places'][0]['options'], 'zero places is a limit, an empty box is none' );

// Hours. 2027-01-04 is a Monday.
$hours            = $clean['hours'];
$hours['enabled'] = true;
$hours['days']['mon'] = array( array( 'from' => '09:00', 'to' => '13:00' ), array( 'from' => '15:00', 'to' => '18:00' ) );
$hours['days']['fri'] = array( array( 'from' => '22:00', 'to' => '02:00' ) );
liberonda_forms_eq( array( 'open' => true, 'until' => $rome( '2027-01-04 13:00' ) ), Clock::hours( $hours, $rome( '2027-01-04 09:00' ) ), 'open from the first minute' );
liberonda_forms_eq( array( 'open' => false, 'until' => $rome( '2027-01-04 15:00' ) ), Clock::hours( $hours, $rome( '2027-01-04 13:00' ) ), 'closed at the last one, and when it opens' );
liberonda_forms_eq( array( 'open' => true, 'until' => $rome( '2027-01-09 02:00' ) ), Clock::hours( $hours, $rome( '2027-01-09 01:30' ) ), 'after midnight the hours of the day before count' );
liberonda_forms_eq( array( 'open' => false, 'until' => $rome( '2027-01-11 09:00' ) ), Clock::hours( $hours, $rome( '2027-01-09 02:00' ) ), 'until Monday' );
$hours['closed'] = array( '2027-01-08', '01-11' );
liberonda_forms_eq( false, Clock::hours( $hours, $rome( '2027-01-09 01:30' ) )['open'], 'a closed day takes its night with it' );
liberonda_forms_eq( $rome( '2027-01-15 22:00' ), Clock::opening( $hours, $rome( '2027-01-09 03:00' ) ), 'closed days are skipped' );
$hours['closed'] = array();
// The clocks go forward on 2027-03-28 at 2, and back on 2027-10-31 at 3.
$hours['days']['sun'] = array( array( 'from' => '01:00', 'to' => '09:00' ) );
liberonda_forms_eq( 7 * HOUR_IN_SECONDS, $rome( '2027-03-28 09:00' ) - $rome( '2027-03-28 01:00' ), 'a short night' );
liberonda_forms_eq( array( 'open' => true, 'until' => $rome( '2027-03-28 09:00' ) ), Clock::hours( $hours, $rome( '2027-03-28 03:30' ) ), 'nine stays nine in spring' );
liberonda_forms_eq( array( 'open' => true, 'until' => $rome( '2027-10-31 09:00' ) ), Clock::hours( $hours, $rome( '2027-10-31 08:59' ) ), 'and in autumn' );
foreach ( Group::DAYS as $day ) {
	$hours['days'][ $day ] = array( array( 'from' => '00:00', 'to' => '00:00' ) );
}
liberonda_forms_eq( array( 'open' => true, 'until' => 0 ), Clock::hours( $hours, $rome( '2027-01-06 12:00' ) ), 'always open has no end' );
$hours['days'] = $clean['hours']['days'];
liberonda_forms_eq( array( 'open' => false, 'until' => 0 ), Clock::hours( $hours, $rome( '2027-01-06 12:00' ) ), 'no hours: never open' );

// Periods and ages.
liberonda_forms_eq( $rome( '2027-01-04' ), Clock::start( 'week', $rome( '2027-01-10 23:59' ) ), 'the week starts on the day of the site' );
liberonda_forms_eq( $rome( '2027-04-01' ), Clock::end( 'month', $rome( '2027-03-28 12:00' ) ), 'the end of a month with a short day' );
liberonda_forms_eq( array( 17, 18, null, null ), array( Clock::age( '2009-01-05', $rome( '2027-01-04 23:59' ) ), Clock::age( '2009-01-05', $rome( '2027-01-05 00:01' ) ), Clock::age( '2030-01-01', $rome( '2027-01-05' ) ), Clock::age( 'x', 0 ) ), 'the age changes on the birthday' );
liberonda_forms_eq( array( true, true, true, false, false ), array( Addresses::listed( 'A@Example.com', array( 'example.com' ) ), Addresses::listed( 'a@mail.example.com', array( 'example.com' ) ), Addresses::listed( 'a@b.example', array( 'a@b.example' ) ), Addresses::listed( 'a@notexample.com', array( 'example.com' ) ), Addresses::listed( 'c@b.example', array( 'a@b.example' ) ) ), 'addresses, domains and what is under them' );

// The server refuses, whatever the page showed.
$clock = null;
$tell  = static function ( $now ) use ( &$clock ) {
	return null === $clock ? $now : $clock;
};
add_filter( 'liberonda_forms_now', $tell );
$id    = $make( array( 'hours' => array( 'enabled' => true, 'days' => array( 'mon' => array( array( 'from' => '09:00', 'to' => '18:00' ) ) ) ), 'hours_message' => 'Come back on Monday.' ) );
$clock = $rome( '2027-01-05 10:00' );
$r     = $send( $id, array( 'mail' => 'a@example.com' ) );
liberonda_forms_eq( array( 'error', 'Come back on Monday.' ), array( $r['status'], $r['message'] ), 'outside the hours' );
liberonda_forms_ok( false !== strpos( Renderer::form( $id ), 'Come back on Monday.' ) && false === strpos( Renderer::form( $id ), '<form' ), 'the page says so, without a form' );
$clock = $rome( '2027-01-04 10:00' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com' ) )['status'], 'inside the hours' );
$clock = null;

$id = $make( array( 'counts' => array( 'day' => 1 ) ) );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com' ) )['status'], 'the first of the day' );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'b@example.com' ) )['status'], 'the second is too many' );
$clock = time() + 2 * DAY_IN_SECONDS;
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'b@example.com' ) )['status'], 'another day is a new count' );
$clock = null;

$id = $make( array( 'person' => array( 'by' => 'field', 'field' => 'mail' ) ) );
$send( $id, array( 'mail' => 'a@example.com' ) );
$r = $send( $id, array( 'mail' => 'a@example.com', 'shift' => 'am' ) );
liberonda_forms_eq( array( 'invalid', array( 'mail' ) ), array( $r['status'], array_keys( $r['errors'] ) ), 'the same person again' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'b@example.com' ) )['status'], 'another person' );

$id   = $make( array( 'person' => array( 'by' => 'browser' ) ) );
$mine = array( 'liberonda_forms_browser' => str_repeat( 'ab12', 8 ) );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com' ), $mine )['status'], 'the first from a browser' );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'b@example.com' ), $mine )['status'], 'the second' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'c@example.com' ) )['status'], 'a browser without a number enters' );

$user = wp_insert_user( array( 'user_login' => 'lbf-limits-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$id   = $make( array( 'person' => array( 'by' => 'account' ), 'access' => array( 'who' => 'roles', 'roles' => array( 'subscriber' ) ) ) );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'a@example.com' ) )['status'], 'nobody is logged in' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com' ), array(), array( 'user_id' => $user ) )['status'], 'the role may' );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'b@example.com' ), array(), array( 'user_id' => $user ) )['status'], 'once' );
$id = $make( array( 'access' => array( 'who' => 'roles', 'roles' => array( 'editor' ) ) ) );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'a@example.com' ), array(), array( 'user_id' => $user ) )['status'], 'another role' );
$id = $make( array( 'access' => array( 'who' => 'out' ) ) );
liberonda_forms_eq( array( 'ok', 'error' ), array( $send( $id, array( 'mail' => 'a@example.com' ) )['status'], $send( $id, array( 'mail' => 'b@example.com' ), array(), array( 'user_id' => $user ) )['status'] ), 'only who is not logged in' );

$id = $make( array( 'age' => array( 'field' => 'born', 'min' => 18 ), 'emails' => array( 'mode' => 'not', 'list' => array( 'bad.example' ) ) ) );
$r  = $send( $id, array( 'mail' => 'x@bad.example', 'born' => ( (int) gmdate( 'Y' ) - 10 ) . '-01-01' ) );
liberonda_forms_ok( 'invalid' === $r['status'] && isset( $r['errors']['mail'], $r['errors']['born'] ) && false !== strpos( $r['errors']['born']['message'], '18' ), 'too young, and an address that is refused' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'x@good.example', 'born' => '1980-01-01' ) )['status'], 'an adult with another address' );

// Country: only when the site tells.
$id = $make( array( 'countries' => array( 'mode' => 'only', 'list' => array( 'IT' ) ) ) );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com' ) )['status'], 'an unknown country enters' );
$from = static function () {
	return 'FR';
};
add_filter( 'liberonda_forms_visitor_country', $from );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'b@example.com' ) )['status'], 'another country does not' );
remove_filter( 'liberonda_forms_visitor_country', $from );

// Password.
$word = wp_generate_password( 90, false );
$hash = Password::hash( $word );
liberonda_forms_ok( Password::is_hash( $hash ), 'the hash is one of ours' );
$calm();
liberonda_forms_eq( array( 'ok', 'wrong' ), array( Password::check( 1, $hash, $word, '81.2.69.5' ), Password::check( 1, $hash, substr( $word, 0, 80 ), '81.2.69.5' ) ), 'the whole password counts, past 72 bytes too' );
for ( $i = 0; $i < Password::TRIES; $i++ ) {
	$said = Password::check( 1, $hash, 'no', '81.2.69.6' );
}
liberonda_forms_eq( array( 'wrong', 'wait', 'ok' ), array( $said, Password::check( 1, $hash, $word, '81.2.69.6' ), Password::check( 1, $hash, $word, '81.2.69.5' ) ), 'many attempts from one network wait, others do not' );
$id = $make( array( 'password' => array( 'enabled' => true, 'hash' => $hash ) ) );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'a@example.com' ) )['status'], 'without the signed value' );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'a@example.com' ), array( 'liberonda_forms_pass' => Password::token( $id + 1, $hash ) ) )['status'], 'with that of another form' );
liberonda_forms_eq( 'error', $send( $id, array( 'mail' => 'a@example.com' ), array( 'liberonda_forms_pass' => Password::token( $id, Password::hash( 'old' ) ) ) )['status'], 'with that of an old password' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com' ), array( 'liberonda_forms_pass' => Password::token( $id, $hash ) ) )['status'], 'with it' );
$html = Renderer::form( $id );
liberonda_forms_ok( false !== strpos( $html, 'name="liberonda_forms_word"' ) && false === strpos( $html, 'name="liberonda_forms[mail]"' ) && false === strpos( $html, $hash ), 'the page asks for it, shows no field and no hash' );
$copy = Forms::duplicate( $id );
$GLOBALS['liberonda_forms_test']['forms'][] = $copy;
$doc  = Forms::get( $copy )['doc'];
liberonda_forms_eq( array( true, '' ), array( $doc['settings']['limits']['password']['enabled'], $doc['settings']['limits']['password']['hash'] ), 'a copy asks for a password and has none yet' );
liberonda_forms_ok( in_array( 'limits_password', array_column( Form_Check::issues( $doc ), 'code' ), true ), 'and cannot be published like that' );

// Places and the waiting list.
$mails = array(
	array( 'id' => 'n1', 'enabled' => true, 'to' => array( 'owner@example.com' ), 'subject' => 'Sent', 'message' => 'x', 'event' => 'sent' ),
	array( 'id' => 'n2', 'enabled' => true, 'to' => array( 'owner@example.com' ), 'subject' => 'Waiting', 'message' => 'x', 'event' => 'waiting' ),
	array( 'id' => 'n3', 'enabled' => true, 'to' => array( 'owner@example.com' ), 'subject' => 'Placed', 'message' => 'x', 'event' => 'placed' ),
);
$subjects = static function ( $entry ) {
	global $wpdb;
	$list = $wpdb->get_col( $wpdb->prepare( 'SELECT subject FROM %i WHERE entry_id = %d ORDER BY subject', Install::table( 'mail' ), $entry ) );
	return $list;
};
$places = static function ( $waiting, $count = 1 ) {
	return array( 'places' => array( array( 'field' => 'shift', 'waiting' => $waiting, 'show' => true, 'options' => array( array( 'value' => 'am', 'places' => $count ) ) ) ), 'waiting_message' => 'You are on the list.' );
};
$id = $make( $places( 'off' ) );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'a@example.com', 'shift' => 'am' ) )['status'], 'the only place' );
$r = $send( $id, array( 'mail' => 'b@example.com', 'shift' => 'am' ) );
liberonda_forms_eq( array( 'invalid', array( 'shift' ) ), array( $r['status'], array_keys( $r['errors'] ) ), 'no place left' );
liberonda_forms_eq( 'ok', $send( $id, array( 'mail' => 'b@example.com', 'shift' => 'pm' ) )['status'], 'a choice without a limit' );
list( $status, $live ) = liberonda_forms_rest( 'GET', '/limits/' . $id );
liberonda_forms_eq( array( 200, '', array( array( 'am', 'full', false ) ) ), array( $status, $live['reason'], $live['places']['shift'] ), 'the public route' );

$id     = $make( $places( 'auto' ), array( 'notifications' => $mails ) );
$first  = $send( $id, array( 'mail' => 'a@example.com', 'shift' => 'am' ) )['_entry'];
$answer = $send( $id, array( 'mail' => 'b@example.com', 'shift' => 'am' ) );
$second = $answer['_entry'];
$third  = $send( $id, array( 'mail' => 'c@example.com', 'shift' => 'am' ) )['_entry'];
liberonda_forms_ok( false !== strpos( $answer['confirmation']['html'], 'You are on the list.' ), 'the visitor is told' );
liberonda_forms_eq( array( array( 'Sent' ), array( 'Waiting' ) ), array( $subjects( $first ), $subjects( $second ) ), 'the e-mails of who waits wait too' );
liberonda_forms_eq( array( 1, 2 ), array( Waiting::about( Entries::get( $second ) )['place'], Waiting::about( Entries::get( $third ) )['place'] ), 'the order of the list' );
liberonda_forms_eq( array(), Waiting::fill( $id ), 'nobody moves while it is full' );
Entries::set_status( $first, 'trash' );
liberonda_forms_eq( array( $second ), Waiting::fill( $id ), 'the next one gets the place' );
liberonda_forms_eq( array( 'Placed', 'Sent', 'Waiting' ), $subjects( $second ), 'and the e-mails leave, once' );
liberonda_forms_eq( array( false, true ), array( Waiting::has( $second ), Waiting::has( $third ) ), 'one place, one person' );
Entries::set_status( $first, 'new' );
liberonda_forms_eq( false, Waiting::has( $first ), 'who had a place and comes back from the bin keeps it' );
liberonda_forms_eq( array( $third ), array_column( Entries::query( array( 'form' => $id, 'waiting' => 1 ) )['items'], 'id' ), 'the list of who waits' );
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
liberonda_forms_eq( array( 200, 409 ), array( liberonda_forms_rest( 'POST', "/admin/entries/$third/place", array() )[0], liberonda_forms_rest( 'POST', "/admin/entries/$third/place", array() )[0] ), 'the owner gives one more place, once' );
liberonda_forms_eq( array( 'Placed', 'Sent', 'Waiting' ), $subjects( $third ), 'its e-mails leave' );
list( $status, $made ) = liberonda_forms_rest( 'POST', '/admin/limits/password', array( 'password' => 'secret' ) );
liberonda_forms_ok( 200 === $status && Password::is_hash( $made['hash'] ), 'the panel gets a hash' );
wp_set_current_user( $user );
liberonda_forms_eq( 403, liberonda_forms_rest( 'POST', '/admin/limits/password', array( 'password' => 'secret' ) )[0], 'others do not' );
wp_set_current_user( 0 );
Entries::delete( $third );
global $wpdb;
liberonda_forms_eq( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id = %d', Install::table( 'marks' ), $third ) ), 'a deleted entry leaves no mark' );

$id = $make( $places( 'hand' ) );
$a  = $send( $id, array( 'mail' => 'a@example.com', 'shift' => 'am' ) )['_entry'];
$b  = $send( $id, array( 'mail' => 'b@example.com', 'shift' => 'am' ) )['_entry'];
Entries::set_status( $a, 'trash' );
liberonda_forms_eq( array(), Waiting::fill( $id ), 'by hand nobody moves by themselves' );
liberonda_forms_eq( true, Waiting::about( Entries::get( $b ) )['free'], 'but the page of the entry says there is room' );
$c = $send( $id, array( 'mail' => 'c@example.com', 'shift' => 'am' ) )['_entry'];
liberonda_forms_eq( true, Waiting::has( $c ), 'nobody passes in front of who waits' );

// What the anti-bot holds back takes no place, and its visitor reads the same answer as the others.
$robot = array( 'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => true, 'keys' => 0, 'pointer' => 0, 'paste' => 0, 'ms' => 50 ) ) );
$id    = $make( $places( 'auto' ), array( 'notifications' => $mails ) );
$held  = $send( $id, array( 'mail' => 'r@example.com', 'shift' => 'am' ), $robot )['_entry'];
liberonda_forms_eq( 'quarantine', Entries::get( $held )['status'], 'a program is held back' );
$a     = $send( $id, array( 'mail' => 'a@example.com', 'shift' => 'am' ) )['_entry'];
liberonda_forms_eq( false, Waiting::has( $a ), 'and leaves the place to a person' );
$quiet = $send( $id, array( 'mail' => 's@example.com', 'shift' => 'am' ), $robot );
liberonda_forms_ok( false !== strpos( $quiet['confirmation']['html'], 'You are on the list.' ), 'when all is taken it is told so too' );
liberonda_forms_eq( array( array(), array() ), array( $subjects( $held ), $subjects( $quiet['_entry'] ) ), 'no e-mail leaves for either' );
Entries::set_status( $a, 'trash' );
liberonda_forms_eq( array(), Waiting::fill( $id ), 'nobody in quarantine gets a free place' );
Entries::set_status( $a, 'new' );
Entries::set_status( $held, 'new' );
liberonda_forms_eq( true, Waiting::has( $held ), 'released when the place is gone, it goes on the list' );

// What leaves the form, its texts and the check.
$doc  = Schema::sanitize( array( 'settings' => array( 'limits' => array( 'password' => array( 'enabled' => true, 'hash' => $hash ), 'emails' => array( 'mode' => 'only', 'list' => array( 'a@b.example', 'c.example' ) ), 'links' => array( 'late' => array( 'to' => 'form', 'form' => 7 ) ), 'late_message' => '<p>Late</p>', 'late_button' => 'Go' ) ) ) );
$left = array();
$out  = Restrictions::portable( $doc, 'export', $left )['settings']['limits'];
liberonda_forms_eq( array( '', array( 'c.example' ), 'none', array( 'password', 'links', 'emails' ) ), array( $out['password']['hash'], $out['emails']['list'], $out['links']['late']['to'], array_keys( $left ) ), 'a file holds no password, no address of a person and no number of another form' );
$texts = Translations::describe( $doc );
liberonda_forms_eq( array( true, false ), array( $texts['settings.limits.late_message']['html'], $texts['settings.limits.late_button']['html'] ), 'messages and buttons are translated' );
$codes = array_column( Form_Check::issues( Schema::sanitize( array( 'fields' => array( array( 'type' => 'text', 'key' => 'a', 'label' => 'A' ) ), 'settings' => array( 'limits' => array( 'hours' => array( 'enabled' => true ), 'access' => array( 'who' => 'roles' ), 'person' => array( 'by' => 'field', 'field' => 'a' ), 'age' => array( 'min' => 18 ) ) ) ) ) ), 'code' );
liberonda_forms_eq( array(), array_diff( array( 'limits_never', 'limits_roles', 'limits_person', 'limits_age' ), $codes ), 'the check warns' );

remove_filter( 'liberonda_forms_now', $tell );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );
$calm();
liberonda_forms_done();
