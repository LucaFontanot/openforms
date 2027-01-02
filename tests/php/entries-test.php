<?php
/**
 * The list, its actions, the panel routes and the export.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Exporter;
use Liberonda\Forms\Submission;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
$run = strtolower( wp_generate_password( 6, false ) );

$id = liberonda_forms_make(
	array(
		'title'         => 'Entries list',
		'language'      => 'it_IT',
		'fields'        => array(
			array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail' ),
			array( 'key' => 'amount', 'type' => 'number', 'label' => 'Amount', 'decimals' => 2 ),
			array( 'key' => 'pass', 'type' => 'password', 'label' => 'Password' ),
		),
		'notifications' => array( array( 'name' => 'O', 'to' => array( "o-$run@example.test" ), 'subject' => 'S', 'message' => 'M' ) ),
	),
	true
);

$add = function ( $data, $status = 'new' ) use ( $id ) {
	$entry = Entries::create( array( 'form_id' => $id, 'version' => 1, 'status' => $status, 'lang' => 'it_IT', 'data' => $data, 'spam_score' => 'quarantine' === $status ? 80 : 0, 'spam_reasons' => array() ) );
	if ( 'quarantine' === $status ) {
		Entries::note( $entry, 'quarantined', 'event' );
	}
	return $entry;
};
$a = $add( array( 'name' => '=HYPERLINK("http://x","y")', 'email' => "a-$run@example.test", 'amount' => '-5' ) );
$b = $add( array( 'name' => "+39 <b>bold</b> ' OR 1=1 --", 'email' => "b-$run@example.test", 'amount' => '12.50' ) );
$q = $add( array( 'name' => '@SUM(1)', 'email' => "q-$run@example.test" ), 'quarantine' );
$mails = function ( $entry ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id = %d', $wpdb->prefix . 'liberonda_forms_mail', $entry ) );
};
$hooks = 0;
add_action(
	'liberonda_forms_entry_created',
	function () use ( &$hooks ) {
		$hooks++;
	}
);

// Query.
liberonda_forms_eq( 2, Entries::query( array( 'form' => $id ) )['total'], 'quarantine is not in the list' );
liberonda_forms_eq( 1, Entries::query( array( 'form' => $id, 'status' => 'quarantine' ) )['total'], 'it has its own' );
liberonda_forms_eq( 1, Entries::query( array( 'form' => $id, 'search' => "b-$run@" ) )['total'], 'search' );
liberonda_forms_eq( 0, Entries::query( array( 'form' => $id, 'search' => "%' OR '1'='1" ) )['total'], 'SQL in the search is text' );
liberonda_forms_ok( is_wp_error( Entries::query( array( 'form' => $id, 'search' => array( 'x' ), 'order' => 'DESC; DROP', 'status' => array( "x'" ), 'from' => "1' OR 1", 'page' => -4, 'per_page' => 'x' ) ) ), 'junk filters are an error, never everything' );
liberonda_forms_eq( 1, Entries::query( array( 'form' => $id, 'field' => 'amount', 'value' => '12.50' ) )['total'], 'filter by value' );
liberonda_forms_eq( 2, Entries::query( array( 'form' => $id, 'from' => wp_date( 'Y-m-d' ), 'to' => wp_date( 'Y-m-d' ) ) )['total'], 'filter by day' );
$counts = Entries::counts( $id );
liberonda_forms_ok( 2 === $counts['new'] && 1 === $counts['quarantine'], 'counts' );

// Routes: nobody and a subscriber get nothing.
$routes = array(
	array( 'GET', '/admin/entries', null ),
	array( 'GET', "/admin/entries/$a", null ),
	array( 'PATCH', "/admin/entries/$a", array( 'status' => 'spam' ) ),
	array( 'DELETE', "/admin/entries/$a", null ),
	array( 'POST', '/admin/entries/bulk', array( 'ids' => array( $a ), 'action' => 'delete' ) ),
	array( 'POST', "/admin/entries/$a/notes", array( 'text' => 'x' ) ),
	array( 'GET', '/admin/mail', null ),
	array( 'POST', '/admin/mail/1/resend', null ),
	array( 'GET', '/admin/mail/1', null ),
	array( 'POST', '/admin/mail/test', array( 'to' => 'x@example.test' ) ),
);
$login      = 'sub' . $run;
$subscriber = wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'user_email' => "$login@example.test" ) );
foreach ( array( 0 => 401, $subscriber => 403 ) as $user => $expected ) {
	wp_set_current_user( $user );
	foreach ( $routes as $route ) {
		list( $code ) = liberonda_forms_rest( $route[0], $route[1], $route[2] );
		liberonda_forms_eq( $expected, $code, "{$route[0]} {$route[1]} as user $user" );
	}
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $subscriber );
liberonda_forms_ok( 'new' === Entries::get( $a )['status'], 'nothing changed' );

$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );
list( $code, $list ) = liberonda_forms_rest( 'GET', '/admin/entries' );
liberonda_forms_eq( 200, $code, 'an administrator lists' );
$request = new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/entries' );
$request->set_query_params( array( 'form' => $id ) );
$list = rest_do_request( $request )->get_data();
liberonda_forms_eq( 2, $list['total'], 'with filters' );
liberonda_forms_eq( array( 'key', 'label', 'type', 'text', 'value', 'sensitive' ), array_keys( $list['items'][0]['fields'][0] ), 'fields ready to show' );
list( $code, $one ) = liberonda_forms_rest( 'GET', "/admin/entries/$a" );
liberonda_forms_ok( 200 === $code && isset( $one['notes'], $one['mail'], $one['reasons'] ), 'one with notes, mail and reasons' );
list( $code ) = liberonda_forms_rest( 'GET', '/admin/entries/999999999' );
liberonda_forms_eq( 404, $code, 'unknown entry' );
list( , $one ) = liberonda_forms_rest( 'POST', "/admin/entries/$a/notes", array( 'text' => 'Call Jane <jane@example.test> <script>x</script>' ) );
liberonda_forms_eq( 'Call Jane <jane@example.test> <script>x</script>', end( $one['notes'] )['text'], 'a note is kept as written' );

// Editing, in a language with a decimal comma.
add_filter( 'determine_locale', function () { return 'it_IT'; } );
add_filter( 'locale', function () { return 'it_IT'; } );
list( $code, $one ) = liberonda_forms_rest( 'PATCH', "/admin/entries/$b", array( 'values' => array( 'amount' => '12.50', 'name' => 'Edited <x>', 'pass' => 'zzzzzzzzzz', 'nope' => '1' ) ) );
liberonda_forms_eq( 200, $code, 'a canonical number is accepted in it_IT' );
$data = Entries::get( $b )['data'];
liberonda_forms_ok( 0 === strpos( $data['amount'], '12.5' ) && 'Edited <x>' === $data['name'] && ! isset( $data['pass'], $data['nope'] ), 'and saved; passwords and unknown keys are not' );
list( $code ) = liberonda_forms_rest( 'PATCH', "/admin/entries/$b", array( 'values' => array( 'amount' => 'twelve' ) ) );
liberonda_forms_eq( 422, $code, 'a wrong number is refused' );
list( $code ) = liberonda_forms_rest( 'PATCH', "/admin/entries/$b", array( 'values' => array( 'email' => array( 'a' => 'b' ) ) ) );
liberonda_forms_ok( 200 === $code, 'an array clears the field, no crash' );
remove_all_filters( 'determine_locale' );
remove_all_filters( 'locale' );
$submitted = Submission::process(
	$id,
	array( 'liberonda_forms' => array( 'amount' => '1.234,50' ), 'liberonda_forms_lang' => 'it_IT', 'liberonda_forms_token' => Submission::token( $id ), 'liberonda_forms_signals' => '{"keys":5,"ms":9000}' ),
	array( 'js' => true, 'ip' => '192.0.2.200' )
);
liberonda_forms_eq( 'ok', $submitted['status'], 'an Italian number is read with the form language' );
$sent = Entries::query( array( 'form' => $id, 'per_page' => 1 ) )['items'][0];
liberonda_forms_eq( 0, strpos( $sent['data']['amount'], '1234.5' ), 'as ' . $sent['data']['amount'] );
liberonda_forms_eq( 'invalid', Submission::process( $id, array( 'liberonda_forms' => array( 'amount' => 'abc' ) ), array( 'js' => true ) )['status'], 'an unreadable number is never saved' );
Entries::delete( $sent['id'] );
$hooks = 0;

// Quarantine: bulk "read" does not let it through, release does, once.
list( , $done ) = liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $q ), 'action' => 'read' ) );
liberonda_forms_ok( 0 === $done['done'] && 'quarantine' === Entries::get( $q )['status'] && 0 === $mails( $q ), 'mark as read leaves it' );
liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $q ), 'action' => 'trash' ) );
liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $q ), 'action' => 'restore' ) );
liberonda_forms_ok( 'quarantine' === Entries::get( $q )['status'] && 0 === $mails( $q ) && 0 === $hooks, 'trash and restore bring it back to quarantine' );
liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $q ), 'action' => 'release' ) );
liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $q ), 'action' => 'release' ) );
liberonda_forms_ok( 'new' === Entries::get( $q )['status'] && 1 === $mails( $q ) && 1 === $hooks, 'released: mail and hooks once' );
liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $q ), 'action' => 'reject' ) );
liberonda_forms_eq( 'spam', Entries::get( $q )['status'], 'rejected' );

// An international domain: stored in ASCII, found by both spellings.
$idn = liberonda_forms_make( array( 'title' => 'IDN', 'fields' => array( array( 'key' => 'email', 'type' => 'email', 'label' => 'E' ) ) ), true );
Liberonda\Forms\Submission::process( $idn, array( 'liberonda_forms' => array( 'email' => 'info@müller.de' ) ), array( 'js' => false, 'ip' => '93.9.9.9' ) );
$found = function ( $term ) use ( $idn ) {
	return Entries::query( array( 'form' => $idn, 'status' => 'all', 'search' => $term ) )['total'];
};
liberonda_forms_eq( array( 1, 1, 1, 1 ), array( $found( 'info@müller.de' ), $found( 'info@xn--mller-kva.de' ), $found( 'müller' ), $found( 'müller.de' ) ), 'search finds both spellings' );
$one = Entries::query( array( 'form' => $idn, 'status' => 'all' ) )['items'][0];
liberonda_forms_eq( 'info@xn--mller-kva.de', $one['data']['email'], 'stored in ASCII' );
liberonda_forms_eq( 'info@müller.de', Liberonda\Forms\Merge_Tags::rows( Entries::doc( $one ), $one )[0]['text'], 'read as written' );
liberonda_forms_eq( Entries::email_hash( 'info@müller.de' ), $one['email_hash'], 'one hash' );
liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $a ), 'action' => 'archive' ) );
liberonda_forms_eq( 'archived', Entries::get( $a )['status'], 'archived' );
list( $code ) = liberonda_forms_rest( 'POST', '/admin/entries/bulk', array( 'ids' => array( $a ), 'action' => 'explode' ) );
liberonda_forms_eq( 400, $code, 'unknown action' );

// Export.
$out = fopen( 'php://temp', 'w+' );
Exporter::write( 'csv', array( 'form' => $id ), $out );
rewind( $out );
$csv = stream_get_contents( $out );
liberonda_forms_eq( "\xEF\xBB\xBF", substr( $csv, 0, 3 ), 'UTF-8 with BOM' );
liberonda_forms_ok( false !== strpos( $csv, "'=HYPERLINK" ), 'a formula is made harmless' );
liberonda_forms_ok( false !== strpos( $csv, ',-5' ), 'a negative number stays a number' );
liberonda_forms_eq( "'\tx", Exporter::cell( "\tx" ), 'tab' );
liberonda_forms_eq( "'\r'=1", Exporter::cell( "\r=1" ), 'a line break at the start, and the formula after it' );
foreach ( array( '@SUM(1)', '+1+1', '-1+1' ) as $value ) {
	liberonda_forms_eq( "'" . $value, Exporter::cell( $value ), 'harmless: ' . trim( $value ) );
}
$out = fopen( 'php://temp', 'w+' );
Exporter::write( 'json', array( 'form' => $id, 'status' => 'all' ), $out );
rewind( $out );
$json = json_decode( stream_get_contents( $out ), true );
liberonda_forms_eq( 3, count( (array) $json ), 'JSON with the chosen statuses: ' . wp_json_encode( $json ) . wp_json_encode( Entries::counts( $id ) ) );
$curl = curl_init( 'http://wordpress/wp-admin/admin-post.php?action=liberonda_forms_export' );
curl_setopt_array( $curl, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array( 'Host: ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT ) ) ) );
$body = (string) curl_exec( $curl );
liberonda_forms_ok( false === strpos( $body, $run ), 'no export without login' );

// Correcting choices: what the field offers comes with the entry, and what it holds stays allowed.
$pick = liberonda_forms_make(
	array(
		'title'    => 'Entries choices',
		'language' => 'en_US',
		'fields'   => array(
			array( 'key' => 'where', 'type' => 'select', 'label' => 'Where', 'choices_from' => 'countries' ),
			array( 'key' => 'many', 'type' => 'checkboxes', 'label' => 'Many', 'none' => true, 'options' => array( array( 'value' => 'x', 'label' => 'Ics' ), array( 'value' => 'y', 'label' => 'Ypsilon' ) ) ),
			array( 'key' => 'day', 'type' => 'date', 'label' => 'Day', 'with_time' => true, 'time_min' => '10:00', 'time_max' => '11:00', 'time_step' => 30 ),
		),
	),
	true
);
$held = Entries::create( array( 'form_id' => $pick, 'version' => 1, 'status' => 'new', 'lang' => 'it_IT', 'data' => array( 'where' => 'IT', 'many' => array( 'x', 'gone' ), 'day' => '2027-01-04 10:00' ), 'spam_score' => 0, 'spam_reasons' => array() ) );
list( , $one ) = liberonda_forms_rest( 'GET', "/admin/entries/$held" );
$sent = array_column( $one['fields'], null, 'key' );
$in_italian = Liberonda\Forms\Languages::in(
	'it_IT',
	static function () {
		return Liberonda\Forms\Countries::name( 'DE', determine_locale() );
	}
);
liberonda_forms_eq( $in_italian, array_column( $sent['where']['options'], 'label', 'value' )['DE'] ?? '', 'choices of the site, in the language of the entry' );
liberonda_forms_eq( array( 'x', 'y', '__none__' ), array_column( $sent['many']['options'], 'value' ), 'choices written by hand, and none of these' );
liberonda_forms_eq( array( '10:00', '10:30', '11:00' ), array_column( $sent['day']['times'], 'value' ), 'times of a date' );
list( $code ) = liberonda_forms_rest( 'PATCH', "/admin/entries/$held", array( 'values' => array( 'many' => array( 'x', 'gone', 'y' ), 'day' => '2027-01-04 11:00', 'where' => 'FR' ) ) );
liberonda_forms_eq( 200, $code, 'a choice no longer offered does not stop the rest' );
liberonda_forms_eq( array( 'where' => 'FR', 'many' => array( 'x', 'gone', 'y' ), 'day' => '2027-01-04 11:00' ), Entries::get( $held )['data'], 'all three changed' );
list( $code ) = liberonda_forms_rest( 'PATCH', "/admin/entries/$held", array( 'values' => array( 'many' => array( 'never' ) ) ) );
liberonda_forms_eq( 422, $code, 'one that never was is refused' );
Entries::delete( $held );

// A document that never went through the sanitiser may lack what came later.
$bare = Liberonda\Forms\Forms::published( $pick );
$bare['confirmations'] = array( array( 'id' => 'c1', 'type' => 'url', 'url' => 'https://example.com/', 'message' => '', 'when' => null ) );
liberonda_forms_eq( array( 'type' => 'redirect', 'url' => 'https://example.com/' ), Liberonda\Forms\Confirmation::pick( $bare, array( 'lang' => 'en_US', 'data' => array() ) )[1], 'a confirmation without a delay' );
unset( $bare['confirmations'], $bare['notifications'] );
liberonda_forms_ok( is_array( Liberonda\Forms\Abilities_Kept::decides( $bare ) ) && array() === Liberonda\Forms\After\Parts::keys( $bare ), 'a document without those groups' );

liberonda_forms_rest( 'DELETE', "/admin/entries/$b" );
liberonda_forms_eq( null, Entries::get( $b ), 'deleted' );
list( , $test ) = liberonda_forms_rest( 'POST', '/admin/mail/test', array( 'to' => "t-$run@example.test" ) );
liberonda_forms_eq( 'sent', $test['status'], 'test mail' );
list( $code ) = liberonda_forms_rest( 'POST', '/admin/mail/test', array( 'to' => "a@example.test\r\nBcc: x@y.it" ) );
liberonda_forms_eq( 400, $code, 'no injected test address' );
$mid = Liberonda\Forms\Mailer::queue( array( 'recipient' => "m-$run@example.test", 'subject' => 'S', 'body_html' => '<a href="http://x/?liberonda_forms_receipt=abc.DEF-1_2">r</a> ••••', 'body_text' => 'http://x/?liberonda_forms_receipt=abc.DEF-1_2', 'status' => 'held', 'kind' => 'test' ) );
list( $code, $full ) = liberonda_forms_rest( 'GET', "/admin/mail/$mid" );
liberonda_forms_ok( 200 === $code && "m-$run@example.test" === $full['recipient'] && false !== strpos( $full['body_html'], '••••' ), 'one mail with its bodies' );
liberonda_forms_ok( false === strpos( $full['body_html'] . $full['body_text'], 'abc.DEF' ), 'without the private link' );
list( , $list ) = liberonda_forms_rest( 'GET', '/admin/mail' );
liberonda_forms_ok( ! isset( $list['items'][0]['body_html'] ) && ! isset( $list['items'][0]['body_text'] ), 'the list stays light' );
list( $code ) = liberonda_forms_rest( 'GET', '/admin/mail/999999999' );
liberonda_forms_eq( 404, $code, 'unknown mail' );
$wpdb->query( "DELETE FROM {$wpdb->prefix}liberonda_forms_mail WHERE kind = 'test'" ); // phpcs:ignore

// Long keys keep their parts searchable.
$long  = str_repeat( 'k', 40 );
$parts = array(
	'address'   => array( array( 'country' => 'IT', 'line1' => 'Via Roma 1', 'city' => 'Trieste', 'postcode' => '34100', 'state' => 'TS' ), 'city' ),
	'name'      => array( array( 'first' => 'Maria', 'last' => 'Rossi' ), 'last' ),
	'daterange' => array( array( 'from' => '2027-01-10', 'to' => '2027-01-12' ), 'to' ),
);
foreach ( $parts as $type => $case ) {
	$form  = liberonda_forms_make( array( 'title' => "Long $type", 'fields' => array( array( 'key' => $long, 'type' => $type, 'label' => 'L' ) ) ), true );
	$saved = Liberonda\Forms\Submission::process( $form, array( 'liberonda_forms' => array( $long => $case[0] ), 'liberonda_forms_token' => Liberonda\Forms\Submission::token( $form ), 'liberonda_forms_signals' => '{"keys":9,"ms":9000}' ), array( 'js' => true ) );
	liberonda_forms_eq( 'ok', $saved['status'], "a 40 character key works for $type" );
	liberonda_forms_eq( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d AND field_key = %s', $wpdb->prefix . 'liberonda_forms_values', $form, $long . '.' . $case[1] ) ), "with its parts for $type" );
}

// An engine without transactions leaves nothing that looks like a stored message.
$form   = liberonda_forms_make( array( 'title' => 'Half', 'fields' => array( array( 'key' => 'message', 'type' => 'textarea', 'label' => 'M' ) ) ), true );
$record = array( 'form_id' => $form, 'data' => array( 'message' => 'half stored' ), 'submission_key' => md5( "half$form" ) );
$break  = function ( $query ) {
	if ( preg_match( '/^(START TRANSACTION|ROLLBACK)/', $query ) ) {
		return 'SELECT 1';
	}
	return false !== strpos( $query, 'INSERT INTO `' . Liberonda\Forms\Install::table( 'values' ) ) ? 'BROKEN' : $query;
};
$silent = $wpdb->suppress_errors( true );
add_filter( 'query', $break );
liberonda_forms_eq( 0, Entries::create( $record ), 'not stored' );
remove_filter( 'query', $break );
$wpdb->suppress_errors( $silent );
liberonda_forms_eq( null, Entries::by_key( $record['submission_key'] ), 'the leftover is never taken for a double click' );
liberonda_forms_eq( 0, Entries::query( array( 'form' => $form, 'status' => 'all' ) )['total'], 'and is removed' );

// A table without four byte characters still gets the message.
$charset = function () use ( $wpdb ) {
	foreach ( array( 'col_meta', 'table_charset' ) as $name ) {
		$property = new ReflectionProperty( 'wpdb', $name );
		$property->setAccessible( true );
		$property->setValue( $wpdb, array() );
	}
};
$was = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', Liberonda\Forms\Install::table( 'values' ) ) )->Collation; // phpcs:ignore
$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i CONVERT TO CHARACTER SET utf8mb3', Liberonda\Forms\Install::table( 'values' ) ) );
$charset();
$id_emoji = Entries::create( array( 'form_id' => $form, 'data' => array( 'message' => "grazie \xF0\x9F\x98\x80 \xF0\xA0\xAE\xB7" ) ) );
$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i CONVERT TO CHARACTER SET utf8mb4 COLLATE ' . esc_sql( $was ), Liberonda\Forms\Install::table( 'values' ) ) ); // phpcs:ignore
$charset();
liberonda_forms_ok( $id_emoji > 0, 'emoji on a utf8mb3 table are stored' );
liberonda_forms_eq( "grazie \xF0\x9F\x98\x80 \xF0\xA0\xAE\xB7", $id_emoji ? Entries::get( $id_emoji )['data']['message'] : '', 'and read back' );

// Formulas inside a cell.
foreach ( array( '=1+1', ' =1+1', "\n=1+1", 'ciao;=1+1', "a\t+A1", 'a, -SUM(1)', "x\r\n@cmd", "\xEF\xBC\x9D1+1" ) as $formula ) {
	liberonda_forms_ok( ! preg_match( '/(^|[,;\t\r\n])[ "]*([=+\-@]|\xEF\xBC\x9D)/u', Liberonda\Forms\Exporter::cell( $formula ) ), 'neutralised: ' . wp_json_encode( $formula ) );
}
foreach ( array( '-5', 'ciao, -5', 'a-b=c', 'mario@rossi.it' ) as $plain ) {
	liberonda_forms_eq( $plain, Liberonda\Forms\Exporter::cell( $plain ), "left alone: $plain" );
}
// ---------------------------------------------------------------- what an owner and a visitor read.
$read = liberonda_forms_make(
	array(
		'title'  => 'lbf read [x](y)',
		'fields' => array(
			array( 'key' => 'ok', 'type' => 'text', 'label' => "Ho letto l'[informativa sulla privacy](privacy)." ),
			array( 'key' => 'who', 'type' => 'text', 'label' => 'Who are you?' ),
			array( 'key' => 'price', 'type' => 'text', 'label' => 'Price:' ),
		),
	),
	true
);
$one  = Entries::create(
	array(
		'form_id' => $read,
		'version' => 1,
		'status'  => 'new',
		'lang'    => 'it_IT',
		'data'    => array( 'ok' => 'yes', 'who' => 'a;=1+1', 'price' => '-5,5' ),
	)
);
$csv  = function ( $format = 'csv' ) use ( $read ) {
	$out = fopen( 'php://temp', 'w+' );
	Exporter::write( $format, array( 'form' => $read ), $out );
	rewind( $out );
	return stream_get_contents( $out );
};
$head = function ( $text, $mark ) {
	return str_getcsv( substr( strtok( $text, "\n" ), 3 ), $mark, '"', '' );
};
$text = $csv();
liberonda_forms_eq( array( "Ho letto l'informativa sulla privacy", 'Who are you?', 'Price' ), array_slice( $head( $text, ',' ), -3 ), 'headings are plain text' );
liberonda_forms_ok( false !== strpos( $text, ',"lbf read [x](y)",' ) && false !== strpos( $text, ',New,' ), 'the title of the form and the status in words' );
liberonda_forms_ok( false !== strpos( $csv( 'json' ), '"status":"new"' ), 'JSON keeps the machine value' );
global $wp_locale;
$point                                     = $wp_locale->number_format['decimal_point'];
$wp_locale->number_format['decimal_point'] = ',';
$text                                      = $csv();
$wp_locale->number_format['decimal_point'] = $point;
$line                                      = str_getcsv( explode( "\n", $text )[1], ';', '"', '' );
liberonda_forms_eq( "\xEF\xBB\xBF", substr( $text, 0, 3 ), 'BOM with a semicolon too' );
liberonda_forms_eq( array( 'yes', "a;'=1+1", '-5,5' ), array_slice( $line, -3 ), 'a comma as decimal mark: semicolons, and no formula gets through' );
$tab = function () {
	return "\t";
};
add_filter( 'liberonda_forms_csv_separator', $tab );
liberonda_forms_ok( count( $head( $csv(), "\t" ) ) > 5, 'a filter chooses the separator' );
remove_filter( 'liberonda_forms_csv_separator', $tab );
$rows = Liberonda\Forms\Merge_Tags::rows( Entries::doc( Entries::get( $one ) ), Entries::get( $one ), array( 'mask' => false ) );
liberonda_forms_eq(
	"Ho letto l'informativa sulla privacy: yes\nWho are you? a;=1+1\nPrice: -5,5",
	Liberonda\Forms\Merge_Tags::table( $rows, 'text' ),
	'one colon, and none after a question'
);
$date = function ( $out ) {
	return "WPDATE $out";
};
add_filter( 'wp_date', $date );
$page = Liberonda\Forms\Receipt::page( Liberonda\Forms\Settings::sign( 'receipt', array( 'e' => $one, 'x' => time() + 600 ), 600 ) );
remove_filter( 'wp_date', $date );
liberonda_forms_eq( 2, substr_count( $page['html'], 'WPDATE' ), 'both dates of the page are written in its language' );
Liberonda\Forms\Forms::delete( $read );

liberonda_forms_done();
