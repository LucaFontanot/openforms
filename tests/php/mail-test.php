<?php
/**
 * E-mail: what is sent, to whom, and what happens when it fails.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use OpenForms\Entries;
use OpenForms\Mailer;
use OpenForms\Submission;

global $wpdb;
add_filter( 'openforms_send_after_response', '__return_false' );
$table = $wpdb->prefix . 'opf_mail';
opf_isolate( 'opfmail ' );
// Counters stay in this process: browser tests empty the anti-bot counters of the whole site while they run.
wp_using_ext_object_cache( true );

/** Every address of this suite ends so: what it leaves behind can be told from the rest. */
const MAIL_HOST = 'opfmail.test';

// Left by an interrupted run: stand-ins, queued rows and messages waiting to be queued again.
foreach ( (array) glob( WPMU_PLUGIN_DIR . '/opf-test-slow-*.php' ) as $left ) {
	if ( filemtime( $left ) < time() - 5 * MINUTE_IN_SECONDS ) {
		unlink( $left ); // phpcs:ignore
	}
}
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE recipient LIKE %s AND created_at < %s', $table, '%' . $wpdb->esc_like( '@' . MAIL_HOST ), gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore
$spilled = array_filter(
	(array) get_option( Mailer::SPILL, array() ),
	function ( $mail ) {
		return ! isset( $mail['recipient'] ) || false === strpos( $mail['recipient'], '@' . MAIL_HOST );
	}
);
if ( $spilled ) {
	update_option( Mailer::SPILL, array_values( $spilled ), false );
} else {
	delete_option( Mailer::SPILL );
}

/**
 * Sends what is due. Another process of the shared site may have claimed some of our rows:
 * wait until it has finished with them.
 */
function mail_run() {
	global $wpdb;
	Mailer::run( 100 );
	for ( $i = 0; $i < 100; $i++ ) {
		$busy = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'sending' AND recipient LIKE %s", $wpdb->prefix . 'opf_mail', '%' . $wpdb->esc_like( '@' . MAIL_HOST ) ) ); // phpcs:ignore
		if ( ! $busy ) {
			return;
		}
		usleep( 100000 );
	}
}

/** Messages mailpit holds for an address. */
function mail_for( $address ) {
	$list = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://mail:8025/api/v1/search?limit=100&query=' . rawurlencode( 'addressed:"' . $address . '"' ) ) ), true );
	return isset( $list['messages'] ) ? $list['messages'] : array();
}

function mail_full( $id ) {
	$message            = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://mail:8025/api/v1/message/' . $id ) ), true );
	$message['headers'] = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://mail:8025/api/v1/message/' . $id . '/headers' ) ), true );
	return $message;
}

function mail_send( $id, array $values, $js = true ) {
	return Submission::process(
		$id,
		array(
			'opf'         => $values,
			'opf_token'   => Submission::token( $id ),
			'opf_signals' => wp_json_encode( array( 'keys' => 9, 'pointer' => 2, 'ms' => 20000 ) ),
		),
		array(
			'js' => $js,
			'ip' => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.3.4',
		)
	);
}

$run   = strtolower( wp_generate_password( 6, false ) );
$owner = "owner-$run@opfmail.test";
$route = "route-$run@opfmail.test";
$user  = "visitor-$run@opfmail.test";
$doc   = array(
	'title'         => "opfmail $run",
	'fields'        => array(
		array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
		array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
		array( 'key' => 'message', 'type' => 'textarea', 'label' => 'Message' ),
		array( 'key' => 'code', 'type' => 'text', 'label' => 'Code', 'sensitive' => true ),
		array( 'key' => 'pass', 'type' => 'password', 'label' => 'Password' ),
	),
	'notifications' => array(
		array(
			'name'     => 'Owner',
			'to'       => array( $owner, "bad\r\nBcc: x@opfmail.test", 'not an address', '{field:name}' ),
			'routes'   => array(
				array( 'to' => $route, 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'message', 'op' => 'contains', 'value' => 'sales' ) ) ) ),
				array( 'to' => "never-$run@opfmail.test", 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'name', 'op' => 'is', 'value' => 'nobody' ) ) ) ),
			),
			'reply_to' => 'email',
			'subject'  => "New from {field:name} [$run]",
			'message'  => "Hello,\n{field:message}\nCode: {field:code}\n{all_fields}\n{site:name}",
		),
	),
);
$id    = opf_form( $doc, true );

