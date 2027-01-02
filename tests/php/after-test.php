<?php
/**
 * After sending: the screen, the calendar, posts, approval, what the document keeps.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\After\Approval;
use Liberonda\Forms\After\Calendar;
use Liberonda\Forms\After\Downloads;
use Liberonda\Forms\After\Meta_Names;
use Liberonda\Forms\After\Screen;
use Liberonda\Forms\After\State;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
wp_cache_flush();

function after_doc( array $settings = array(), array $confirmation = array() ) {
	return array(
		'title'         => 'After test',
		'fields'        => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'note', 'type' => 'textarea', 'label' => 'Note' ),
			array( 'key' => 'day', 'type' => 'date', 'label' => 'Day' ),
			array( 'key' => 'secret', 'type' => 'text', 'label' => 'Secret', 'sensitive' => true ),
		),
		'settings'      => $settings,
		'confirmations' => array( $confirmation + array( 'id' => 'c1', 'type' => 'message', 'message' => '<p>Thanks</p>' ) ),
	);
}

/** Sends a form and returns { answer, entry }. */
function after_send( $id, array $values ) {
	$post   = array(
		'liberonda_forms_form'    => (string) $id,
		'liberonda_forms'         => $values,
		'liberonda_forms_token'   => Submission::token( $id ),
		'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
	);
	$answer = Submission::process(
		$id,
		$post,
		array(
			'js'         => true,
			'ip'         => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.9',
			'user_agent' => 'test',
			'source_url' => home_url( '/after/' ),
			'user_id'    => 0,
		)
	);
	$list   = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
	return array( $answer, $list['items'] ? Entries::get( $list['items'][0]['id'] ) : null );
}

$good = array( 'name' => 'Ada & <b>Bo</b>', 'email' => 'ada@example.test', 'day' => '2031-02-03', 'secret' => 'hush' );

// Everything is off in a form nobody touched.
$doc = Schema::sanitize( after_doc() );
foreach ( array( 'download', 'pdf', 'calendar', 'account', 'post', 'approval', 'front' ) as $part ) {
	liberonda_forms_eq( false, $doc['settings'][ $part ]['enabled'], "$part is off by default" );
}

// The cleaner: limits, odd types, addresses that run code.
$doc = Schema::sanitize( after_doc( array( 'post' => array( 'enabled' => true, 'status' => 'nonsense', 'meta' => array( array( 'field' => 'name', 'to' => 'wp_capabilities' ), array( 'field' => 'name', 'to' => 'nickname_of' ) ) ) ), array( 'delay' => 9999, 'confetti' => 'yes', 'buttons' => array( array( 'id' => 'b1', 'type' => 'link', 'label' => 'Go', 'url' => 'javascript:alert(1)' ), 'x' ), 'pass' => array( 'name', array() ) ) ) );
$c   = $doc['confirmations'][0];
liberonda_forms_eq( 120, $c['delay'], 'the delay has a limit' );
liberonda_forms_ok( false === strpos( wp_json_encode( $c['buttons'] ), 'javascript' ), 'an address that runs code is thrown away' );
liberonda_forms_eq( array( 'name' ), $c['pass'], 'only keys are passed' );
liberonda_forms_eq( 'pending', $doc['settings']['post']['status'], 'posts wait by default' );
liberonda_forms_ok( false === strpos( wp_json_encode( $doc['settings']['post']['meta'] ), 'capabilities' ), 'a protected name is thrown away' );
liberonda_forms_eq( Schema::sanitize( $doc ), $doc, 'cleaning twice changes nothing' );
foreach ( array( 'wp_capabilities', 'session_tokens', '_edit_lock', 'user_pass', 'liberonda_forms_x', 'my_api_key', "a\nb", '', array() ) as $name ) {
	liberonda_forms_ok( ! Meta_Names::safe( $name ), 'refused: ' . wp_json_encode( $name ) );
}
liberonda_forms_ok( Meta_Names::safe( 'company' ), 'a plain name is accepted' );

