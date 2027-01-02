<?php
/**
 * Receiving: validation, saving, repeats, failures, limits, both roads.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );

/** A small contact form. */
function sub_doc( array $settings = array(), array $more = array() ) {
	return array(
		'title'    => 'Entries test ' . wp_generate_password( 6, false ),
		'fields'   => array_merge(
			array(
				array( 'key' => 'name', 'type' => 'text', 'label' => 'Name', 'required' => true ),
				array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true ),
				array( 'key' => 'message', 'type' => 'textarea', 'label' => 'Message' ),
			),
			$more
		),
		'settings' => $settings,
	);
}

/** Counters of earlier requests would make the anti-bot suspicious. */
function sub_calm() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
	wp_cache_flush();
}

function sub_post( $id, array $values, $token = true ) {
	$post = array(
		'liberonda_forms_form' => (string) $id,
		'liberonda_forms'      => $values,
	);
	if ( $token ) {
		$post['liberonda_forms_token']   = Submission::token( $id );
		$post['liberonda_forms_signals'] = wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) );
	}
	return $post;
}

function sub_meta( $js = true ) {
	return array(
		'js'         => $js,
		'ip'         => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.7',
		'user_agent' => 'test',
		'source_url' => home_url( '/contact/' ),
		'user_id'    => 0,
	);
}

function sub_count( $id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $wpdb->prefix . 'liberonda_forms_entries', $id ) );
}

function sub_last( $id ) {
	$list = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
	return $list['items'] ? $list['items'][0] : null;
}

$good = array( 'name' => 'Ada Lovelace', 'email' => 'ada@example.test', 'message' => 'Hello, I would like to know more about your courses.' );

sub_calm();
$id = liberonda_forms_make( sub_doc(), true );

// The server decides what exists and what is required.
$r = Submission::process( $id, sub_post( $id, array( 'name' => '', 'email' => 'nope' ) ), sub_meta() );
liberonda_forms_eq( 'invalid', $r['status'], 'missing and wrong values are refused' );
liberonda_forms_eq( 422, Submission::http_status(), 'with status 422' );
liberonda_forms_ok( isset( $r['errors']['name']['message'], $r['errors']['email']['message'] ), 'one message per field' );
liberonda_forms_ok( ! isset( $r['values'] ), 'no values on the script road' );
liberonda_forms_eq( 0, sub_count( $id ), 'nothing saved' );

