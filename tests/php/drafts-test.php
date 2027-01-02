<?php
/**
 * Answers that are not sent yet: what is kept, who can open it, when it goes.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Drafts;
use Liberonda\Forms\Drafts\Clock;
use Liberonda\Forms\Drafts\Kept;
use Liberonda\Forms\Drafts\Options;
use Liberonda\Forms\Drafts\Personal;
use Liberonda\Forms\Drafts\Plain;
use Liberonda\Forms\Drafts\Saving;
use Liberonda\Forms\Drafts\Store;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Form_Check;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Upload_Store;

global $wpdb;
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
$table = Install::table( 'drafts' );
$run   = strtolower( wp_generate_password( 6, false ) );
$was   = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null; // phpcs:ignore WordPress.Security

// Each call from another network, so that the limits of one test do not stop the next.
$visitor = static function () {
	$_SERVER['REMOTE_ADDR'] = wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.7';
};

/** Posts as the script does: a form body, without a user. */
function draft_post( $form, $path, array $body ) {
	wp_set_current_user( 0 );
	$request = new WP_REST_Request( 'POST', '/liberonda-forms/v1/draft/' . $form . $path );
	$request->set_body_params( $body );
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ), $response->get_headers() );
}

/** A form with a bit of everything. */
function draft_doc( array $drafts, array $more = array() ) {
	return array(
		'title'         => 'Draft test',
		'language'      => 'en_US',
		'fields'        => array_merge(
			array(
				array( 'key' => 'who', 'type' => 'text', 'label' => 'Name', 'required' => true ),
				array( 'key' => 'mail', 'type' => 'email', 'label' => 'E-mail' ),
				array( 'key' => 'pick', 'type' => 'checkboxes', 'label' => 'Pick', 'options' => array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B' ) ) ),
				array( 'key' => 'pass', 'type' => 'password', 'label' => 'Password' ),
				array( 'key' => 'iban', 'type' => 'text', 'label' => 'Account', 'sensitive' => true ),
				array( 'key' => 'sign', 'type' => 'signature', 'label' => 'Signature' ),
				array( 'key' => 'ok', 'type' => 'privacy', 'label' => 'I have read the notice' ),
			),
			$more
		),
		'settings'      => array( 'drafts' => $drafts ),
		'notifications' => array(),
	);
}
$answers = array(
	'who'  => 'Ada <b>',
	'mail' => "ada-$run@example.test",
	'pick' => array( 'a', 'b' ),
	'pass' => 'hunter2hunter2',
	'iban' => 'IT60X054',
	'sign' => 'data:image/png;base64,AAAA',
	'gone' => 'not a field',
);
$mails   = static function ( $form, $kind ) use ( $wpdb ) {
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d AND kind = %s ORDER BY id', Install::table( 'mail' ), $form, $kind ), ARRAY_A );
};
$rows    = static function ( $form ) use ( $wpdb, $table ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $table, $form ) );
};

/* Settings. */

$clean = Schema::sanitize( draft_doc( array( 'browser' => true, 'browser_days' => 900, 'later' => '1', 'button' => '<b>Later</b>', 'consent_field' => 'not a key!', 'remind_message' => '<p>Hi</p><script>x</script>', 'odd' => 1 ) ) );
$set   = $clean['settings']['drafts'];
liberonda_forms_ok( $set['browser'] && $set['browser_days'] >= 1 && $set['browser_days'] <= 90, 'days stay within their limits' );
liberonda_forms_ok( ! isset( $set['odd'] ) && '' === $set['consent_field'] && false === strpos( $set['remind_message'] . $set['button'], '<script' ), 'nothing unknown or unsafe is stored' );
liberonda_forms_eq( $clean, Schema::sanitize( $clean ), 'clean settings stay as they are' );
$off = Options::of( Schema::sanitize( array( 'fields' => array() ) ) );
liberonda_forms_ok( ! $off['browser'] && ! $off['later'] && ! $off['unfinished'] && ! $off['remind'], 'everything is off by default' );

$codes = array_column( Form_Check::issues( Schema::sanitize( draft_doc( array( 'unfinished' => true, 'consent_field' => 'nobody', 'remind' => true ) ) ) ), 'code' );
liberonda_forms_ok( in_array( 'drafts_consent', $codes, true ), 'a consent field that is gone is an error' );

/* Off: nothing on the page, and nothing can be saved. */