$evil = "Eve\r\nBcc: stolen-$run@opfmail.test {site:email} <img src=x onerror=alert(1)>";
$r    = mail_send(
	$id,
	array(
		'name'    => $evil,
		'email'   => $user,
		'message' => "Ask the sales team. {all_fields} {field:code} <b>bold</b> \"quoted\"",
		'code'    => 'TOPSECRET42',
		'pass'    => 'hunter2hunter2',
		'to'      => "stranger-$run@opfmail.test",
	)
);
opf_eq( 'ok', $r['status'], 'accepted' );
$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d', $table, $id ), ARRAY_A );
opf_eq( 2, count( $rows ), 'the entry is saved first and mail is only queued: owner and route' );
opf_eq( array( 'queued', 'queued' ), array_column( $rows, 'status' ), 'queued' );
opf_eq( array(), array_diff( array_column( $rows, 'recipient' ), array( $owner, $route ) ), 'no recipient from the request or from junk' );
mail_run();
$got = mail_for( $owner );
opf_eq( 1, count( $got ), 'the owner got it' );
opf_eq( 1, count( mail_for( $route ) ), 'the route that applies got it' );
opf_eq( 0, count( mail_for( "stolen-$run@opfmail.test" ) ) + count( mail_for( "stranger-$run@opfmail.test" ) ) + count( mail_for( "never-$run@opfmail.test" ) ), 'nobody else' );
if ( $got ) {
	$mail = mail_full( $got[0]['ID'] );
	opf_ok( ! isset( $mail['headers']['Bcc'] ) && ! $mail['Bcc'], 'no injected header' );
	opf_ok( false === strpos( $mail['Subject'], "\n" ) && false !== strpos( $mail['Subject'], 'New from Eve' ), 'the subject is one line' );
	opf_eq( $user, $mail['ReplyTo'][0]['Address'], 'reply goes to the visitor' );
	opf_ok( false !== strpos( $mail['Text'], '{all_fields} {field:code}' ), 'tags typed by a visitor stay text' );
	opf_ok( false !== strpos( $mail['Text'], '{site:email}' ), 'also in other fields' );
	foreach ( array( 'HTML', 'Text' ) as $part ) {
		opf_ok( false === strpos( $mail[ $part ], 'TOPSECRET42' ) && false === strpos( $mail[ $part ], 'hunter2' ), "$part hides sensitive values and passwords" );
		opf_ok( false !== strpos( $mail[ $part ], '••••' ), "$part shows dots" );
	}
	opf_ok( false === strpos( $mail['HTML'], '<img src=x' ) && false === strpos( $mail['HTML'], '<b>bold' ), 'values are not markup' );
	opf_ok( false !== strpos( $mail['HTML'], 'class="opf-answers"' ) && false !== strpos( $mail['HTML'], 'prefers-color-scheme' ) && false !== strpos( $mail['HTML'], 'dir="ltr"' ), 'HTML layout with table' );
}

// "<" is a character like any other: whole in text, escaped in HTML.
$angled                = "Jane <jane-$run@opfmail.test> says 1<2 & <script>alert(1)</script>";
$doc2                  = $doc;
$doc2['notifications'] = array( array( 'name' => 'O', 'to' => array( "angle-$run@opfmail.test" ), 'subject' => 'Sales <sales@example.test> from {field:name}', 'message' => "{field:name}\n{all_fields}" ) );
$doc2['confirmations'] = array( array( 'message' => 'Thanks {field:name}' ) );
$angle                 = opf_form( $doc2, true );
$r                     = mail_send( $angle, array( 'name' => $angled, 'email' => $user, 'message' => 'a<b' ), false );
mail_run();
$got = mail_for( "angle-$run@opfmail.test" );
opf_eq( 1, count( $got ), 'sent' );
if ( $got ) {
	$mail = mail_full( $got[0]['ID'] );
	opf_ok( false !== strpos( $mail['Subject'], "Sales <sales@example.test> from Jane <jane-$run@opfmail.test> says 1<2 &" ), 'literal in the subject: ' . $mail['Subject'] );
	opf_ok( false !== strpos( $mail['Text'], "<jane-$run@opfmail.test> says 1<2 &" ) && false === strpos( $mail['Text'], '&lt;' ), 'literal in plain text: ' . $mail['Text'] );
	opf_ok( false === strpos( $mail['HTML'], '<script' ) && false !== strpos( $mail['HTML'], "&lt;jane-$run@opfmail.test&gt;" ), 'escaped in HTML' );
}
opf_ok( false !== strpos( $r['confirmation']['html'], "&lt;jane-$run" ) && false === strpos( $r['confirmation']['html'], '<script' ), 'escaped in the confirmation' );