$r = Submission::process( $id, sub_post( $id, $good + array( 'admin' => '1', 'to' => 'victim@example.test' ) ), sub_meta() );
liberonda_forms_eq( 'ok', $r['status'], 'a good message is accepted' );
liberonda_forms_ok( 'message' === $r['confirmation']['type'] && '' !== $r['confirmation']['html'], 'with the confirmation' );
$entry = sub_last( $id );
liberonda_forms_eq( 'new', $entry['status'], 'at the first try' );
liberonda_forms_eq( array( 'name', 'email', 'message' ), array_keys( $entry['data'] ), 'unknown keys are ignored' );
liberonda_forms_eq( null, $entry['ip'], 'no IP address by default' );
liberonda_forms_eq( 3, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id = %d', $wpdb->prefix . 'liberonda_forms_values', $entry['id'] ) ), 'searchable values written' );

// Arrays where text is expected, huge texts, markup and SQL.
$r = Submission::process( $id, sub_post( $id, array( 'name' => array( 'x' => array( 'y' => array( 'z' ) ) ), 'email' => array( 'a@example.test' ), 'message' => array() ) ), sub_meta() );
liberonda_forms_eq( 'invalid', $r['status'], 'arrays in place of strings are refused, not fatal' );
$r = Submission::process( $id, sub_post( $id, array( 'message' => str_repeat( 'a ', 600000 ) ) + $good ), sub_meta() );
liberonda_forms_ok( 'invalid' === $r['status'] && isset( $r['errors']['message'] ), 'a 1 MB text is refused with a message' );
$r = Submission::process( $id, array( 'liberonda_forms' => 'x', 'liberonda_forms_token' => array( 1 ), 'liberonda_forms_signals' => array(), 'liberonda_forms_lang' => array(), 'liberonda_forms_salt' => array(), 'liberonda_forms_proof' => array() ), sub_meta() );
liberonda_forms_eq( 'invalid', $r['status'], 'arrays in the plugin fields are harmless' );
$nasty = "Robert'); DROP TABLE liberonda_forms_entries;-- <script>alert(1)</script> {field:email} \xF0\x9F\x98\x80 \xC3\x28";
$r     = Submission::process( $id, sub_post( $id, array( 'name' => $nasty, 'message' => $nasty ) + $good ), sub_meta() );
liberonda_forms_eq( 'ok', $r['status'], 'SQL and markup are only text' );
$entry = sub_last( $id );
liberonda_forms_ok( false !== strpos( $entry['data']['name'], "Robert'); DROP TABLE liberonda_forms_entries;-- <script>alert(1)</script> {field:email}" ), 'stored exactly as typed: whoever prints it escapes' );
liberonda_forms_ok( 1 === preg_match( '//u', $entry['data']['message'] ) && false !== strpos( $entry['data']['message'], 'DROP TABLE' ), 'a bad byte does not empty the value' );

// The same token twice saves once; the same token with another text loses nothing.
$post  = sub_post( $id, array( 'message' => 'Only once please, this is the first.' ) + $good );
$meta  = sub_meta();
$count = sub_count( $id );
$a     = Submission::process( $id, $post, $meta );
$b     = Submission::process( $id, $post, $meta );
liberonda_forms_eq( $count + 1, sub_count( $id ), 'same token twice saves once' );
liberonda_forms_eq( $a['confirmation'], $b['confirmation'], 'and returns the first confirmation' );
$post['liberonda_forms']['message'] = 'A different message with a spent token.';
$c                      = Submission::process( $id, $post, $meta );
liberonda_forms_eq( 'challenge', $c['status'], 'a spent token asks a script for more work' );
$c = Submission::process( $id, $post, array( 'js' => false ) + $meta );
liberonda_forms_eq( 'ok', $c['status'], 'and is never dropped' );
liberonda_forms_eq( $count + 2, sub_count( $id ), 'the second text is kept' );

// Double click without a token.
$post  = sub_post( $id, array( 'message' => 'Sent without any script at all.' ) + $good, false );
$meta  = sub_meta( false );
$count = sub_count( $id );
Submission::process( $id, $post, $meta );
Submission::process( $id, $post, $meta );
liberonda_forms_eq( $count + 1, sub_count( $id ), 'double click without script saves once' );

// Failing hooks and mail never undo a saved entry.
$boom = function () {
	throw new RuntimeException( 'boom' );
};
foreach ( array( 'liberonda_forms_before_save', 'liberonda_forms_entry_created', 'liberonda_forms_entry_data', 'liberonda_forms_validate', 'pre_wp_mail' ) as $hook ) {
	add_filter( $hook, $boom );
}
$count = sub_count( $id );
$r     = Submission::process( $id, sub_post( $id, array( 'message' => 'Hooks are on fire today.' ) + $good ), sub_meta() );
foreach ( array( 'liberonda_forms_before_save', 'liberonda_forms_entry_created', 'liberonda_forms_entry_data', 'liberonda_forms_validate', 'pre_wp_mail' ) as $hook ) {
	remove_filter( $hook, $boom );
}
liberonda_forms_eq( 'ok', $r['status'], 'failing hooks do not fail the visitor' );
liberonda_forms_eq( $count + 1, sub_count( $id ), 'and the entry is saved' );

// A failing insert is told to the visitor, and leaves no half entry.
foreach ( array( 'liberonda_forms_entries', 'liberonda_forms_values' ) as $table ) {
	$break = function ( $sql ) use ( $table, $wpdb ) {
		return 0 === strpos( $sql, "INSERT INTO `{$wpdb->prefix}$table`" ) ? 'INSERT INTO liberonda_forms_no_such_table VALUES (1)' : $sql;
	};
	add_filter( 'query', $break );
	$count = sub_count( $id );
	$r     = Submission::process( $id, sub_post( $id, array( 'message' => "The database breaks on $table." ) + $good ), sub_meta() );
	remove_filter( 'query', $break );
	liberonda_forms_eq( 'error', $r['status'], "failed insert in $table is an error" );
	liberonda_forms_eq( 500, Submission::http_status(), 'status 500' );
	liberonda_forms_ok( false === strpos( $r['message'], 'liberonda_forms_' ), 'without details' );
	liberonda_forms_eq( $count, sub_count( $id ), 'and nothing half written' );
}

// Hidden fields and passwords.
$id2  = liberonda_forms_make(
	sub_doc(
		array(),
		array(
			array( 'key' => 'more', 'type' => 'text', 'label' => 'More', 'required' => true, 'logic' => array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'name', 'op' => 'is', 'value' => 'show' ) ) ) ) ) ),
			array( 'key' => 'secret', 'type' => 'password', 'label' => 'Password' ),
		)
	),
	true
);
$seen = null;
$spy  = function ( $values ) use ( &$seen ) {
	$seen = $values;
};
add_action( 'liberonda_forms_before_save', $spy );
$r = Submission::process( $id2, sub_post( $id2, array( 'more' => 'should vanish', 'secret' => 'correct horse battery' ) + $good ), sub_meta() );
remove_action( 'liberonda_forms_before_save', $spy );
liberonda_forms_eq( 'ok', $r['status'], 'a hidden required field does not block' );
$entry = sub_last( $id2 );
liberonda_forms_ok( ! isset( $entry['data']['more'] ), 'values of hidden fields are not saved' );
liberonda_forms_eq( 'set', $entry['data']['secret'], 'a password is kept as "set"' );
liberonda_forms_eq( 'set', $seen['secret'], 'and no hook is given it' );
$leak = 0;
foreach ( array( 'entries' => 'data', 'values' => 'text_value', 'mail' => 'body_text' ) as $table => $column ) {
	$leak += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i LIKE %s', $wpdb->prefix . "liberonda_forms_$table", $column, '%correct horse%' ) );
}
liberonda_forms_eq( 0, $leak, 'no password in the database or in mail' );
$r = Submission::process( $id2, sub_post( $id2, array( 'email' => 'bad', 'secret' => 'correct horse battery' ) + $good, false ), sub_meta( false ) );
liberonda_forms_ok( 'invalid' === $r['status'] && ! isset( $r['values']['secret'] ) && 'bad' === $r['values']['email'], 'values come back without the password' );