$none = liberonda_forms_make( draft_doc( array() ), true );
liberonda_forms_ok( false === strpos( Renderer::form( $none ), 'lbf-draft' ), 'a form without drafts shows nothing of them' );
$visitor();
liberonda_forms_eq( 403, draft_post( $none, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => $answers ) )[0], 'a form without drafts saves nothing' );

/* Saving and opening. */

$later = liberonda_forms_make( draft_doc( array( 'later' => true, 'later_days' => 10, 'remind' => true ) ), true );
$html  = Renderer::form( $later );
liberonda_forms_ok( false !== strpos( $html, 'name="liberonda_forms_draft" value="save"' ) && false !== strpos( $html, '<noscript><div class="lbf-draft-back">' ), 'the button, and the box for a browser without JavaScript' );
$visitor();
$saved = draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => $answers, 'liberonda_forms_lang' => 'en_US', 'liberonda_forms_address' => home_url( '/some-page/?a=1&liberonda_forms_done=x#y' ) ) );
liberonda_forms_eq( 200, $saved[0], 'saved' );
liberonda_forms_ok( isset( $saved[2]['Cache-Control'] ) && false !== strpos( $saved[2]['Cache-Control'], 'no-store' ), 'the answer is never cached' );
$token = $saved[1]['token'];
liberonda_forms_ok( 1 === preg_match( '/^[0-9a-f]{64}$/D', $token ), 'the token has 32 random bytes' );
liberonda_forms_eq( home_url( '/some-page/?a=1' ) . '#lbf-draft=' . $later . '.' . $token, $saved[1]['link'], 'the link has the token after #' );
$raw = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d', $table, $later ), ARRAY_A );
liberonda_forms_ok( false === strpos( implode( '|', array_map( 'strval', $raw ) ), $token ), 'the table does not hold the token' );
foreach ( array( 'hunter2', 'IT60X054', 'base64', 'not a field' ) as $secret ) {
	liberonda_forms_ok( false === strpos( $raw['data'], $secret ), 'never kept: ' . $secret );
}
liberonda_forms_eq( '0', (string) $raw['shown'], 'the owner may not read what a person saved' );

$opened = draft_post( $later, '/open', array( 'liberonda_forms_draft_token' => $token, 'liberonda_forms_lang' => 'en_US' ) );
liberonda_forms_eq( array( 'who' => 'Ada <b>', 'mail' => "ada-$run@example.test", 'pick' => array( 'a', 'b' ) ), $opened[1]['answers'], 'the answers come back as they were typed' );
liberonda_forms_eq( array(), $opened[1]['notes'], 'nothing to say when the form is the same' );
liberonda_forms_eq( 404, draft_post( $later, '/open', array( 'liberonda_forms_draft_token' => str_repeat( 'a', 64 ) ) )[0], 'another token opens nothing' );
liberonda_forms_eq( 404, draft_post( $none, '/open', array( 'liberonda_forms_draft_token' => $token ) )[0], 'nor does the token with another form' );
liberonda_forms_eq( null, Store::find( array( $token ), $later ), 'a token that is no text opens nothing' );

$foreign = draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms_draft_token' => $token, 'liberonda_forms' => array( 'who' => 'Bea' ), 'liberonda_forms_address' => 'https://evil.example/page' ) );
liberonda_forms_ok( 0 === strpos( $foreign[1]['link'], home_url( '/' ) ), 'a link never leads to another site' );
liberonda_forms_ok( 1 === $rows( $later ) && $token === $foreign[1]['token'], 'saving again changes the same draft' );

/* The form changes meanwhile. */

$doc           = Forms::get( $later )['doc'];
$doc['fields'] = array_values(
	array_filter(
		$doc['fields'],
		static function ( $field ) {
			return 'mail' !== $field['key'];
		}
	)
);
Forms::save( $later, $doc );
Forms::publish( $later );
$opened = draft_post( $later, '/open', array( 'liberonda_forms_draft_token' => $token ) );
liberonda_forms_ok( array( 'who' => 'Bea' ) === $opened[1]['answers'] && 1 === count( $opened[1]['notes'] ), 'what still fits comes back, and the visitor is told' );

/* The link by e-mail. */