// Right to left.
opf_ok( false !== strpos( Mailer::page( 't', '<p>x</p>', 'ar' ), 'dir="rtl"' ), 'right to left layout' );

// Failure, retries, giving up, sending again.
$fail = "fail-$run@opfmail.test";
$mid  = Mailer::queue( array( 'recipient' => $fail, 'subject' => "s\r\nBcc: z@opfmail.test", 'body_text' => 'x', 'kind' => 'test' ) );
$row  = Mailer::get( $mid );
opf_ok( false === strpos( $row['subject'], "\n" ), 'no line break can be queued in a subject' );
opf_eq( 0, Mailer::queue( array( 'recipient' => "a@opfmail.test\r\nBcc: b@opfmail.test", 'subject' => 's' ) ), 'a recipient with a line break is refused' );
add_filter( 'pre_wp_mail', '__return_false' );
$waits = array();
for ( $i = 0; $i < 5; $i++ ) {
	$wpdb->update( $table, array( 'next_at' => '2000-01-01 00:00:00' ), array( 'id' => $mid ) );
	$before = time();
	Mailer::run( 1 );
	$row     = Mailer::get( $mid );
	$waits[] = 'queued' === $row['status'] ? (int) round( ( strtotime( $row['next_at'] . ' UTC' ) - $before ) / 60 ) : $row['status'];
}
opf_eq( array( 5, 30, 120, 720, 'failed' ), $waits, 'retry after 5, 30 minutes, 2 and 12 hours, then failed' );
opf_ok( '' !== $row['last_error'], 'with the error' );
remove_filter( 'pre_wp_mail', '__return_false' );
opf_ok( Mailer::resend( $mid ), 'can be sent again' );
mail_run();
opf_eq( 'sent', Mailer::get( $mid )['status'], 'and then goes' );
opf_eq( 1, count( mail_for( $fail ) ), 'once' );

// A row left behind by a process that died.
$dead = Mailer::queue( array( 'recipient' => "dead-$run@opfmail.test", 'subject' => 'd', 'body_text' => 'x' ) );
$wpdb->update( $table, array( 'status' => 'sending', 'next_at' => '2000-01-01 00:00:00', 'attempts' => 1 ), array( 'id' => $dead ) );
mail_run();
opf_eq( 'sent', Mailer::get( $dead )['status'], 'a stale lock is taken over' );