// Drafts, closed forms, limits.
$draft = liberonda_forms_make( sub_doc() );
$r     = Submission::process( $draft, sub_post( $draft, $good ), sub_meta() );
liberonda_forms_ok( 'error' === $r['status'] && 404 === Submission::http_status(), 'a draft receives nothing' );
$closed = liberonda_forms_make( sub_doc(), true );
Liberonda\Forms\Forms::set_status( $closed, 'closed' );
$r = Submission::process( $closed, sub_post( $closed, $good ), sub_meta() );
liberonda_forms_ok( 'error' === $r['status'] && 0 === sub_count( $closed ), 'a closed form receives nothing' );
$late = liberonda_forms_make( sub_doc( array( 'limit' => array( 'until' => '2001-01-01', 'message' => 'Too late, sorry.' ) ) ), true );
$r    = Submission::process( $late, sub_post( $late, $good ), sub_meta() );
liberonda_forms_eq( 'Too late, sorry.', $r['message'], 'the owner message of a form past its date' );

// A submission that answers nothing.
$blank = liberonda_forms_make(
	array(
		'title'  => 'Blank',
		'fields' => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'city', 'type' => 'text', 'label' => 'City', 'default' => 'Trieste' ),
			array( 'key' => 'news', 'type' => 'privacy', 'label' => 'News', 'required' => false ),
			array( 'key' => 'ref', 'type' => 'hidden', 'label' => 'Ref', 'default' => 'abc' ),
		),
	),
	true
);
foreach ( array( true, false ) as $js ) {
	$road = $js ? 'with script' : 'without script';
	$r    = Submission::process( $blank, sub_post( $blank, array( 'name' => '  ', 'city' => 'Trieste', 'ref' => 'abc' ), $js ), sub_meta( $js ) );
	liberonda_forms_eq( 'invalid', $r['status'], "nothing answered is refused $road" );
	liberonda_forms_eq( 'Fill in at least one field.', $r['message'], "with the reason $road" );
}
liberonda_forms_eq( 0, sub_count( $blank ), 'nothing saved' );
liberonda_forms_eq( 'ok', Submission::process( $blank, sub_post( $blank, array( 'city' => 'Udine' ) ), sub_meta() )['status'], 'a changed default is an answer' );
liberonda_forms_eq( 'ok', Submission::process( $blank, sub_post( $blank, array( 'news' => '1', 'city' => 'Trieste' ) ), sub_meta() )['status'], 'so is a ticked box' );
$hidden = liberonda_forms_make( array( 'title' => 'Button', 'fields' => array( array( 'key' => 'ref', 'type' => 'hidden', 'label' => 'Ref' ) ) ), true );
liberonda_forms_eq( 'ok', Submission::process( $hidden, sub_post( $hidden, array( 'ref' => 'x' ) ), sub_meta() )['status'], 'a form with nothing to fill in still works' );

// The road without script, over HTTP.
function sub_http( $url, $post = null, array $headers = array() ) {
	$home = wp_parse_url( home_url() );
	$host = $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	$curl = curl_init( str_replace( $home['scheme'] . '://' . $host, 'http://wordpress', $url ) );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_TIMEOUT        => 60,
			CURLOPT_HTTPHEADER     => array_merge( array( 'Host: ' . $host ), $headers ),
		)
	);
	if ( null !== $post ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, http_build_query( $post ) );
	}
	return $curl;
}

function sub_send( $curl ) {
	$out = curl_exec( $curl );
	return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), (string) $out );
}

/** Run several requests at the same moment. */
function sub_parallel( array $handles ) {
	$multi = curl_multi_init();
	foreach ( $handles as $handle ) {
		curl_multi_add_handle( $multi, $handle );
	}
	do {
		curl_multi_exec( $multi, $running );
		curl_multi_select( $multi, 0.1 );
	} while ( $running );
	return array_map(
		function ( $handle ) {
			return (string) curl_multi_getcontent( $handle );
		},
		$handles
	);
}