$to = "friend-$run@example.test";
liberonda_forms_eq( 422, draft_post( $later, '/mail', array( 'liberonda_forms_draft_token' => $token, 'email' => 'nobody' ) )[0], 'what is no address is refused' );
$first = draft_post( $later, '/mail', array( 'liberonda_forms_draft_token' => $token, 'email' => $to ) );
$again = draft_post( $later, '/mail', array( 'liberonda_forms_draft_token' => $token, 'email' => "other-$run@example.test" ) );
liberonda_forms_ok( 200 === $first[0] && $first[1] === $again[1], 'the same answer whatever the address' );
$row = Store::find( $token, $later );
liberonda_forms_ok( null !== $row['remind_at'] && "other-$run@example.test" === $row['data']['remind'], 'a reminder is planned for who asked for the link' );
foreach ( $mails( $later, 'draft' ) as $mail ) {
	liberonda_forms_ok( false !== strpos( html_entity_decode( $mail['body_html'] ), 'lbf-draft=' . $later . '.' . $token ), 'the e-mail holds the link' );
	liberonda_forms_ok( false === strpos( $mail['body_html'] . $mail['subject'], 'Bea' ), 'and no answer' );
	do_action( 'liberonda_forms_mail_sent', (int) $mail['id'], array( 'kind' => 'draft' ) );
}
liberonda_forms_eq( array(), $mails( $later, 'draft' ), 'an e-mail with a link leaves the table once it is sent' );

/* One reminder. */

$wpdb->update( $table, array( 'remind_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $row['id'] ) );
Clock::work();
Clock::work();
$sent = $mails( $later, 'reminder' );
liberonda_forms_eq( 1, count( $sent ), 'one reminder, also when WP-Cron runs twice' );
liberonda_forms_ok( $sent && 1 === preg_match( '/lbf-draft=\d+\.([0-9a-f]{64})/', $sent[0]['body_html'], $second ) && $second[1] !== $token, 'with a link of its own' );
liberonda_forms_ok( null !== Store::find( $second[1], $later ) && null !== Store::find( $token, $later ), 'and both links work' );
$visitor();
draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms_draft_token' => $token, 'liberonda_forms' => array( 'who' => 'Bea B' ) ) );
liberonda_forms_eq( null, Store::find( $token, $later )['remind_at'], 'who was reminded is not reminded again' );

/* Sending, starting again, and the end. */

$visitor();
$result = Submission::process(
	$later,
	array(
		'liberonda_forms'             => array( 'who' => 'Bea', 'ok' => '1' ),
		'liberonda_forms_draft_token' => $token,
		'liberonda_forms_token'       => Submission::token( $later ),
		'liberonda_forms_signals'     => wp_json_encode( array( 'keys' => 9, 'pointer' => 2, 'ms' => 20000 ) ),
	),
	array( 'js' => true, 'ip' => '23.4.5.6' )
);
liberonda_forms_ok( 'ok' === $result['status'] && 0 === $rows( $later ), 'a form that was sent leaves no draft' );
$visitor();
$token = draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => array( 'who' => 'Cleo' ) ) )[1]['token'];
liberonda_forms_ok( 200 === draft_post( $later, '/drop', array( 'liberonda_forms_draft_token' => $token ) )[0] && 0 === $rows( $later ), '"Start again" deletes' );
$token = draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => array( 'who' => 'Cleo' ) ) )[1]['token'];
$wpdb->update( $table, array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ), array( 'form_id' => $later ) );
liberonda_forms_eq( 404, draft_post( $later, '/open', array( 'liberonda_forms_draft_token' => $token ) )[0], 'a link that is over opens nothing' );
Clock::work();
liberonda_forms_eq( 0, $rows( $later ), 'and its draft is deleted' );

/* For the owner: only with the consent. */

$seen = liberonda_forms_make( draft_doc( array( 'unfinished' => true, 'consent_field' => 'ok' ) ), true );
$visitor();
$keep = draft_post( $seen, '', array( 'liberonda_forms_draft' => 'keep', 'liberonda_forms' => $answers ) );
liberonda_forms_ok( 200 === $keep[0] && ! $keep[1]['kept'] && 0 === $rows( $seen ), 'nothing is kept before the box is ticked' );
$keep  = draft_post( $seen, '', array( 'liberonda_forms_draft' => 'keep', 'liberonda_forms' => $answers + array( 'ok' => '1' ) ) );
$token = $keep[1]['token'];
liberonda_forms_ok( $keep[1]['kept'] && 1 === $rows( $seen ), 'kept once it is' );
wp_set_current_user( 1 );
$list = rest_do_request( ( static function () use ( $seen ) {
	$request = new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/drafts' );
	$request->set_query_params( array( 'form' => $seen ) );
	return $request;
} )() )->get_data();
liberonda_forms_ok( 1 === $list['total'] && 4 === $list['items'][0]['answered'] && 'Ada <b>' === $list['items'][0]['fields'][0]['text'], 'says what was answered' );
$draft = $list['items'][0]['id'];
wp_set_current_user( 0 );
liberonda_forms_eq( 401, liberonda_forms_rest( 'GET', '/admin/drafts/' . $draft )[0], 'nobody else reads it' );
$back = draft_post( $seen, '', array( 'liberonda_forms_draft' => 'keep', 'liberonda_forms_draft_token' => $token, 'liberonda_forms' => $answers ) );
liberonda_forms_ok( ! $back[1]['kept'] && 0 === $rows( $seen ), 'the consent taken back deletes it' );
liberonda_forms_eq( 410, draft_post( $seen, '', array( 'liberonda_forms_draft' => 'keep', 'liberonda_forms_draft_token' => $token, 'liberonda_forms' => $answers + array( 'ok' => '1' ) ) )[0], 'and it does not come back by itself' );