// Two senders at the same time.
for ( $i = 0; $i < 30; $i++ ) {
	$wpdb->insert(
		$table,
		array(
			'recipient'  => "twin$i-$run@opfmail.test",
			'subject'    => "twin $run",
			'body_html'  => '',
			'body_text'  => 'x',
			'headers'    => '[]',
			'last_error' => '',
			'status'     => 'queued',
			'next_at'    => '2000-01-01 00:00:00',
			'created_at' => current_time( 'mysql', true ),
		)
	);
}
$cmd   = 'cd ' . escapeshellarg( ABSPATH ) . ' && wp eval ' . escapeshellarg( 'echo OpenForms\Mailer::run( 100 );' );
$procs = array();
for ( $i = 0; $i < 3; $i++ ) {
	$procs[ $i ] = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes[ $i ] );
}
foreach ( $procs as $i => $proc ) {
	stream_get_contents( $pipes[ $i ][1] );
	proc_close( $proc );
}
mail_run();
$found = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://mail:8025/api/v1/search?limit=200&query=' . rawurlencode( "subject:\"twin $run\"" ) ) ), true );
opf_eq( 30, $found['messages_count'], 'three runs at once send each message once' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE subject = %s', $table, "twin $run" ) );

// A tag naming the e-mail field writes to the visitor, but not without end.
$doc['notifications'] = array( array( 'name' => 'Thanks', 'to' => array( '{field:email}' ), 'subject' => 'Thanks', 'message' => 'Thank you.' ) );
$auto                 = opf_form( $doc, true );
// Eight messages to this address have gone out this hour already.
for ( $i = 0; $i < 8; $i++ ) {
	\OpenForms\Spam\Counter::attempt( 'v' . \OpenForms\Spam\Counter::hash( "flood-$run@opfmail.test" ), 10 );
}
for ( $i = 0; $i < 4; $i++ ) {
	mail_send( $auto, array( 'name' => "A$i", 'email' => "flood-$run@opfmail.test", 'message' => "Number $i" ), false );
}
$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $table, $auto ) );
opf_eq( 4, $n, 'every message is in the log' );
$states = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) n, MAX(last_error) why FROM %i WHERE form_id = %d GROUP BY status ORDER BY status', $table, $auto ), ARRAY_A );
opf_eq( array( 'failed' => '2', 'queued' => '2' ), array_column( $states, 'n', 'status' ), 'ten an hour to one address, the rest marked failed' );
opf_ok( 0 === strpos( $states[0]['why'], 'Not sent: too many' ), 'with a reason to read' );
$doc['notifications'] = array( array( 'name' => 'Both', 'to' => array( $owner ), 'cc' => array( '{field:email}' ), 'subject' => 'S', 'message' => 'M' ) );
$both                 = opf_form( $doc, true );
mail_send( $both, array( 'name' => 'B', 'email' => "flood-$run@opfmail.test", 'message' => 'One more' ), false );
$states = $wpdb->get_results( $wpdb->prepare( 'SELECT recipient, status, headers FROM %i WHERE form_id = %d ORDER BY id', $table, $both ), ARRAY_A );
opf_ok( 2 === count( $states ) && 'queued' === $states[0]['status'] && $owner === $states[0]['recipient'] && false === strpos( $states[0]['headers'], 'flood' ), 'the owner is still told, without the copy' );
opf_ok( isset( $states[1] ) && 'failed' === $states[1]['status'], 'the copy over the limit is in the log' );