sub_calm();
$count             = sub_count( $id );
list( $code, $out ) = sub_send( sub_http( home_url( '/?x=1' ), sub_post( $id, array( 'message' => 'Posted by the browser itself.' ) + $good, false ) ) );
liberonda_forms_eq( 303, $code, 'a plain POST is answered with 303' );
liberonda_forms_eq( $count + 1, sub_count( $id ), 'and saved' );
liberonda_forms_ok( preg_match( '~^Location: (\S*liberonda_forms_done=([^&#\s]+)\S*#lbf-' . $id . '-lbf-messages)\s*$~mi', $out, $m ) && '/' === $m[1][0], 'back to the same address with liberonda_forms_done' );
$done                  = isset( $m[2] ) ? urldecode( $m[2] ) : '';
$_GET['liberonda_forms_done']      = $done;
$result                = Submission::result( $id );
liberonda_forms_eq( 'ok', $result ? $result['status'] : '', 'the signed token shows the confirmation' );
liberonda_forms_eq( null, Submission::result( $id2 ), 'only for its form' );
$_GET['liberonda_forms_done'] = 'x' . $done;
liberonda_forms_eq( null, Submission::result( $id ), 'a changed token shows nothing' );
unset( $_GET['liberonda_forms_done'] );
list( $code, $out ) = sub_send( sub_http( home_url( '/' ), array( 'liberonda_forms_form' => $id, 'liberonda_forms' => array( 'name' => '' ) ) ) );
liberonda_forms_eq( 200, $code, 'errors keep the visitor on the page' );
list( $code, $out ) = sub_send( sub_http( home_url( '//evil.example/x' ), sub_post( $id, array( 'message' => 'Trying to be sent elsewhere.' ) + $good, false ) ) );
liberonda_forms_ok( ! preg_match( '~^Location: (https?:)?//~mi', $out ), 'no redirect to another site' );

// The script road over HTTP.
list( $code, $out ) = sub_send( sub_http( home_url( '/?rest_route=/liberonda-forms/v1/token/' . $id ) ) );
$body               = substr( $out, strpos( $out, "\r\n\r\n" ) + 4 );
$token              = json_decode( $body, true );
liberonda_forms_ok( 200 === $code && ! empty( $token['token'] ) && false !== stripos( $out, 'no-store' ), 'the token route answers and is not cached' );
$post                = sub_post( $id, array( 'message' => 'Eight clicks at the same time.' ) + $good );
$post['liberonda_forms_token']   = $token['token'];
$count               = sub_count( $id );
$handles             = array();
for ( $i = 0; $i < 8; $i++ ) {
	$handles[] = sub_http( home_url( '/?rest_route=/liberonda-forms/v1/submit/' . $id ), $post );
}
$answers = sub_parallel( $handles );
liberonda_forms_eq( $count + 1, sub_count( $id ), 'eight parallel requests with one token save once' );
liberonda_forms_eq( 8, count( preg_grep( '/"status":"ok"/', $answers ) ), 'and all get the confirmation' );

// The last free place, taken by many at once.
foreach ( array( 1, 2, 3 ) as $round ) {
	sub_calm();
	$last    = liberonda_forms_make( sub_doc( array( 'limit' => array( 'entries' => 1 ) ) ), true );
	$handles = array();
	for ( $i = 0; $i < 8; $i++ ) {
		$handles[] = sub_http( home_url( '/?rest_route=/liberonda-forms/v1/submit/' . $last ), sub_post( $last, array( 'name' => "Person $i", 'email' => "p$i.$round@example.test", 'message' => "I want the place, number $i of round $round." ) ) );
	}
	$answers = sub_parallel( $handles );
	$in      = Entries::query( array( 'form' => $last ) );
	$ok      = count( preg_grep( '/"status":"ok"/', $answers ) );
	// Requests sharing a network may be asked for work; only accepted ones may take the place.
	liberonda_forms_eq( 1, $in['total'], "round $round: one place, one accepted entry" );
	liberonda_forms_eq( 1, $ok - (int) Liberonda\Forms\Entries::counts( $last )['quarantine'], "round $round: one accepted answer" );
}