// Into an entry.
$visitor();
draft_post( $seen, '', array( 'liberonda_forms_draft' => 'keep', 'liberonda_forms' => $answers + array( 'ok' => '1' ) ) );
$draft = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d', $table, $seen ) );
wp_set_current_user( 1 );
$made  = liberonda_forms_rest( 'POST', '/admin/drafts/' . $draft . '/entry' );
$entry = Entries::get( $made[1]['id'] );
liberonda_forms_ok( $entry && "ada-$run@example.test" === $entry['data']['mail'] && 0 === $rows( $seen ), 'an unfinished entry becomes an entry' );
liberonda_forms_ok( array( 'event' ) === array_values( array_unique( array_column( Entries::notes( $entry['id'] ), 'kind' ) ) ), 'and its history says so' );

// A draft only its writer may read is counted, not shown.
$both = liberonda_forms_make( draft_doc( array( 'later' => true, 'unfinished' => true, 'consent_field' => 'ok' ) ), true );
$visitor();
draft_post( $both, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => $answers ) );
$shown = Store::shown( $both, 1, 20 );
liberonda_forms_ok( array() === $shown['items'] && 1 === $shown['private'], 'a private draft is counted, not shown' );
$draft = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d', $table, $both ) );
wp_set_current_user( 1 );
liberonda_forms_eq( 404, liberonda_forms_rest( 'GET', '/admin/drafts/' . $draft )[0], 'nor opened by its number' );

/* Files. */

$files = liberonda_forms_make( draft_doc( array( 'later' => true, 'later_days' => 20 ), array( array( 'key' => 'doc', 'type' => 'file', 'label' => 'Document' ) ) ), true );
$uid   = bin2hex( random_bytes( 16 ) );
$wpdb->insert(
	Install::table( 'files' ),
	array( 'uid' => $uid, 'form_id' => $files, 'entry_id' => 0, 'field_key' => 'doc', 'name' => 'a.txt', 'path' => 'drafts-test/none.txt', 'size' => 1, 'status' => 'temp', 'created_at' => gmdate( 'Y-m-d H:i:s' ) )
);
$visitor();
$lost  = bin2hex( random_bytes( 16 ) );
$token = draft_post( $files, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => array( 'who' => 'Ada', 'doc' => array( "$uid/a.txt", "$lost/b.txt", '!kind:c.exe' ) ) ) )[1]['token'];
$held  = Upload_Store::many( array( $uid ), true );
liberonda_forms_ok( isset( $held[ $uid ] ) && strtotime( $held[ $uid ]['created_at'] . ' UTC' ) > time() + 18 * DAY_IN_SECONDS, 'a file waits as long as its draft' );
$opened = draft_post( $files, '/open', array( 'liberonda_forms_draft_token' => $token ) );
liberonda_forms_eq( array( "$uid/a.txt" ), $opened[1]['answers']['doc'], 'a file that is there comes back' );
liberonda_forms_eq( 1, count( $opened[1]['notes'] ), 'one that is gone is told' );
draft_post( $files, '/drop', array( 'liberonda_forms_draft_token' => $token ) );
$held = Upload_Store::many( array( $uid ), true );
liberonda_forms_ok( ! isset( $held[ $uid ] ) || 'temp' !== $held[ $uid ]['status'], 'and goes with its draft' );

/* A repeating group: lists of rows, without its sensitive fields. */