// Where the server cannot close the connection, a slow mail server must not be waited for.
$secret = wp_generate_password( 16, false );
$mu     = WPMU_PLUGIN_DIR . "/opf-test-slow-$run.php";
// Only the message of this test is slow: everything else in the queue goes out as usual.
$delay = 4;
file_put_contents( // phpcs:ignore
	$mu,
	"<?php\nif ( isset( \$_SERVER['HTTP_X_OPF_SLOW'] ) && 0 === strpos( \$_SERVER['HTTP_X_OPF_SLOW'], '$secret' ) ) {\n"
	. "if ( '{$secret}ping' === \$_SERVER['HTTP_X_OPF_SLOW'] ) { die( 'ready' ); }\n"
	. "add_filter( 'pre_wp_mail', function ( \$done, \$mail ) { if ( 'slow-$run@opfmail.test' !== \$mail['to'] ) { return \$done; } sleep( $delay ); return true; }, 10, 2 );\n"
	. "if ( '{$secret}bg' === \$_SERVER['HTTP_X_OPF_SLOW'] ) { add_filter( 'openforms_mail_in_background', '__return_true' ); }\n}\n"
);
$slow  = opf_form( array( 'title' => 'opfmail Slow', 'fields' => array( array( 'key' => 'name', 'type' => 'text', 'label' => 'N' ) ), 'notifications' => array( array( 'name' => 'O', 'to' => array( "slow-$run@opfmail.test" ), 'subject' => 'S', 'message' => 'M' ) ) ), true );
$request = function ( $mode, array $post = array() ) use ( $secret ) {
	$home = wp_parse_url( home_url() );
	$curl = curl_init( 'http://wordpress/' );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 60,
			CURLOPT_HTTPHEADER     => array( 'Host: ' . $home['host'] . ':' . $home['port'], 'X-Opf-Slow: ' . $secret . $mode ),
		) + ( $post ? array( CURLOPT_POSTFIELDS => http_build_query( $post ) ) : array() )
	);
	$start = microtime( true );
	$body  = curl_exec( $curl );
	return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), round( microtime( true ) - $start, 2 ), (string) $body );
};
$timed = function ( $mode ) use ( $slow, $request ) {
	mail_run(); // Nothing older in the queue: the request sends its own message.
	return $request(
		$mode,
		array(
			'opf_form' => $slow,
			'opf'      => array( 'name' => "slow $mode" ),
		)
	);
};
// The web server applies a new file when it notices it: wait for that, not for a fixed time.
for ( $i = 0; $i < 150 && 'ready' !== $request( 'ping' )[2]; $i++ ) {
	usleep( 100000 );
}
wp_clear_scheduled_hook( 'opf_mail_event', array( 'now' ) ); // One left by an earlier run would prove nothing.
for ( $i = 0; $i < 3; $i++ ) {
	$waited = $timed( '' );
	if ( $waited[1] >= $delay ) {
		break;
	}
}
$quick  = $timed( 'bg' );
unlink( $mu ); // phpcs:ignore
echo "answer time with a mail server of $delay s: sending at shutdown {$waited[1]} s, in the background {$quick[1]} s\n";
opf_ok( 303 === $waited[0] && $waited[1] >= $delay, "control: sending at shutdown waits ({$waited[1]} s)" );
opf_ok( 303 === $quick[0] && $quick[1] < $delay - 1.5, "in the background the visitor does not wait ({$quick[1]} s)" );
wp_cache_flush(); // The web request changed the schedule, not this process.
opf_ok( false !== wp_next_scheduled( 'opf_mail_event', array( 'now' ) ) || 'queued' !== $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE form_id = %d ORDER BY id DESC LIMIT 1', $table, $slow ) ), 'and the queue is handed to WP-Cron' );
wp_unschedule_event( (int) wp_next_scheduled( 'opf_mail_event', array( 'now' ) ), 'opf_mail_event', array( 'now' ) );

// Test message and digest.
opf_eq( 'sent', Mailer::test( "test-$run@opfmail.test" )['status'], 'test message' );
opf_eq( null, Mailer::test( 'nonsense' ), 'not to nonsense' );
$last  = get_option( 'opf_digest_last' );
$start = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM $table" ); // phpcs:ignore
update_option( 'opf_digest_last', (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}opf_entries" ), false ); // phpcs:ignore
opf_ok( ! Mailer::digest(), 'no digest without news' );
Entries::create( array( 'form_id' => $id, 'status' => 'quarantine', 'data' => array( 'name' => 'x' ) ) );
opf_ok( Mailer::digest(), 'a digest for new quarantined messages' );
opf_ok( ! Mailer::digest(), 'only once' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id > %d AND (kind = 'digest' OR recipient LIKE %s)", $table, $start, '%' . $wpdb->esc_like( '@' . MAIL_HOST ) ) );
update_option( 'opf_digest_last', $last, false );

// Nobody usable in "to": cc, then bcc.
$rows_of = function ( $form ) use ( $wpdb, $table ) {
	return $wpdb->get_results( $wpdb->prepare( 'SELECT recipient, status, headers, last_error, entry_id FROM %i WHERE form_id = %d ORDER BY id', $table, $form ), ARRAY_A );
};
$basic   = array(
	'title'  => 'opfmail Who',
	'fields' => array( array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ), array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ),
);
$with    = function ( array $notification ) use ( $basic ) {
	return opf_form( $basic + array( 'notifications' => array( $notification + array( 'name' => 'N', 'subject' => 'S', 'message' => 'M' ) ) ), true );
};
$f = $with( array( 'to' => array( '{field:email}' ), 'bcc' => array( $owner ) ) );
mail_send( $f, array( 'message' => 'call me on the phone' ), false );
$rows = $rows_of( $f );
opf_ok( 1 === count( $rows ) && $owner === $rows[0]['recipient'] && 'queued' === $rows[0]['status'], 'the hidden copy is written to when "to" is empty' );
$typed = "full-$run@opfmail.test";
for ( $i = 0; $i < 10; $i++ ) {
	\OpenForms\Spam\Counter::attempt( 'v' . \OpenForms\Spam\Counter::hash( $typed ), 10 );
}
$f = $with( array( 'to' => array( '{field:email}' ), 'bcc' => array( $owner ) ) );
mail_send( $f, array( 'email' => $typed, 'message' => 'over the limit' ), false );
$rows = array_column( $rows_of( $f ), 'status', 'recipient' );
opf_eq( 'queued', isset( $rows[ $owner ] ) ? $rows[ $owner ] : '', 'the limit never drops the copy of the owner' );
opf_eq( 'failed', isset( $rows[ $typed ] ) ? $rows[ $typed ] : '', 'and the typed one is in the log' );
$f = $with( array( 'to' => array( $typed ), 'cc' => array( '{field:email}' ) ) );
mail_send( $f, array( 'email' => $typed, 'message' => 'the owner writes in the field' ), false );
opf_eq( 'queued', $rows_of( $f )[0]['status'], 'an address of the owner is not limited' );
$f = $with( array( 'to' => array( '{field:email}' ) ) );
mail_send( $f, array( 'message' => 'nobody to tell' ), false );
$rows = $rows_of( $f );
opf_ok( 1 === count( $rows ) && '' === $rows[0]['recipient'] && 'failed' === $rows[0]['status'] && '' !== $rows[0]['last_error'], 'nobody at all is shown in the mail log' );
opf_ok( $rows && false !== strpos( implode( ' ', array_column( OpenForms\Entries::notes( $rows[0]['entry_id'] ), 'text' ) ), 'no valid recipient' ), 'and in the entry' );

// Plus tags and dots reach the same box; one network has a limit too.
opf_eq( \OpenForms\Spam\Counter::mailbox( 'A.B+x@googlemail.com' ), \OpenForms\Spam\Counter::mailbox( 'ab@gmail.com' ), 'one gmail box' );
opf_eq( 'a.b@opfmail.test', \OpenForms\Spam\Counter::mailbox( 'A.B+x@opfmail.test' ), 'dots count elsewhere' );
$f = $with( array( 'to' => array( '{field:email}' ) ) );
for ( $i = 0; $i < 13; $i++ ) {
	OpenForms\Submission::process( $f, array( 'opf' => array( 'email' => "v$i-$run@opfmail.test", 'message' => "stranger $i" ), 'opf_token' => OpenForms\Submission::token( $f ), 'opf_signals' => '{"keys":9,"ms":9000}' ), array( 'js' => true, 'ip' => '93.44.5.6' ) );
}
$count = array_count_values( array_column( $rows_of( $f ), 'status' ) );
opf_eq( array( 10, 3 ), array( isset( $count['queued'] ) ? $count['queued'] : 0, isset( $count['failed'] ) ? $count['failed'] : 0 ), 'ten strangers an hour from one network' );

// A row that cannot be written is noted and tried again.
$f     = $with( array( 'to' => array( $owner ) ) );
$break = function ( $query ) use ( $table ) {
	return false !== strpos( $query, "INSERT INTO `$table`" ) ? 'BROKEN' : $query;
};
$silent = $wpdb->suppress_errors( true );
add_filter( 'query', $break );
mail_send( $f, array( 'message' => 'the table is broken' ), false );
remove_filter( 'query', $break );
$wpdb->suppress_errors( $silent );
$entry = OpenForms\Entries::query( array( 'form' => $f, 'status' => 'all' ) )['items'][0];
opf_eq( 0, count( $rows_of( $f ) ), 'no row' );
opf_ok( false !== strpos( implode( ' ', array_column( OpenForms\Entries::notes( $entry['id'] ), 'text' ) ), 'tried again' ), 'noted on the entry' );
mail_run();
opf_ok( 1 === count( $rows_of( $f ) ) && 'sent' === $rows_of( $f )[0]['status'], 'written and sent at the next run' );
opf_done();