sub_calm();
// Shortcodes typed by a visitor stay text.
$ran = 0;
add_shortcode(
	'lbftest',
	function () use ( &$ran ) {
		$ran++;
		return 'RAN';
	}
);
$sc = liberonda_forms_make(
	array(
		'title'         => 'Sc',
		'fields'        => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ),
		'confirmations' => array( array( 'id' => 'c111111', 'type' => 'message', 'message' => 'Thanks {field:message} {all_fields}', 'when' => null ) ),
	),
	true
);
$r    = Submission::process( $sc, sub_post( $sc, array( 'message' => '[lbftest] [audio src=x.mp3] [[lbftest]]' ) ), sub_meta() );
$html = apply_filters( 'the_content', $r['confirmation']['html'] );
liberonda_forms_ok( 0 === $ran && false === strpos( $html, 'wp-audio-shortcode' ) && false !== strpos( $html, 'lbftest' ), 'no shortcode of a visitor runs in the confirmation' );
$typed = '[lbftest] [x]';
$ctx   = array(
	'doc'   => Liberonda\Forms\Forms::published( $sc ),
	'entry' => array( 'id' => 0, 'form_id' => $sc, 'lang' => '', 'data' => array( 'message' => $typed ) ),
	'lang'  => '',
);
$outs  = array(
	'tags and table'  => Liberonda\Forms\Merge_Tags::html( '<p title="{field:message}">{field:message}</p><a href="https://a.test/?q={field:message}">l</a> {all_fields}', $ctx ),
	'replace'         => Liberonda\Forms\Merge_Tags::replace( '{field:message} {all_fields}', $ctx, 'html' ),
	'mail page title' => Liberonda\Forms\Mailer::page( $typed, '', '' ),
	'receipt page'    => Liberonda\Forms\Receipt::template( 'receipt', array( 'lang' => 'en', 'rtl' => false, 'title' => $typed, 'site' => 'S', 'available' => true, 'date' => '', 'expires' => '', 'rows' => array( array( 'label' => $typed, 'text' => $typed ) ) ) ),
);
foreach ( $outs as $name => $out ) {
	liberonda_forms_ok( false === strpos( $out, '[lbftest' ) && false === strpos( $out, '[x]' ) && false !== strpos( $out, '&#091;lbftest&#093;' ), "no bracket of a visitor is left in: $name" );
}
remove_shortcode( 'lbftest' );

// Without a token only free text or an address proves a double click.
$vote = liberonda_forms_make(
	array(
		'title'  => 'Vote',
		'fields' => array(
			array( 'key' => 'vote', 'type' => 'radio', 'label' => 'V', 'options' => array( array( 'value' => 'Corso di italiano avanzato', 'label' => 'x' ) ) ),
			array( 'key' => 'ref', 'type' => 'hidden', 'label' => 'R', 'default' => 'http://localhost/a-rather-long-page-address/' ),
			array( 'key' => 'day', 'type' => 'date', 'label' => 'D' ),
			array( 'key' => 'note', 'type' => 'textarea', 'label' => 'N' ),
		),
	),
	true
);
sub_calm();
$same = array( 'vote' => 'Corso di italiano avanzato', 'day' => '2027-01-01', 'note' => 'short' );
foreach ( array( 1, 2, 3 ) as $i ) {
	Submission::process( $vote, sub_post( $vote, $same, false ), sub_meta( false ) );
}
liberonda_forms_eq( 3, sub_count( $vote ), 'three equal votes are three votes' );
$twice = sub_meta( false ); // One browser, two clicks.
foreach ( array( 1, 2 ) as $i ) {
	Submission::process( $vote, sub_post( $vote, array( 'note' => 'This is surely one person clicking twice.' ) + $same, false ), $twice );
}
liberonda_forms_eq( 4, sub_count( $vote ), 'a long text is one message' );

// A database without locks.
$limit = liberonda_forms_make( array( 'title' => 'Nolock', 'fields' => array( array( 'key' => 'note', 'type' => 'textarea', 'label' => 'N' ) ), 'settings' => array( 'limit' => array( 'entries' => 5 ) ) ), true );
$null  = function ( $query ) {
	return false !== strpos( $query, 'GET_LOCK' ) ? 'SELECT NULL' : $query;
};
add_filter( 'query', $null );
liberonda_forms_eq( 'ok', Submission::process( $limit, sub_post( $limit, array( 'note' => 'no locks here' ) ), sub_meta() )['status'], 'no lock available: go on without' );
liberonda_forms_ok( Liberonda\Forms\Spam\Counter::attempt( 'x' . wp_generate_password( 8, false ), 1 ), 'counters too' );
remove_filter( 'query', $null );

// Failing hooks.
$hooked = liberonda_forms_make( array( 'title' => 'Hooks', 'fields' => array( array( 'key' => 'note', 'type' => 'textarea', 'label' => 'N' ), array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ) ) ), true );
foreach ( array( 'liberonda_forms_spam_reasons', 'liberonda_forms_validate', 'liberonda_forms_entry_data', 'liberonda_forms_entry_created', 'liberonda_forms_before_save', 'liberonda_forms_disposable_domains', 'liberonda_forms_client_ip', 'liberonda_forms_send_after_response', 'liberonda_forms_mail_in_background' ) as $hook ) {
	$throw = function () {
		throw new Exception( 'boom' );
	};
	add_filter( $hook, $throw );
	sub_calm();
	$r = Submission::process( $hooked, sub_post( $hooked, array( 'note' => "hook $hook", 'email' => 'a@b.it' ) ), sub_meta() );
	Submission::meta( true, array() );
	remove_filter( $hook, $throw );
	liberonda_forms_eq( 'ok', $r['status'], "a failing $hook does not stop the message" );
}