$field = array( 'key' => 'people', 'type' => 'repeater', 'label' => 'People', 'fields' => array( array( 'key' => 'name', 'type' => 'text', 'label' => 'Name' ), array( 'key' => 'code', 'type' => 'text', 'label' => 'Code', 'sensitive' => true ) ) );
$doc   = Schema::sanitize( draft_doc( array( 'later' => true ), array( $field ) ) );
liberonda_forms_eq( array( 'people' => array( array( 'name' => 'Bea' ), array( 'name' => 'Ada' ) ) ), Kept::answers( $doc, array( 'people' => array( 4 => array( 'name' => 'Bea', 'code' => 'S3' ), 1 => array( 'name' => 'Ada' ) ) ) ), 'rows are kept in their order, without their sensitive answers' );

/* Without JavaScript. */

$kept = draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => array( 'who' => 'Plain' ) ) );
$page = Liberonda\Forms\Templates::render( 'draft', array( 'form' => $later, 'title' => 'T', 'site' => '<S>', 'text' => '', 'said' => '', 'link' => $kept[1]['link'], 'token' => $kept[1]['token'], 'until' => 'x', 'back' => home_url( '/' ), 'mail' => true, 'never' => array( '<i>' ), 'code' => 'en_US', 'lang' => 'en-US', 'rtl' => false ) );
liberonda_forms_ok( false !== strpos( $page, esc_attr( $kept[1]['link'] ) ) && false === strpos( $page, '<i>' ) && false === strpos( $page, '<S>' ), 'the page with the link escapes what it prints' );
$_POST = wp_slash( array( 'liberonda_forms_form' => (string) $later, 'liberonda_forms_draft' => 'open', 'liberonda_forms_draft_link' => $kept[1]['link'], 'liberonda_forms_lang' => 'en_US' ) );
Plain::handle();
liberonda_forms_ok( ! isset( $_POST['liberonda_forms_form'] ) && $kept[1]['token'] === Plain::token( $later ), 'a pasted link opens the draft, and is no message' ); // phpcs:ignore WordPress.Security.NonceVerification
Renderer::reset();
$html = Renderer::form( $later );
liberonda_forms_ok( false !== strpos( $html, 'value="Plain"' ) && false !== strpos( $html, 'value="' . $kept[1]['token'] . '"' ), 'the form shows the answers and carries the token' );
$_POST = array();

/* Personal data, and the end of a form. */

$visitor();
$owner = liberonda_forms_make( draft_doc( array( 'later' => true ) ), true );
draft_post( $owner, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => $answers ) );
$export = Personal::export( "ada-$run@example.test" );
liberonda_forms_ok( 2 === count( $export['data'] ) && $export['done'], 'the export finds the drafts of an address' );
liberonda_forms_ok( false === strpos( wp_json_encode( $export ), 'hunter2' ), 'without what is never kept' );
$erased = Personal::erase( "ada-$run@example.test" );
liberonda_forms_ok( $erased['items_removed'] && $erased['done'] && 0 === $rows( $owner ), 'the erasure deletes them' );
draft_post( $owner, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => $answers ) );
Forms::delete( $owner );
liberonda_forms_eq( 0, $rows( $owner ), 'a form takes its drafts with it' );

/* Limits. */

$_SERVER['REMOTE_ADDR'] = '99.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.9';
$busy                   = 0;
for ( $i = 0; $i <= Saving::NEW_ONES; $i++ ) {
	$busy = draft_post( $later, '', array( 'liberonda_forms_draft' => 'save', 'liberonda_forms' => array( 'who' => 'x' . $i ) ) )[0];
}
liberonda_forms_eq( 429, $busy, 'one network cannot fill the table' );

/* Words. */

liberonda_forms_eq( array( 'later_subject', 'later_message', 'button' ), array_values( array_intersect( array( 'later_subject', 'later_message', 'button' ), array_keys( Options::texts( Options::of( $clean ) ) ) ) ), 'translators find the texts that are in use' );
liberonda_forms_ok( ! array_key_exists( 'note', Options::texts( Options::of( $clean ) ) ), 'and not the others' );
liberonda_forms_ok( Drafts::active( $clean ) && array( 'drafts' ) === Drafts::styles( $clean ), 'the form asks for its styles' );

wp_set_current_user( 0 );
if ( null === $was ) {
	unset( $_SERVER['REMOTE_ADDR'] );
} else {
	$_SERVER['REMOTE_ADDR'] = $was;
}
foreach ( array( $later, $seen, $both, $files, $none ) as $form ) {
	$wpdb->delete( Install::table( 'mail' ), array( 'form_id' => $form ) );
}
liberonda_forms_done();