// The screen.
$id   = liberonda_forms_make( after_doc( array(), array( 'summary' => true, 'keep' => true, 'confetti' => true, 'buttons' => array( array( 'id' => 'b1', 'type' => 'print', 'label' => '' ), array( 'id' => 'b2', 'type' => 'again', 'label' => 'Once more' ) ) ) ), true );
$sent = after_send( $id, $good );
liberonda_forms_eq( 'ok', $sent[0]['status'], 'sent' );
$html = $sent[0]['confirmation']['html'];
liberonda_forms_ok( false !== strpos( $html, 'Ada &amp; &lt;b&gt;Bo&lt;/b&gt;' ) && false === strpos( $html, '<b>Bo' ), 'answers in the summary are escaped' );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-keep' ) && false !== strpos( $html, 'data-lbf-confetti' ), 'the script is told what to do' );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-print hidden' ), 'the print button waits for the script' );
liberonda_forms_ok( false !== strpos( $html, 'Once more' ), 'words of the owner' );
liberonda_forms_ok( false === strpos( $html, 'hush' ), 'a sensitive answer is not shown' );

// Answers in the address.
$ctx = array( 'doc' => Forms::published( $id ), 'entry' => $sent[1], 'lang' => 'en_US' );
$url = Screen::address( 'https://example.test/x?a=1', array( 'pass' => array( 'name', 'secret', 'nope' ) ), $ctx );
liberonda_forms_ok( 0 === strpos( $url, 'https://example.test/x?a=1&name=Ada' ), 'chosen answers go in the address' );
liberonda_forms_ok( false === strpos( $url, 'hush' ) && false === strpos( $url, '<' ), 'never a sensitive one, never raw' );
liberonda_forms_eq( 'https://{field:name}.test/', Screen::filled( 'https://{field:name}.test/', $ctx ), 'an answer never chooses the host' );