// The form is deleted while somebody is sending.
$gone   = liberonda_forms_make( array( 'title' => 'Gone', 'fields' => array( array( 'key' => 'note', 'type' => 'textarea', 'label' => 'N' ) ) ), true );
$delete = function () use ( $gone ) {
	Liberonda\Forms\Forms::delete( $gone );
};
add_action( 'liberonda_forms_before_save', $delete );
$r = Submission::process( $gone, sub_post( $gone, array( 'note' => 'too late' ) ), sub_meta() );
remove_action( 'liberonda_forms_before_save', $delete );
liberonda_forms_eq( 'error', $r['status'], 'said, not silently stored for a form that is gone' );
liberonda_forms_eq( 0, sub_count( $gone ), 'nothing left behind' );

// An address too long to be searched is refused.
$mailform = liberonda_forms_make( array( 'title' => 'Long mail', 'fields' => array( array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ) ) ), true );
$address  = str_repeat( 'x', 60 ) . '@' . str_repeat( 'b', 60 ) . '.' . str_repeat( 'c', 60 ) . '.' . str_repeat( 'd', 40 ) . '.it';
liberonda_forms_eq( 'invalid', Submission::process( $mailform, sub_post( $mailform, array( 'email' => $address ) ), sub_meta() )['status'], 'more than 190 characters' );

// Behind a proxy the site can say who the visitor is.
$_SERVER['REMOTE_ADDR']          = '10.0.0.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '93.1.2.3';
liberonda_forms_eq( '10.0.0.5', Submission::meta( true, array() )['ip'], 'forwarded headers are not read' );
liberonda_forms_ok( Liberonda\Forms\Spam\Counter::proxy_suspected(), 'and a private address is reported' );
$proxy = function () {
	return '93.1.2.3';
};
add_filter( 'liberonda_forms_client_ip', $proxy );
liberonda_forms_eq( '93.1.2.3', Submission::meta( true, array() )['ip'], 'the filter gives the address' );
liberonda_forms_ok( ! Liberonda\Forms\Spam\Counter::proxy_suspected(), 'then nothing is suspected' );
remove_filter( 'liberonda_forms_client_ip', $proxy );
$_SERVER['REMOTE_ADDR'] = '::ffff:93.1.2.3';
liberonda_forms_eq( '93.1.2.3', Submission::meta( true, array() )['ip'], 'a mapped address is the IPv4 one' );
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
liberonda_forms_ok( Liberonda\Forms\Spam\Counter::network( '93.1.2.3' ) !== Liberonda\Forms\Spam\Counter::network( '93.1.2.4' ), 'IPv4 counts the whole address' );
liberonda_forms_eq( Liberonda\Forms\Spam\Counter::network( '2001:db8:1:2::1' ), Liberonda\Forms\Spam\Counter::network( '2001:db8:1:2:ffff::9' ), 'IPv6 counts the /64' );
sub_calm();
// A long address in another script is cut between two characters, never inside one.
$far  = liberonda_forms_make( array( 'title' => 'Far', 'fields' => array( array( 'key' => 'note', 'type' => 'textarea', 'label' => 'N' ) ) ), true );
$page = home_url( '/' . str_repeat( 'страница-€-', 80 ) );
$_REQUEST['_wp_http_referer'] = $page;
$_SERVER['HTTP_USER_AGENT']   = str_repeat( 'ü', 400 );
$meta = Submission::meta( true, array() );
unset( $_REQUEST['_wp_http_referer'] );
liberonda_forms_ok( 500 === mb_strlen( $meta['source_url'] ) && preg_match( '//u', $meta['source_url'] ) && preg_match( '//u', $meta['user_agent'] ), 'long addresses are cut by characters' );
$r = Submission::process( $far, sub_post( $far, array( 'note' => 'from far away' ) ), array( 'ip' => '93.1.2.9' ) + $meta );
liberonda_forms_eq( 'ok', $r['status'], 'and the message is stored' );
liberonda_forms_eq( $meta['source_url'], sub_last( $far )['source_url'], 'with its page' );

// liberonda_forms_try: without a token, every retry of one filled form is one message.
$t     = liberonda_forms_make( array( 'title' => 'lbfsub Try', 'fields' => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M', 'required' => true ) ) ), true );
$send  = function ( $form, $message, $try, array $extra = array() ) {
	return Liberonda\Forms\Submission::process( $form, array( 'liberonda_forms' => array( 'message' => $message ), 'liberonda_forms_try' => $try ) + $extra, array( 'js' => true, 'ip' => '93.' . wp_rand( 1, 250 ) . '.2.3', 'user_agent' => 'try' . wp_rand() ) + ( array() ) );
};
$total = function ( $form ) {
	return Liberonda\Forms\Entries::query( array( 'form' => $form, 'status' => 'all' ) )['total'];
};
$human = array( 'liberonda_forms_signals' => '{"keys":9,"ms":9000}' );
$solve = function ( $form, $message, $try ) use ( $send, $human ) {
	$r = $send( $form, $message, $try, $human );
	if ( 'challenge' === $r['status'] ) {
		$k = 0;
		while ( ! Liberonda\Forms\Spam\Proof::zero_bits( hash( 'sha256', $r['salt'] . ':' . $k, true ), $r['bits'] ) ) {
			$k++;
		}
		$r = $send( $form, $message, $try, $human + array( 'liberonda_forms_salt' => $r['salt'], 'liberonda_forms_proof' => (string) $k ) );
	}
	return $r;
};
$try = bin2hex( random_bytes( 16 ) );
liberonda_forms_eq( 'invalid', $solve( $t, '', $try )['status'], 'a validation error stores nothing' );
$first = $solve( $t, 'first', $try );
liberonda_forms_eq( array( 'ok', 1 ), array( $first['status'], $total( $t ) ), 'the correction is stored' );
$again = $send( $t, 'first', $try, $human );
liberonda_forms_eq( array( $first['_entry'], $first['confirmation'], 1 ), array( $again['_entry'], $again['confirmation'], $total( $t ) ), 'once stored, the same message gets the answer of the first' );
$solve( $t, 'first', bin2hex( random_bytes( 16 ) ) );
liberonda_forms_eq( 2, $total( $t ), 'another try is another message' );
$solve( $t, 'first', 'not-hex' );
liberonda_forms_ok( $total( $t ) >= 2, 'junk is ignored' );
$u = liberonda_forms_make( array( 'title' => 'lbfsub Try 2', 'fields' => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ) ), true );
$solve( $u, 'first', $try );
liberonda_forms_eq( 1, $total( $u ), 'the key belongs to its form' );
$before = $total( $t );
$tok    = Liberonda\Forms\Submission::token( $t );
$send( $t, 'with a token', $try, $human + array( 'liberonda_forms_token' => $tok ) );
liberonda_forms_eq( $before + 1, $total( $t ), 'with a valid token it is not used' );
$wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_at = %s WHERE form_id = %d', $wpdb->prefix . 'liberonda_forms_entries', gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ), $u ) );
$solve( $u, 'a day later', $try );
liberonda_forms_eq( 2, $total( $u ), 'after 24 hours it is a new message' );

// A corrected message without a token is another message, not a repetition of the first.
$v    = liberonda_forms_make( array( 'title' => 'lbfsub Try 3', 'fields' => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ) ), true );
$try2 = bin2hex( random_bytes( 16 ) );
$one  = $solve( $v, 'first words', $try2 );
$two  = $solve( $v, 'corrected words', $try2 );
liberonda_forms_eq( array( 'ok', 2 ), array( $two['status'], $total( $v ) ), 'the corrected message is stored' );
liberonda_forms_ok( $one['_entry'] !== $two['_entry'], 'under its own key' );
liberonda_forms_eq( array( $two['_entry'], 2 ), array( $solve( $v, 'corrected words', $try2 )['_entry'], $total( $v ) ), 'and its retry is one message' );
liberonda_forms_eq( array( $one['_entry'], 2 ), array( $solve( $v, 'first words', $try2 )['_entry'], $total( $v ) ), 'as is that of the first' );
$again = $send( $v, 'first words', $try2, $human + array( 'liberonda_forms_token' => Liberonda\Forms\Submission::token( $v ) ) );
liberonda_forms_eq( array( $one['_entry'], 2 ), array( $again['_entry'], $total( $v ) ), 'a retry with a token finds the first try without one' );

// Trusted code (the public API): its own key instead of tokens, spam check only if it wants.
$spam = 'x http://a.com/1 http://b.com/2 http://c.com/3';
$api  = function ( array $meta, $message ) use ( $v ) {
	return Liberonda\Forms\Submission::process( $v, array( 'liberonda_forms' => array( 'message' => $message ) ), $meta + array( 'trusted' => true, 'source' => 'api' ) );
};
$a1 = $api( array( 'key' => 'order-1' ), 'from code' );
liberonda_forms_eq( 'ok', $a1['status'], 'no token, no address, no browser needed' );
liberonda_forms_eq( $a1['_entry'], $api( array( 'key' => 'order-1' ), 'from code, again' )['_entry'], 'the same key is the same message' );
liberonda_forms_ok( $api( array(), 'from code' )['_entry'] !== $a1['_entry'], 'no key, no de-duplication' );
liberonda_forms_eq( 'new', Liberonda\Forms\Entries::get( $api( array( 'skip_spam' => true ), $spam )['_entry'] )['status'], 'the spam check can be left out' );
liberonda_forms_eq( 'quarantine', Liberonda\Forms\Entries::get( $api( array(), $spam . ' y' )['_entry'] )['status'], 'and runs when it is not' );