// The calendar.
$id    = liberonda_forms_make( after_doc( array( 'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'title' => 'Visit, {field:name}; now', 'details' => '{field:note}' ) ) ), true );
$sent  = after_send( $id, array( 'note' => "One\nTwo; a, b \\ c\r\nEND:VEVENT\r\nATTACH:file:///x" ) + $good );
$doc   = Forms::published( $id );
$event = Calendar::event( $doc, $sent[1] );
$ics   = Calendar::ics( $event, $sent[1]['id'] );
liberonda_forms_ok( false !== strpos( $ics, "DTSTART;VALUE=DATE:20310203\r\n" ) && false !== strpos( $ics, "DTEND;VALUE=DATE:20310204\r\n" ), 'a day without a time ends the day after' );
$whole = str_replace( "\r\n ", '', $ics );
liberonda_forms_ok( false !== strpos( $whole, 'SUMMARY:Visit\\, Ada' ) && false !== strpos( $whole, '\\; now' ), 'separators are escaped' );
liberonda_forms_ok( false !== strpos( $whole, 'DESCRIPTION:One\\nTwo\\; a\\, b \\\\ c\\nEND:VEVENT\\nATTACH' ), 'so are lines and backslashes' );
liberonda_forms_ok( 1 === preg_match_all( '/^END:VEVENT\r$/m', $ics ) && ! preg_match( '/^ATTACH/m', $ics ), 'an answer adds no line of its own' );
foreach ( explode( "\r\n", $ics ) as $line ) {
	liberonda_forms_ok( strlen( $line ) <= 75 && 1 === preg_match( '//u', $line ), 'lines are folded without cutting a letter' );
}
$bad                = $sent[1];
$bad['data']['day'] = '2031-02-31';
liberonda_forms_eq( null, Calendar::event( $doc, $bad ), 'no event for a day that is not there' );

// Approval: a post that waits, both answers, once each.
$heard = array();
foreach ( array( 'approved', 'rejected' ) as $word ) {
	add_action(
		'liberonda_forms_entry_' . $word,
		static function ( $entry ) use ( &$heard, $word ) {
			$heard[] = array( $word, (int) $entry['id'] );
		}
	);
}
$id   = liberonda_forms_make( after_doc( array( 'post' => array( 'enabled' => true, 'type' => 'post', 'status' => 'publish', 'approve' => true, 'title' => 'By {field:name}', 'content_html' => '<p>{field:name}</p>' ), 'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true ) ) ), true );
$sent = after_send( $id, $good );
$n    = (int) $sent[1]['id'];
$post = get_post( (int) State::read( $n, 'post', 0 ) );
liberonda_forms_eq( 'pending', Approval::state( $n ), 'an entry waits for an answer' );
liberonda_forms_ok( $post && 'pending' === $post->post_status, 'so does its post' );
liberonda_forms_ok( $post && false === strpos( $post->post_content, '<b>' ), 'markup of an answer is only text' );
liberonda_forms_eq( false, Approval::decide( $n, 'maybe' ), 'only yes and no' );
liberonda_forms_eq( true, Approval::decide( $n, 'approved' ), 'accepted' );
liberonda_forms_eq( false, Approval::decide( $n, 'approved' ), 'once' );
liberonda_forms_eq( 'publish', get_post_status( $post->ID ), 'the post is public' );
liberonda_forms_eq( array( array( 'approved', $n ) ), $heard, 'other plugins hear it once' );

// Routes of the panel.
wp_set_current_user( 0 );
liberonda_forms_ok( in_array( liberonda_forms_rest( 'POST', "/admin/entries/$n/decide", array( 'state' => 'rejected' ) )[0], array( 401, 403 ), true ), 'a visitor decides nothing' );
liberonda_forms_ok( in_array( liberonda_forms_rest( 'GET', '/admin/after/vault' )[0], array( 401, 403 ), true ), 'nor reads the state of the folder' );
liberonda_forms_ok( in_array( liberonda_forms_rest( 'POST', '/admin/after/preview', array( 'doc' => array() ) )[0], array( 401, 403 ), true ), 'nor makes documents' );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admin[0]->ID );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', "/admin/entries/$n/decide", array( 'state' => 'rejected' ) )[0], 'an administrator does' );
liberonda_forms_eq( 'rejected', liberonda_forms_rest( 'GET', "/admin/entries/$n" )[1]['after']['approval'], 'and reads it on the entry' );
$own    = liberonda_forms_rest( 'GET', '/admin/after/vault' );
$theirs = liberonda_forms_rest( 'GET', '/admin/after/vault', array( 'of' => 'answers' ) );
liberonda_forms_eq( 200, $theirs[0], 'the folder of the files visitors send is checked too' );
liberonda_forms_ok( $own[1]['folder'] !== $theirs[1]['folder'] && '/liberonda-forms/files/' === substr( $theirs[1]['folder'], -23 ), 'and it is another folder' );
wp_set_current_user( 0 );

// The preview has a likely answer for every type of field.
$types = array( 'rating', 'scale', 'slider', 'range', 'color', 'toggle', 'product', 'serial', 'file', 'signature', 'quantity' );
$every = Schema::sanitize( array( 'fields' => array_map( static function ( $type ) { return array( 'key' => $type, 'type' => $type, 'label' => $type ); }, $types ) ) + after_doc() ); // phpcs:ignore
$made  = Screen::sample( $every, 'en_US' );
liberonda_forms_eq( true, $made['sample'], 'an entry nobody sent says so' );
liberonda_forms_eq( array(), array_diff( $types, array_keys( $made['data'] ) ), 'no type is missing from the preview' );

// A limit holds also while nobody can count.
liberonda_forms_eq( true, Downloads::count( $n, 'f1', 1, 'a' ), 'the first download' );
liberonda_forms_eq( true, Downloads::count( $n, 'f1', 1, 'a' ), 'going on with it' );
liberonda_forms_eq( false, Downloads::count( $n, 'f1', 1, 'b' ), 'not a second one' );
$busy = static function ( $sql ) {
	return false !== strpos( $sql, 'GET_LOCK' ) ? "SELECT '0'" : $sql;
};
add_filter( 'query', $busy );
liberonda_forms_eq( false, Downloads::count( $n, 'f2', 1, 'a' ), 'a download that cannot be counted is not given' );
remove_filter( 'query', $busy );

// A post WordPress did not take is written by the next yes.
$refuse = static function () {
	return true;
};
add_filter( 'wp_insert_post_empty_content', $refuse );
$again = after_send( $id, $good );
remove_filter( 'wp_insert_post_empty_content', $refuse );
$m = (int) $again[1]['id'];
liberonda_forms_eq( array( 0, array( 'post' ) ), array( (int) State::read( $m, 'post', 0 ), State::failures( $m ) ), 'the post failed' );
Approval::decide( $m, 'approved' );
$late = (int) State::read( $m, 'post', 0 );
liberonda_forms_eq( 'publish', $late ? get_post_status( $late ) : '', 'the yes writes and publishes it' );
liberonda_forms_eq( array(), State::failures( $m ), 'nothing is left to try' );
wp_delete_post( $late, true );

// An e-mail that breaks does not swallow the answer.
$break = static function () {
	throw new RuntimeException( 'broken on purpose' );
};
$last  = after_send( $id, $good );
$heard = array();
$sql   = static function ( $query ) use ( $break ) {
	return false !== strpos( $query, 'liberonda_forms_mail' ) && 0 === stripos( $query, 'INSERT' ) ? $break() : $query;
};
add_filter( 'query', $sql );
Approval::decide( (int) $last[1]['id'], 'approved' );
remove_filter( 'query', $sql );
liberonda_forms_eq( array( array( 'approved', (int) $last[1]['id'] ) ), $heard, 'the parts that wait still hear it' );
wp_delete_post( (int) State::read( (int) $last[1]['id'], 'post', 0 ), true );

// Publishing and copying need the same rights as writing: a draft may hold what somebody with more rights left there.
$boss   = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$before = get_current_user_id();
wp_set_current_user( $boss );
$steps  = liberonda_forms_make( after_doc(), true );
$plain  = Forms::get( $steps );
Forms::save( $steps, array_replace_recursive( $plain['doc'], array( 'settings' => array( 'account' => array( 'enabled' => true, 'email_field' => 'email' ) ) ) ) );
$less   = static function ( $caps ) {
	return array_diff_key( $caps, array( 'create_users' => 1 ) );
};
add_filter( 'user_has_cap', $less );
if ( ! current_user_can( 'create_users' ) ) {
	list( $status, $said ) = liberonda_forms_rest( 'POST', "/admin/forms/$steps/publish" );
	liberonda_forms_eq( array( 403, 'liberonda_forms_right', 1 ), array( $status, $said['code'], (int) Forms::get( $steps )['version'] ), 'accounts are not published without the right to make them' );
	$forms = Forms::total();
	liberonda_forms_eq( array( 403, $forms ), array( liberonda_forms_rest( 'POST', "/admin/forms/$steps/duplicate" )[0], Forms::total() ), 'nor copied' );
}
remove_filter( 'user_has_cap', $less );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', "/admin/forms/$steps/publish" )[0], 'with the right it is published' );
add_filter( 'user_has_cap', $less );
liberonda_forms_eq( 200, liberonda_forms_rest( 'POST', "/admin/forms/$steps/publish" )[0], 'what visitors already have is not judged again' );
remove_filter( 'user_has_cap', $less );
wp_set_current_user( $before );

// The e-mail with the files is in the queue before it counts as sent.
$id    = liberonda_forms_make( after_doc( array( 'download' => array( 'enabled' => true, 'by_mail' => true, 'email_field' => 'email', 'files' => array( array( 'id' => 'f1', 'kind' => 'link', 'name' => 'Guide', 'url' => 'https://example.test/guide.pdf' ) ) ) ) ), true );
$kinds = static function ( $entry ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entry_id = %d AND kind = 'download'", $wpdb->prefix . 'liberonda_forms_mail', $entry ) );
};
$stop  = static function ( $query ) {
	if ( false !== strpos( $query, 'liberonda_forms_mail' ) && 0 === stripos( $query, 'INSERT' ) ) {
		throw new RuntimeException( 'stopped on purpose' );
	}
	return $query;
};
add_filter( 'query', $stop );
$given = after_send( $id, $good );
remove_filter( 'query', $stop );
$d = (int) $given[1]['id'];
liberonda_forms_eq( array( 0, null, array( 'download' ) ), array( $kinds( $d ), State::read( $d, 'download_sent' ), State::failures( $d ) ), 'stopped before the queue: not sent, and it shows' );
$entry_d = Entries::get( $d );
Downloads::released( $entry_d, Entries::doc( $entry_d ) );
liberonda_forms_eq( array( 1, array() ), array( $kinds( $d ), State::failures( $d ) ), 'done again, it is sent' );
State::failed( $d, 'download' );
Downloads::released( $entry_d, Entries::doc( $entry_d ) );
liberonda_forms_eq( 1, $kinds( $d ), 'stopped after the queue: not sent twice' );
liberonda_forms_ok( null !== State::read( $d, 'download_sent' ), 'and marked' );

// Sent twice by hooks, the post is written once.
$count = (int) wp_count_posts()->pending + (int) wp_count_posts()->publish;
do_action( 'liberonda_forms_entry_created', $sent[1], $doc );
liberonda_forms_eq( $count, (int) wp_count_posts()->pending + (int) wp_count_posts()->publish, 'one post for each entry' );
wp_delete_post( $post->ID, true );

liberonda_forms_done();