// Another site can post with the cookies of a member: nothing happens in their name.
$member = wp_insert_user( array( 'user_login' => 'liberonda_forms_origin_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'origin' . wp_rand() . '@example.com', 'role' => 'editor' ) );
$whose  = liberonda_forms_make( sub_doc(), true );
$server = $_SERVER;
$cookie = $_COOKIE;
$from   = static function ( array $headers ) use ( $server ) {
	$_SERVER = $headers + $server;
};
$home   = untrailingslashit( home_url() );
wp_set_current_user( $member );
foreach (
	array(
		'another site'                 => array( array( 'HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://evil.example' ), false ),
		'a neighbour of the same name' => array( array( 'HTTP_SEC_FETCH_SITE' => 'same-site' ), false ),
		'an old browser elsewhere'     => array( array( 'HTTP_ORIGIN' => 'https://evil.example' ), false ),
		'nobody knows where'           => array( array(), false ),
		'this site'                    => array( array( 'HTTP_SEC_FETCH_SITE' => 'same-origin' ), true ),
		'this site, an old browser'    => array( array( 'HTTP_ORIGIN' => $home ), true ),
	) as $where => $case
) {
	$from( $case[0] );
	liberonda_forms_eq( $case[1] ? $member : 0, Submission::meta( false, array() )['user_id'], "without script, from $where" );
}

/** Posts as a browser without script, and returns who the message is of and who the other plugins see. */
$plain = static function ( array $headers, $text ) use ( $from, $whose, $member ) {
	sub_calm();
	wp_set_current_user( $member );
	$from( $headers + array( 'REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '93.7.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) ) );
	$_POST = wp_slash( sub_post( $whose, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'message' => $text ) ) );
	$seen  = null;
	$look  = static function () use ( &$seen ) {
		$seen = get_current_user_id();
	};
	$stop  = static function () {
		throw new RuntimeException( 'sent' );
	};
	add_action( 'liberonda_forms_entry_created', $look );
	add_action( 'liberonda_forms_before_save', $look );
	add_filter( 'wp_redirect', $stop, 0 );
	try {
		Submission::handle_post();
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	remove_action( 'liberonda_forms_entry_created', $look );
	remove_action( 'liberonda_forms_before_save', $look );
	remove_filter( 'wp_redirect', $stop, 0 );
	$_POST = array();
	return array( Entries::query( array( 'form' => $whose, 'status' => 'all', 'per_page' => 1 ) )['items'][0]['user_id'], $seen );
};
liberonda_forms_eq( array( 0, 0 ), $plain( array( 'HTTP_SEC_FETCH_SITE' => 'cross-site' ), 'sent from elsewhere' ), 'the message is stored, of nobody' );
liberonda_forms_eq( array( $member, $member ), $plain( array( 'HTTP_SEC_FETCH_SITE' => 'same-origin' ), 'sent from here' ), 'a member without script is still known on the site itself' );
// Forms that a plugin opens to members only.
$members = static function ( $errors ) {
	return is_user_logged_in() ? $errors : array( 'name' => 'Log in first.' ) + $errors;
};
add_filter( 'liberonda_forms_validate', $members );
$many = Entries::query( array( 'form' => $whose, 'status' => 'all' ) )['total'];
$plain( array( 'HTTP_SEC_FETCH_SITE' => 'cross-site' ), 'members only, from elsewhere' );
liberonda_forms_eq( $many, Entries::query( array( 'form' => $whose, 'status' => 'all' ) )['total'], 'a form for members refuses the other site' );
liberonda_forms_eq( $member, get_current_user_id(), 'and the page is shown to who is there' );
$plain( array( 'HTTP_SEC_FETCH_SITE' => 'same-origin' ), 'members only, from here' );
liberonda_forms_eq( $many + 1, Entries::query( array( 'form' => $whose, 'status' => 'all' ) )['total'], 'and takes the member of this one' );
remove_filter( 'liberonda_forms_validate', $members );

// The same with the script: the cookie counts only for a request of this site.
wp_set_current_user( 0 );
$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $member, time() + HOUR_IN_SECONDS, 'logged_in' );
foreach ( array( 'cross-site' => 0, 'same-site' => 0, 'same-origin' => $member ) as $site => $who ) {
	sub_calm();
	$from( array( 'HTTP_SEC_FETCH_SITE' => $site, 'HTTP_ORIGIN' => 'same-origin' === $site ? $home : 'https://evil.example', 'REMOTE_ADDR' => '93.8.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) ) );
	$request = new WP_REST_Request( 'POST', "/liberonda-forms/v1/submit/$whose" );
	$request->set_body_params( sub_post( $whose, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'message' => "script, $site" ) ) );
	liberonda_forms_eq( 'ok', rest_do_request( $request )->get_data()['status'], "script, $site: stored" );
	liberonda_forms_eq( $who, Entries::query( array( 'form' => $whose, 'status' => 'all', 'per_page' => 1 ) )['items'][0]['user_id'], "script, $site: whose" );
}
$_SERVER = $server;
$_COOKIE = $cookie;
wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $member );
liberonda_forms_done();
